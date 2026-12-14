<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClipReport;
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
    public function index(Request $request, LanguageService $languageService, ShowcaseSearch $search): Response
    {
        $languages = $languageService->generationLanguages();
        $filters = $request->validate([
            'job' => ['nullable', 'uuid'],
            'status' => ['nullable', Rule::in(['done', 'failed'])],
            'language' => ['nullable', Rule::in(array_keys($languages))],
            'type' => ['nullable', Rule::in(array_keys(UserSongFeed::TYPES))],
            'search' => ['nullable', 'string', 'max:100'],
            'reported' => ['nullable', 'boolean'],
        ]);

        $jobs = UserSongFeed::query()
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

        $cards = $jobs->latest('created_at')->orderByDesc('id')->paginate(24)->withQueryString()
            ->through(function ($job) use ($languages): array {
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
                    'id' => $job->id,
                    'status' => $job->status,
                    'owner' => $job->user->name,
                    'type' => array_search($job->job_class, UserSongFeed::TYPES, true),
                    'language' => $languages[$language]['english'] ?? __('user_songs.unavailable'),
                    'seconds' => is_numeric($seconds) ? (int) $seconds : null,
                    'created' => $job->created_at?->diffForHumans(),
                    'writer_source' => in_array($job->writer_source, [true, 1, '1', 'true'], true),
                    'line' => Str::limit($line, 160),
                    'cover' => $cover ? route('admin.user-songs.preview', ['job' => $job, 'kind' => 'cover']) : null,
                    'play' => $play ? route('admin.user-songs.preview', ['job' => $job, 'kind' => 'play']) : null,
                    'video' => $play?->type === 'reel_video',
                    'reason' => __('user_songs.reasons.'.$reason),
                ];
            });

        return response()->view('pages.admin.user-songs', [
            'cards' => $cards,
            'filters' => $filters,
            'languages' => $languages,
            'types' => array_keys(UserSongFeed::TYPES),
            'reportCount' => ClipReport::count(),
        ])->header('Cache-Control', 'private, no-store');
    }
}
