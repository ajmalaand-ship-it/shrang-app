<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClipReport;
use App\Models\GenerationJob;
use App\Services\PromptService;
use App\Services\PublicSongIndex;
use App\Services\SongVoices;
use App\Services\AdminSongPublication;
use App\Services\FailurePresentationService;
use App\Services\GenerationErrorCatalog;
use App\Services\LanguageService;
use App\Services\ShowcaseSearch;
use App\Services\UserSongFeed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class UserSongController extends Controller
{
    public function settings(Request $request, \App\Services\AdminSettingsService $settings)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $request->validate(['enabled' => ['required', 'boolean']]);
        \App\Models\AdminSetting::updateOrCreate(['key' => 'users_can_publish'], [
            'label' => __('publication.switch', [], 'en'), 'cast' => 'bool', 'group' => 'publication',
            'value' => (int) $request->boolean('enabled'), 'updated_by' => $request->user()->id,
        ]);
        $settings->flush('users_can_publish');
        return back();
    }

    public function moderate(Request $request, \App\Models\Clip $clip)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $action = $request->validate(['action' => 'required|in:hide,unhide,block,allow'])['action'];
        $storage = app(\App\Services\MediaStorageService::class);
        $move = \Illuminate\Support\Facades\DB::transaction(function () use ($clip, $action, $request, $storage) {
            \App\Services\AccountWriteGuard::lock($clip->user_id);
            $current = \App\Models\Clip::whereKey($clip->id)->lockForUpdate()->firstOrFail();
            abort_if($current->filesUnavailable(), 409);
            if ($action === 'hide') {
                abort_unless($current->visibility === 'public', 409);
                $changes = ['visibility' => 'private', 'moderation_status' => 'hidden',
                    'moderated_at' => now(), 'moderated_by_admin_id' => $request->user()->id,
                    'ai_metadata' => [...($current->ai_metadata ?? []), 'owner_public' => false]];
                $move = $storage->prepareClipMove($current, $changes, true);
                $storage->commitPreparedMove($move, $current, $changes);
                return $move;
            } elseif ($action === 'unhide') {
                abort_unless($current->moderation_status === 'hidden', 409);
                // Lifting a takedown never publishes on the owner's behalf.
                $current->update(['moderation_status' => 'active', 'visibility' => 'private']);
            } else {
                $current->update(['ai_metadata' => [...($current->ai_metadata ?? []), 'force_noindex' => $action === 'block']]);
            }
        });
        if ($move) {
            $storage->finishPreparedMove($move);
        }
        return back();
    }

    public function bulk(Request $request, AdminSongPublication $publication)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'clips' => ['required', 'array', 'min:1', 'max:24'],
            'clips.*' => ['required', 'uuid', 'distinct'],
            'action' => ['required', 'in:public,private,delete'],
            'confirm' => ['required_if:action,delete', 'accepted_if:action,delete'],
        ]);
        $clips = $publication->manageable()->whereKey($data['clips'])->get();
        abort_unless($clips->count() === count($data['clips']), 403);
        foreach ($clips as $clip) {
            if ($data['action'] === 'delete') {
                $publication->delete($clip, $request->user());
            } else {
                $publication->setVisibility($clip, $data['action'], $request->user());
            }
        }

        return back()->with('success', __('internal_songs.updated', ['count' => $clips->count()]));
    }

    public function index(Request $request, LanguageService $languageService, ShowcaseSearch $search): Response
    {
        $languages = $languageService->generationLanguages();
        $filters = $request->validate([
            'internal' => ['nullable', 'boolean'],
            'job' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::in(['done', 'failed'])],
            'language' => ['nullable', Rule::in(array_keys($languages))],
            'type' => ['nullable', Rule::in(array_keys(UserSongFeed::TYPES))],
            'search' => ['nullable', 'string', 'max:100'],
            'reported' => ['nullable', 'boolean'],
            'publication' => ['nullable', 'in:public,private,indexed'],
        ]);

        $internal = $request->boolean('internal');
        $jobs = UserSongFeed::query($internal)
            ->when($filters['publication'] ?? null, fn ($query, $mode) => $mode === 'indexed'
                ? $query->whereIn('clip_id', app(\App\Services\PublicSongIndex::class)->sitemap()->modelKeys())
                : $query->whereHas('clip', fn ($clip) => $clip->where('visibility', $mode)))
            ->when($filters['job'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->select(['id', 'user_id', 'clip_id', 'job_class', 'status', 'created_at', 'error_message',
                'request_metadata->language as requested_language', 'request_metadata->requested_duration as requested_seconds'])
            ->with(['user:id,name', 'clip.mediaAssets' => UserSongFeed::assets(...)])
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['type'] ?? null, fn (Builder $query, string $type) => $query->where('job_class', UserSongFeed::TYPES[$type]))
            ->when($filters['reported'] ?? false, fn (Builder $query) => $query->whereHas('clip.reports'))
            ->when($filters['language'] ?? null, function (Builder $query, string $language): void {
                $codes = $language === 'fa_af' ? ['fa_af', 'fa'] : [$language];
                $query->where(fn (Builder $match) => $match->whereIn('request_metadata->language', $codes)
                    ->orWhere(fn (Builder $legacy) => $legacy->whereNull('request_metadata->language')
                        ->whereHas('clip', fn (Builder $clip) => $clip->whereIn('language', $codes))));
            });

        if (isset($filters['search'])) {
            $value = trim($filters['search']);
            $jobs->where(fn (Builder $query) => $query
                ->whereHas('user', fn (Builder $owner) => $search->match($owner->getQuery(), $value, ['users.name']))
                ->orWhereHas('clip', function (Builder $clip) use ($search, $value): void {
                    $clip->whereColumn('clips.user_id', 'generation_jobs.user_id');
                    $search->match($clip->getQuery(), $value, ['clips.lyrics_input']);
                }));
        }

        $cards = $jobs->latest('created_at')->orderByDesc('id')->paginate(24)->withQueryString();
        $managed = $internal ? app(AdminSongPublication::class)->manageable()
            ->whereKey($cards->pluck('clip_id')->filter()->all())->pluck('id')->all() : [];
        $seen = [];
        $cards->through(function ($job) use ($languages, $managed, $internal, &$seen): array {
            $selectable = $job->status === 'done' && in_array($job->clip_id, $managed, true) && ! isset($seen[$job->clip_id]);
            if ($selectable) {
                $seen[$job->clip_id] = true;
            }

            return $this->card($job, $languages, $internal) + ['managed' => $selectable ? $job->clip_id : null];
        });

        return response()->view('pages.admin.user-songs', [
            'cards' => $cards,
            'internal' => $internal,
            'filters' => $filters,
            'languages' => $languages,
            'types' => array_keys(UserSongFeed::TYPES),
            'reportCount' => ClipReport::count(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private static function cardTitle(?string $title, ?string $lyrics): string
    {
        $sections = 'intro|verse|strophe|pont|couplet|estrofa|estribillo|puente|refrão|ponte|verso|brücke|بند|کورس|پل|مطلع|مقطع|مقدمه|لازمة|مذهب|جسر|अंतरा|मुखड़ा|सेतु|サビ|ヴァース|コーラス|ブリッジ|후렴|벌스|브리지|pre-chorus|post-chorus|chorus|bridge|outro|hook|refrain|instrumental|solo|interlude|break';
        $section = '(?:'.str_replace('-', '[- ]?', $sections).')(?:\s*\p{N}+)?';
        $edge = '[\s\p{Cf}*_~]*';
        $heading = '/^'.$edge.'(?:\[[^\]\r\n]+\]|\(?'.$section.'\)?)[:：]?'.$edge.'$/iu';

        $candidate = static function (string $line) use ($heading, $sections, $section, $edge): string {
            $line = trim($line);
            if (preg_match($heading, $line)) {
                return '';
            }

            // Preserve words sharing a line with a heading, stopping at the next section.
            $line = preg_replace('/^'.$edge.'(?:\[?\s*'.$section.'(?:\s*[-–—:：][^\]]*)?\s*\]'.$edge.')+/iu', '', $line);
            $line = trim(preg_split('/\[\s*'.$section.'\b/iu', $line, 2)[0]);
            if (preg_match($heading, $line)) {
                return '';
            }

            // Damaged brackets can leave a number, a clipped label or a stage direction.
            if (strpbrk($line, '[]') !== false) {
                $fragment = trim(preg_replace('/^[\s\p{Cf}*_~\[\]({]+|[\s\p{Cf}*_~\[\])}:：]+$/u', '', $line));
                if (preg_match('/^'.$section.'(?:\s*[-–—:：].*)?$/iu', $fragment)
                    || (str_contains($line, '[') && preg_match('/^\p{L}{2,20}\s*[:：]/u', $fragment))) {
                    return '';
                }

                $piece = mb_strtolower(preg_replace('/\s*\p{N}+$/u', '', $fragment));
                foreach (explode('|', $sections) as $word) {
                    if (str_starts_with($word, $piece) || str_ends_with($word, $piece)) {
                        return '';
                    }
                }
            }

            return preg_match('/[\p{L}\p{N}]/u', $line) ? $line : '';
        };

        $name = $candidate((string) $title);
        if ($name !== '') {
            return $name;
        }
        foreach (preg_split('/\R/u', (string) $lyrics) as $line) {
            $name = $candidate($line);
            if ($name !== '') {
                return $name;
            }
        }

        return '';
    }

    private function card(GenerationJob $job, array $languages, bool $internal): array
    {
        $clip = UserSongFeed::mayReadContent($job) ? $job->clip : null;
        $language = $job->requested_language ?? $clip?->language;
        $language = $language === 'fa' ? 'fa_af' : (is_string($language) ? $language : '');
        $title = self::cardTitle($clip?->title, $clip?->lyrics_input);
        $play = UserSongFeed::asset($job, 'play');
        $cover = UserSongFeed::asset($job, 'cover');
        $seconds = $play?->duration_seconds ?? $job->requested_seconds;
        $code = GenerationErrorCatalog::code(FailurePresentationService::safeFailureCode(GenerationErrorCatalog::jobEvidence($job)));
        $reason = match ($code) {
            'provider_rejected', 'provider_blocked_other', 'known_work', 'prohibited_content' => 'refused',
            'timeout' => 'timeout',
            'provider_rate_limited', 'provider_unavailable', 'provider_credentials_unavailable', 'provider_500', 'provider_network' => 'busy',
            'no_audio', 'no_image', 'render_failed' => 'output',
            default => 'failed',
        };

        return [
            'visibility' => $clip?->visibility,
            'publication' => UserSongFeed::mayReadContent($job) && $job->job_class === \App\Jobs\GenerateSongJob::class ? $job->clip_id : null,
            'hidden' => $clip?->moderation_status === 'hidden',
            'blocked' => $clip?->ai_metadata['force_noindex'] ?? false,
            'id' => $job->id,
            'status' => $job->status,
            'owner' => $job->user->name,
            'type' => array_search($job->job_class, UserSongFeed::TYPES, true),
            'language' => $languages[$language]['english'] ?? __('user_songs.unavailable'),
            'duration' => is_numeric($seconds) ? gmdate('i:s', (int) $seconds) : __('user_songs.unavailable'),
            'created' => $job->created_at?->diffForHumans(),
            'title' => $title !== '' ? mb_substr($title, 0, 200) : __('ui.media_display.untitled_clip'),
            'cover' => $cover ? route('admin.user-songs.preview', ['job' => $job, ...($internal ? ['internal' => 1] : []), 'kind' => 'cover', 'v' => \App\Services\CardCover::version($cover)]) : null,
            'play' => $play ? route('admin.user-songs.preview', ['job' => $job, ...($internal ? ['internal' => 1] : []), 'kind' => 'play']) : null,
            'video' => $play?->type === 'reel_video',
            'reason' => __('user_songs.reasons.'.$reason),
        ];
    }

    public function show(Request $request, string $job, LanguageService $languages, PublicSongIndex $index): Response
    {
        $internal = $request->boolean('internal');
        $job = UserSongFeed::query($internal)->whereKey($job)
            ->with(['user:id,name', 'clip.mediaAssets' => UserSongFeed::assets(...)])->firstOrFail();
        abort_if($job->clip_id && ! UserSongFeed::mayReadContent($job), 404);
        $clip = $job->clip;
        $meta = $job->request_metadata ?? [];
        try {
            $input = $job->retry_request['input'] ?? [];
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            $input = [];
        }
        $job->requested_language = $meta['language'] ?? $input['language'] ?? null;
        $job->requested_seconds = $meta['requested_duration'] ?? $input['song_length'] ?? null;
        $card = $this->card($job, $languages->generationLanguages(), $internal);
        $writer = $input['writer_source'] ?? [];
        $original = $input['lyrics'] ?? $meta['pashto_singing']['original'] ?? $clip?->lyrics_input;
        $draft = $writer['lyrics'] ?? null;
        $source = 'unknown';
        if ($card['type'] === 'song') {
            if (filled($draft) && is_string($original)) {
                $normalize = static fn (string $text) => trim(str_replace(["\r\n", "\r"], "\n", $text));
                $source = $normalize($draft) === $normalize($original) ? 'written' : 'mixed';
            } elseif (($meta['has_writer_source'] ?? null) === false && ! $writer && filled($original)) {
                $source = 'own';
            }
        }

        $attempt = collect($meta['song_outbound_attempts'] ?? [])->last();
        $trace = collect($meta['music_generation_attempts'] ?? [])->last();
        $sent = $meta['lyrics_sent_to_lyria'] ?? $attempt['lyrics'] ?? null;
        $marking = $meta['pashto_singing']['marking'] ?? $meta['dari_pronunciation'] ?? [];
        $model = $meta['effective_model'] ?? $trace['reported_model_identity'] ?? $trace['requested_model_id'] ?? $attempt['mode']['model'] ?? null;
        $style = $meta['style'] ?? $input['style'] ?? null;
        if (is_string($style)) {
            $options = app(PromptService::class)->getStylesForLanguage($job->requested_language ?? $clip?->language ?? 'en');
            $style = ($job->requested_language ?? $clip?->language) === 'ps'
                ? (__(app(PromptService::class)->styleTranslation('ps', $style) ?? 'ui.music_style_labels.ps_automatic'))
                : ($options[$style] ?? str_replace('_', ' ', ucfirst($style)));
        }
        $voice = $meta['voice'] ?? $input['voice'] ?? null;
        if (is_string($voice)) {
            $key = 'ui.voices.options.'.SongVoices::normalize($voice).'.0';
            $voice = __($key) === $key ? $voice : __($key);
        }
        $indexState = 'noindex';
        if ($clip && $index->eligible($clip)) {
            $indexState = $index->canonicalRecording($clip)->is($clip) ? 'indexed' : 'canonical';
        }
        $reports = $clip?->reports()->latest()->get(['status', 'reason', 'created_at']) ?? collect();
        // Keep related recordings inside the same owner and the same Admin feed.
        $related = $clip ? UserSongFeed::query($internal)->where('user_id', $job->user_id)
            ->whereKeyNot($job->id)->where(function (Builder $query) use ($clip) {
                $query->where('clip_id', $clip->id);
                if (filled($clip->lyrics_input)) {
                    $query->orWhere(fn (Builder $songs) => $songs->where('job_class', UserSongFeed::TYPES['song'])
                        ->whereHas('clip', fn (Builder $take) => $take->where('user_id', $clip->user_id)
                            ->where('lyrics_input', $clip->lyrics_input)));
                }
            })->latest()->get(['id', 'job_class', 'status', 'created_at']) : collect();
        $reels = $related->where('job_class', UserSongFeed::TYPES['reel']);
        $versions = $related->whereIn('job_class', [UserSongFeed::TYPES['song'], UserSongFeed::TYPES['bed']]);

        return response()->view('pages.admin.user-song', compact(
            'card', 'job', 'internal', 'source', 'original', 'writer', 'draft', 'sent', 'marking', 'model',
            'style', 'voice', 'input', 'meta', 'indexState', 'reports', 'versions', 'reels'
        ))->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
