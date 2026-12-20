<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClipReport;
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
use Illuminate\Support\Str;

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
                'request_metadata->has_writer_source as writer_source', 'request_metadata->language as requested_language', 'request_metadata->requested_duration as requested_seconds'])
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
            $lyrics = UserSongFeed::mayReadContent($job) ? trim((string) $job->clip->lyrics_input) : '';
            $line = preg_split('/\R/u', $lyrics, 2)[0] ?? '';
            $language = $job->requested_language ?? $job->clip?->language ?? '';
            $language = $language === 'fa' ? 'fa_af' : (is_string($language) ? $language : '');
            $play = UserSongFeed::asset($job, 'play');
            $cover = UserSongFeed::asset($job, 'cover');
            $seconds = $job->requested_seconds ?? $play?->duration_seconds;
            $code = GenerationErrorCatalog::code(FailurePresentationService::safeFailureCode(GenerationErrorCatalog::jobEvidence($job)));
            $reason = match ($code) {
                'provider_rejected', 'provider_blocked_other', 'known_work', 'prohibited_content' => 'refused',
                'timeout' => 'timeout',
                'provider_rate_limited', 'provider_unavailable', 'provider_credentials_unavailable', 'provider_500', 'provider_network' => 'busy',
                'no_audio', 'no_image', 'render_failed' => 'output',
                default => 'failed',
            };

            return [
                'managed' => $selectable ? $job->clip_id : null,
                'visibility' => $job->clip?->visibility,
                'publication' => UserSongFeed::mayReadContent($job) && $job->job_class === \App\Jobs\GenerateSongJob::class ? $job->clip_id : null,
                'hidden' => $job->clip?->moderation_status === 'hidden',
                'blocked' => $job->clip?->ai_metadata['force_noindex'] ?? false,
                'id' => $job->id,
                'status' => $job->status,
                'owner' => $job->user->name,
                'type' => array_search($job->job_class, UserSongFeed::TYPES, true),
                'language' => $languages[$language]['english'] ?? __('user_songs.unavailable'),
                'seconds' => is_numeric($seconds) ? (int) $seconds : null,
                'created' => $job->created_at?->diffForHumans(),
                'writer_source' => in_array($job->writer_source, [true, 1, '1', 'true'], true),
                'line' => Str::limit($line, 160),
                'cover' => $cover ? route('admin.user-songs.preview', ['job' => $job, ...($internal ? ['internal' => 1] : []), 'kind' => 'cover']) : null,
                'play' => $play ? route('admin.user-songs.preview', ['job' => $job, ...($internal ? ['internal' => 1] : []), 'kind' => 'play']) : null,
                'video' => $play?->type === 'reel_video',
                'reason' => __('user_songs.reasons.'.$reason),
            ];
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
}
