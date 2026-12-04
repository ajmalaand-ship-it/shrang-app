<?php

namespace App\Http\Controllers\Creation;

use App\Actions\CreateClipAction;
use App\Http\Controllers\Controller;
use App\Http\Middleware\PreservePashtoLyrics;
use App\Jobs\GenerateSongJob;
use App\Services\AdminSettingsService;
use App\Services\AI\LyriaModeResolver;
use App\Services\GenerationBillingService;
use App\Services\GenerationFailureDiagnostics;
use App\Services\GenerationTerminalService;
use App\Services\LyricsLanguageDetector;
use App\Services\PaidSubmissionService;
use App\Services\LanguageService;
use Illuminate\Validation\Rule;
use App\Services\PashtoPreparationService;
use App\Services\ProductAnalytics;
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
        $settings = app(AdminSettingsService::class);
        $createV2 = $request->user()->isAdmin() || $settings->createV2Enabled();
        if ($request->input('language') === 'ps') {
            PreservePashtoLyrics::restore($request);
        }

        if ($request->input('language') === 'ps' && ! app(AdminSettingsService::class)->pashtoPreparationEnabled()) {
            // Ignore stale preparation controls while the owner has disabled this workflow.
            $request->merge(['pronunciation_mode' => 'original', 'singing_version' => null]);
        }

        $voices = $settings->newVoicesEnabled($request->user()) ? SongVoices::values() : SongVoices::LEGACY;
        $savedRetryVoice = $request->attributes->get(SongVoices::class);
        if (is_string($savedRetryVoice) && in_array($savedRetryVoice, SongVoices::values(), true)) {
            $voices[] = $savedRetryVoice;
        }

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'lyrics' => ['required', 'string', \App\Services\LyricsCharacterCount::limit(app(AdminSettingsService::class)->lyricsMaxChars())],
            'language' => ['required', Rule::in(LanguageService::SUPPORTED)],
            'style' => ['nullable', 'string', 'max:100'],
            'voice' => ['nullable', 'string', Rule::in($voices)],
            'creative_direction' => ['nullable', 'string', 'max:500'],
            'pronunciation_mode' => ['nullable', 'in:original,automatic,manual'],
            'singing_version' => ['nullable', 'required_if:pronunciation_mode,manual', 'string', \App\Services\LyricsCharacterCount::limit(app(AdminSettingsService::class)->lyricsMaxChars())],
            'song_length' => ['nullable', 'integer', Rule::in(array_keys(LyriaModeResolver::SONG_LENGTH_MODES))],
            'pashto_mode' => ['nullable', Rule::in(array_values(LyriaModeResolver::SONG_LENGTH_MODES))],
            'mismatch_decision' => ['nullable', 'in:continued,switched'],
        ]);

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
            throw ValidationException::withMessages(['song_length' => 'Choose one song length.']);
        }
        $songLength = $createV2
            ? (int) ($validated['song_length'] ?? (isset($validated['pashto_mode'])
                ? array_search($validated['pashto_mode'], LyriaModeResolver::SONG_LENGTH_MODES, true)
                : ($validated['language'] === 'ps' ? 30 : 60)))
            : null;
        if ($createV2 && isset($validated['song_length'])) {
            // Canonicalize new controls; retain historical receipt inputs for stale forms/replays.
            // Client cost/model fields are excluded by validation.
            $validated['song_length'] = $songLength;
        }
        if ($songLength === null) $songLength = LyriaModeResolver::song($settings->get('lyria_song_mode'), $validated['language'], $validated['pashto_mode'] ?? null)['duration_seconds'];
        if ($songLength === 180 && ! $settings->threeMinuteAllowed($validated['language'])) {
            throw ValidationException::withMessages(['song_length' => 'Three-minute songs are unavailable for this language. Choose a shorter length.']);
        }
        if ($request->has('quoted_cost') && (int)$request->input('quoted_cost') !== $settings->songCreditCost($songLength)) throw ValidationException::withMessages(['credits'=>__('ui.pricing_live.changed')]);
        $generationMode = $songLength !== null ? LyriaModeResolver::SONG_LENGTH_MODES[$songLength] : ($validated['language'] === 'ps' ? 'dev_clip_30' : null);

        $detectedScript = app(LyricsLanguageDetector::class)->detect($validated['lyrics'], $validated['language']);

        $user = $request->user();
        $pronunciationMode = $validated['language'] === 'ps' ? ($validated['pronunciation_mode'] ?? 'automatic') : 'original';
        $singingVersion = $pronunciationMode === 'manual' ? ($validated['singing_version'] ?? null) : null;
        $preparationEvidence = ['source' => $pronunciationMode === 'original' ? 'original_bypass' : 'manual_selection'];
        if ($pronunciationMode === 'automatic') {
            try {
                $singingVersion = app(PashtoPreparationService::class)->reviewedVersion($validated['lyrics'], (string) $user->id, $validated['singing_version'] ?? null);
                $preparationEvidence = app(PashtoPreparationService::class)->reviewedEvidence($validated['lyrics'], (string) $user->id, $singingVersion);
            } catch (\RuntimeException) {
                throw ValidationException::withMessages(['singing_version' => 'Prepare and review the Singing Version for these lyrics, or choose Original or Manual.']);
            }
        }

        $job = app(PaidSubmissionService::class)->claim(
            $request, $validated, GenerateSongJob::class,
            create: function (string $id) use ($user, $validated) {
                return $this->createClip->execute([
                    'job_id' => $id,
                    'user_id' => $user->id,
                    'title' => $validated['title'] ?? '',
                    'lyrics' => $validated['lyrics'],
                    'language' => $validated['language'],
                    'job_class' => GenerateSongJob::class,
                    'ai_provider' => 'lyria',
                    'credits_reserved' => 0,
                ])['job'];
            },
        );
        if (! $job->wasRecentlyCreated) {
            return redirect()->route('progress.show', $job);
        }
        $result = ['job' => $job, 'clip' => $job->clip];

        $billing = $this->billing->checkAndReserve($user, 'song', $result['job']->id, $songLength);

        if (! $billing['ok']) {
            $code = $billing['error_code'] ?? 'billing_reservation_error';
            app(GenerationTerminalService::class)->fail($result['job']->id, 'billing_reservation_failed', null,
                GenerationFailureDiagnostics::make($code, $code, 0));

            return redirect()->route('create')
                ->withErrors(['credits' => $billing['message']]);
        }

        try {
            app(\App\Services\GenerationRetryService::class)->rememberAudio($result['job'], $validated['lyrics'], $pronunciationMode, $singingVersion);
            if ($validated['language'] === 'ps') {
                $result['job']->update(['request_metadata' => [...($result['job']->request_metadata ?? []), 'pronunciation_mode' => $pronunciationMode, 'singing_version' => $singingVersion, 'original_lyrics' => $validated['lyrics'], 'preparation_evidence' => $preparationEvidence]]);
            }

            GenerateSongJob::dispatch($result['job']->id, [
                'user_id' => $user->id, 'generation_job_id' => $result['job']->id, 'lyrics' => $validated['lyrics'],
                'language' => $validated['language'], 'title' => $validated['title'] ?? '', 'style' => $validated['style'] ?? '',
                'voice' => $validated['voice'] ?? 'no_preference', 'creative_direction' => $validated['creative_direction'] ?? '',
                'generation_mode' => $generationMode,
                'detected_script' => $detectedScript['script'] ?? null,
                'pronunciation_mode' => $pronunciationMode, 'singing_version' => $singingVersion,
                ...($validated['language'] === 'ps' ? ['preparation_evidence' => $preparationEvidence] : []),
            ])->onQueue('ai-generation');
        } catch (\Throwable) {
            app(GenerationTerminalService::class)->fail($result['job']->id, 'queue_dispatch_failed');

            return redirect()->route('progress.show', $result['job']);
        }

        app(\App\Services\SongCoverService::class)->start($result['job'], ['title'=>$validated['title']??'', 'lyrics'=>$validated['lyrics'], 'language'=>$validated['language'], 'style'=>'painting', 'song_style'=>$validated['style']??'', 'sound_description'=>$validated['creative_direction']??'']);

        app(ProductAnalytics::class)->capture('song_submitted', (string) $user->id, 'song-submitted:'.$result['job']->id, now()->toIso8601String(), [
            'generation_type' => 'song', 'language' => $validated['language'],
            'selected_language' => $validated['language'],
            'detected_script' => $detectedScript['script'] ?? null,
            'pashto_option' => $validated['language'] === 'ps' ? ($generationMode ?? 'dev_clip_30') : null,
        ]);

        return redirect()->route('progress.show', $result['job']);
    }
}
