<?php

namespace App\Http\Controllers\Creation;

use App\Services\OwnerSongs;
use App\Actions\CreateClipAction;
use App\Http\Controllers\Controller;
use App\Http\Middleware\PreserveSongLyrics;
use App\Jobs\GenerateSongJob;
use App\Services\AdminSettingsService;
use App\Services\Narration;
use App\Services\LyricsFormatting;
use App\Services\AI\LyriaModeResolver;
use App\Services\GenerationBillingService;
use App\Services\GenerationFailureDiagnostics;
use App\Services\GenerationTerminalService;
use App\Services\LyricsLanguageDetector;
use App\Services\PaidSubmissionService;
use App\Services\PromptService;
use App\Services\Pashto\SongShape;
use App\Services\LanguageService;
use Illuminate\Validation\Rule;
use App\Services\SongVoices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SongController extends Controller
{
    public function __construct(
        private readonly GenerationBillingService $billing,
        private readonly CreateClipAction $createClip,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        $controls = app(\App\Services\SongControls::class);
        abort_if($request->has('pronounce') && !$controls->feature('button'), 403);
        $preview = OwnerSongs::enabled($request->user()) && ($request->hasAny(["pronounce", "owner_preview"]) || $request->integer("song_length") >= 240);
        abort_if(!$preview && ($request->has('pronounce') || $request->integer('song_length') >= 240), 403);
        $credits = app(\App\Services\CreditService::class);
        if ($request->integer("song_length") < 240 && $credits->spendableBalance($request->user()) < $credits->minimumSongCost()) {
            return redirect()->route('create');
        }

        $settings = app(AdminSettingsService::class);
        $createV2 = $request->user()->isAdmin() || $settings->createV2Enabled();
        PreserveSongLyrics::restore($request);

        $voices = $settings->newVoicesEnabled($request->user()) ? SongVoices::values() : SongVoices::LEGACY;
        if (PromptService::restrictedStyle($request->input('style'), $request->user(), $request->input('language'))) {
            $request->merge(['style' => '']);
            throw ValidationException::withMessages(['style' => __('ui.create_v2.option_unavailable')]);
        }
        $savedRetryVoice = $request->attributes->get(SongVoices::class);
        if (is_string($savedRetryVoice) && in_array($savedRetryVoice, SongVoices::values(), true)) {
            $voices[] = $savedRetryVoice;
        }

        $publishing = app(\App\Services\AdminSongPublication::class)->enabled();
        $validated = $request->validate([
            'language_choice' => ['nullable','string',Rule::in(LanguageService::SUPPORTED)],
            'language_from' => ['nullable','string',Rule::in(LanguageService::SUPPORTED)],
            'visibility' => $publishing
                ? ['required', Rule::in($request->user()->email_verified_at ? ['private', 'public'] : ['private'])]
                : ['exclude'],
            'title' => ['nullable', 'string', 'max:200'],
            'lyrics' => ['required', 'string', \App\Services\LyricsCharacterCount::limit(app(AdminSettingsService::class)->lyricsMaxChars())],
            'language' => ['required', Rule::in(LanguageService::SUPPORTED)],
            'style' => ['nullable', 'string', 'max:100'],
            'voice' => ['nullable', 'string', Rule::in($voices)],
            'creative_direction' => ['nullable', 'string', 'max:500'],
            'song_length' => ['nullable', 'integer', Rule::in($preview ? [30,60,180,240,300] : array_keys(LyriaModeResolver::SONG_LENGTH_MODES))],
            'pronounce' => ['sometimes','required','boolean'],
            'pashto_mode' => ['nullable', Rule::in(array_values(LyriaModeResolver::SONG_LENGTH_MODES))],
            'occasion' => ['nullable', Rule::in(['auto', 'none', ...array_keys(\App\Services\SongOccasions::WORDS)])],
            'writer_link' => ['nullable', 'string', 'max:100000'],
        ]);

        $decision = app(\App\Services\PoemLanguage::class)->resolve($validated, $validated['lyrics'], $validated['language'], $request->user());
        abort_if($request->integer('song_length') >= 240 && !in_array($decision['language'], $controls->fiveLanguages($request->integer('song_length'), $request->user()->isAdmin()), true), 403);
        $request->attributes->set('poem_language', $decision);
        if ($decision['language'] !== $decision['selected']) {
            unset($validated['pashto_mode']);
        }
        if ($validated['language'] !== 'ps' && ! empty($validated['pashto_mode'])) {
            throw ValidationException::withMessages(['pashto_mode' => __('ui.create_v2.pashto_option_pashto_only')]);
        }
        if (! $createV2 && ! empty($validated['pashto_mode'])) {
            throw ValidationException::withMessages(['pashto_mode' => __('ui.create_v2.option_unavailable')]);
        }

        if (! $createV2 && isset($validated['song_length'])) {
            throw ValidationException::withMessages(['song_length' => __('ui.create_v2.option_unavailable')]);
        }
        if (isset($validated['song_length'], $validated['pashto_mode'])) {
            throw ValidationException::withMessages(['song_length' => __('ui.validation_messages.choose_one_song_length')]);
        }
        $songLength = $createV2
            ? (int) ($validated['song_length'] ?? (isset($validated['pashto_mode'])
                ? array_search($validated['pashto_mode'], LyriaModeResolver::SONG_LENGTH_MODES, true)
                : ($validated['language'] === 'ps' ? 30 : 60)))
            : null;
        if ($request->user()->isAdmin() && $request->boolean('studio_lengths') && !in_array($songLength,[60,180,240,300],true)) {
            throw ValidationException::withMessages(['song_length'=>__('ui.create_v2.option_unavailable')]);
        }
        if ($createV2 && isset($validated['song_length'])) {
            // Canonicalize new controls; retain historical receipt inputs for stale forms/replays.
            // Client cost/model fields are excluded by validation.
            $validated['song_length'] = $songLength;
        }
        if ($songLength === null) $songLength = LyriaModeResolver::song($settings->get('lyria_song_mode'), $validated['language'], $validated['pashto_mode'] ?? null)['duration_seconds'];
        if (in_array($validated['style']??'', [...\App\Services\Pashto\Automatic::SIMPLE, 'logari'], true)
            && ($validated['language']!=='ps' || !in_array($songLength,\App\Services\Pashto\OpenMusic::mangayLengths($request->user()),true))) {
            throw ValidationException::withMessages(['song_length'=>__('ui.create_v2.option_unavailable')]);
        }
        if ($validated['language'] === 'ps' && ($validated['style'] ?? '') === 'qawwali'
            && !in_array($songLength, \App\Services\Pashto\Qawwali::lengths($request->user()), true)) {
            throw ValidationException::withMessages(['song_length'=>__('ui.create_v2.option_unavailable')]);
        }
        if (($validated['style'] ?? '') === \App\Services\Pashto\OpenMusic::MANGAY
            && !in_array($songLength, \App\Services\Pashto\OpenMusic::mangayLengths($request->user()), true)) {
            throw ValidationException::withMessages(['song_length' => __('ui.create_v2.option_unavailable')]);
        }
        if (($validated['style'] ?? '') === \App\Services\Pashto\OpenMusic::MANGAY) {
            app(\App\Services\MusicLibrary::class)->requireMangay();
        }
        if (!$controls->available($validated['language'], $songLength, $request->user()->isAdmin())) {
            throw ValidationException::withMessages(['song_length'=>__('ui.create_v2.option_unavailable')]);
        }
        if ($songLength < 180 && ($validated['style'] ?? '') === 'fast_ghazal') {
            $validated['style'] = match ($validated['language']) {
                'ps' => 'modern_ghazal', 'fa_af', 'fa' => 'dari_ghazal', 'ur' => 'ghazal', default => '',
            };
        }
        if ($songLength === 180 && ! $settings->threeMinuteAllowed($validated['language'])) {
            throw ValidationException::withMessages(['song_length' => __('ui.validation_messages.three_minute_songs_are_unavailable_for_this')]);
        }
        if ($preview) {
            $validated['pronounce'] = $request->boolean('pronounce', true);
        }
        if ($songLength >= 240 && (!$request->user()->isAdmin() || ($validated['language']==='ps' && in_array($validated['style']??'',\App\Services\Pashto\OpenMusic::REFERENCE_STYLES,true))) && trim(OwnerSongs::whole($validated['lyrics'])) === '') {
            throw ValidationException::withMessages(['lyrics' => __('song_edit.long')]);
        }
        if ($request->has('quoted_cost') && (int)$request->input('quoted_cost') !== $settings->songCreditCost($songLength)) throw ValidationException::withMessages(['credits'=>__('ui.pricing_live.changed')]);
        $generationMode = $songLength !== null ? LyriaModeResolver::SONG_LENGTH_MODES[min(180, $songLength)] : ($validated['language'] === 'ps' ? 'dev_clip_30' : null);

        if (($validated['style'] ?? '') === 'recitation' && ! in_array($validated['voice'] ?? null, ['male', 'female'], true)) {
            throw ValidationException::withMessages(['voice' => __('ui.create_v2.option_unavailable')]);
        }
        $singing = LyricsFormatting::forSinging($validated['lyrics'], $validated['style'] ?? '');
        if (!preg_match('/[\p{L}\p{N}]/u', preg_replace('/^\h*\[[^\]\r\n]+\]\h*$/mu', '', $singing))) {
            throw ValidationException::withMessages(['lyrics' => __('ui.create_v2_text_labels.please_add_your_lyrics_to_continue')]);
        }
        if ($songLength < 240 && SongShape::isChaharpareh($validated['style'] ?? null, $validated['language'])
            && ! SongShape::chaharparehInput(SongShape::withoutHeading($singing), $songLength, $settings->chaharparehLimits())['lines']) {
            throw ValidationException::withMessages(['lyrics' => __('ui.music_style_labels.chaharpareh_required')]);
        }

        if ($songLength < 240 && $validated['language'] === 'ps' && SongShape::isTappa($validated['style'] ?? null)
            && ! SongShape::tappaInput($singing, $validated['style'], $songLength, $settings->tappaSettings())['count']) {
            throw ValidationException::withMessages(['lyrics' => __('ui.music_style_labels.tappa_pair')]);
        }

        $detectedScript = app(LyricsLanguageDetector::class)->detect($validated['lyrics'], $validated['language']);

        $user = $request->user();
        $writerSource = $request->attributes->get('writer_source');
        if (! empty($validated['writer_link'])) {
            try {
                $source = \Illuminate\Support\Facades\Crypt::decrypt($validated['writer_link']);
                if (($source['owner'] ?? null) === $user->id && in_array($source['language'] ?? null, [$validated['language'], $decision['selected']], true) && ($source['expires'] ?? 0) >= now()->timestamp) {
                    unset($source['owner'], $source['expires']);
                    $writerSource = $source;
                }
            } catch (\Illuminate\Contracts\Encryption\DecryptException) {
                // An old draft can still be submitted as a song.
            }
        }
        unset($validated['writer_link']);
        if ($writerSource !== null) {
            $validated['writer_source'] = $writerSource;
        }
        return $this->submit($request, $validated, $songLength, $generationMode, $detectedScript, $writerSource);
    }

    public function language(Request $request, \App\Services\PoemLanguage $reader): \Illuminate\Http\JsonResponse
    {
        $data = $request->validate([
            'lyrics' => ['required','string','max:50000'],
            'language' => ['required', 'string', Rule::in(LanguageService::SUPPORTED)],
        ]);
        return response()->json($reader->forUser($data['lyrics'], $data['language'], $request->user()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function narrate(Request $request, AdminSettingsService $settings): RedirectResponse
    {
        $choices = Narration::choices($request->user());
        abort_unless($choices, 403);
        PreserveSongLyrics::restore($request);
        $request->validate(['language' => ['required', 'string', Rule::in(array_keys($choices))]]);
        $available = $choices[$request->language];
        $data = $request->validate([
            'language' => ['required', 'string'],
            'reading' => ['required', 'string', Rule::in($available['types'])],
            'voice' => ['required', 'string', Rule::in($available['voices'])],
            'feeling' => ['required', $request->reading === 'news' ? 'in:calm,warm' : 'in:calm,warm,deep'],
            'music' => ['required', 'in:soft,rubab,none'],
            'lyrics' => ['required', 'string', 'max:6000', 'regex:/[\pL\pN]/u'],
            'title' => ['nullable', 'string', 'max:200'],
            'visibility' => app(\App\Services\AdminSongPublication::class)->enabled()
                ? ['required', Rule::in($request->user()->email_verified_at ? ['private','public'] : ['private'])]
                : ['exclude'],
        ]);
        $estimate = Narration::estimate($data['lyrics'], $data['language'], $data['reading']);
        if ($estimate['remove']) {
            throw ValidationException::withMessages(['lyrics' => __('narration.long', ['count' => $estimate['remove']])]);
        }
        $cost = $settings->songCreditCost($estimate['tier']);
        if ($request->integer('quoted_cost') !== $cost) {
            throw ValidationException::withMessages(['credits' => __('ui.pricing_live.changed')]);
        }
        $data['title'] ??= mb_substr(preg_split('/\R/u', trim($data['lyrics']))[0], 0, 200);
        $data['narration'] = ['seconds' => $estimate['seconds'], 'tier' => $estimate['tier'],
            'type' => $data['reading'], 'voice' => $data['voice'], 'feeling' => $data['feeling'], 'music' => $data['music']];

        return $this->submit($request, $data, $estimate['tier'], null, [], null, $cost);
    }

    private function submit(Request $request, array $validated, int $songLength, ?string $generationMode,
        ?array $detectedScript, ?array $writerSource, ?int $quote = null): RedirectResponse
    {
        $user = $request->user();
        $job = app(PaidSubmissionService::class)->claim(
            // Keep the original private submission receipt for retries of older requests.
            $request, ($validated['visibility'] ?? 'private') === 'private'
                ? array_diff_key($validated, ['visibility' => true]) : $validated, GenerateSongJob::class,
            create: function (string $id) use ($user, $validated) {
                return $this->createClip->execute([
                    'job_id' => $id,
                    'visibility' => $validated['visibility'] ?? null,
                    'user_id' => $user->id,
                    'title' => $validated['title'] ?? '',
                    'lyrics' => $validated['lyrics'],
                    'language' => $validated['language'],
                    'job_class' => GenerateSongJob::class,
                    'ai_provider' => isset($validated['narration']) ? 'gemini_tts' : 'lyria',
                    'narration' => $validated['narration'] ?? null,
                    'credits_reserved' => 0,
                ])['job'];
            },
        );
        if (! $job->wasRecentlyCreated) {
            return redirect()->route('progress.show', $job);
        }
        $occasion = app(\App\Services\SongOccasions::class);
        $theme = isset($validated['narration']) ? 'none' : ($validated['occasion'] ?? 'auto');
        if ($theme === 'auto') {
            $theme = $occasion->detect($writerSource['idea'] ?? '') ?? $occasion->detect($validated['lyrics']) ?? 'none';
        }
        $job->update(['request_metadata' => [...($job->request_metadata ?? []),
            ...($request->attributes->has('poem_language') ? ['poem_language'=>$request->attributes->get('poem_language')] : []),
            'detected_language' => app(LyricsLanguageDetector::class)->language($validated['lyrics'], $validated['language']),
            ...(isset($validated['pronounce']) ? ['owner_pronounce' => $validated['pronounce'], 'requested_duration' => $songLength] : []),
            'has_writer_source' => $writerSource !== null,
            ...isset($validated['narration']) ? [
                'narration' => $validated['narration'],
                'progress_kind' => 'narration',
                'auto_cover_included' => app(AdminSettingsService::class)->autoCoverEnabled(),
            ] : [],
        ]]);
        $result = ['job' => $job, 'clip' => $job->clip];

        $billing = $this->billing->checkAndReserve($user, 'song', $result['job']->id, $songLength, $quote);

        if (! $billing['ok']) {
            $code = $billing['error_code'] ?? 'billing_reservation_error';
            app(GenerationTerminalService::class)->fail($result['job']->id, 'billing_reservation_failed', null,
                GenerationFailureDiagnostics::make($code, $code, 0));

            return redirect()->route('create')
                ->with('generation_error_help', \App\Services\GenerationErrorCatalog::helpUrl($code))
                ->withErrors(['credits' => $billing['message']]);
        }

        try {
            if (!isset($validated['narration'])) {
                app(\App\Services\GenerationRetryService::class)->rememberAudio($result['job'], $validated['lyrics']);
            }

            GenerateSongJob::dispatch($result['job']->id, [
                'user_id' => $user->id, 'generation_job_id' => $result['job']->id, 'lyrics' => $validated['lyrics'],
                'language' => $validated['language'], 'title' => $validated['title'] ?? '', 'style' => $validated['style'] ?? '',
                'voice' => $validated['voice'] ?? 'no_preference', 'creative_direction' => $validated['creative_direction'] ?? '',
                'generation_mode' => $generationMode,
                ...(isset($validated['pronounce']) ? ['owner_pronounce' => $validated['pronounce'], 'owner_seconds' => $songLength] : []),
                ...isset($validated['narration']) ? ['narration' => $validated['narration']] : [],
                'occasion' => $theme,
                'detected_script' => $detectedScript['script'] ?? null,
            ])->onQueue('ai-generation');
        } catch (\Throwable) {
            app(GenerationTerminalService::class)->fail($result['job']->id, 'queue_dispatch_failed');

            return redirect()->route('progress.show', $result['job']);
        }

        return redirect()->route('progress.show', $result['job']);
    }
}
