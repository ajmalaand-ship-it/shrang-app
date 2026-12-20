<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class ClipController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'clip' => ['nullable', 'uuid'],
            'title' => ['nullable', 'string', 'max:200'],
            'user' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', Rule::in(['ready', 'failed', 'processing'])],
            'visibility' => ['nullable', Rule::in(['public', 'private'])],
            'type' => ['nullable', Rule::in(['song', 'bed'])],
        ]);

        $clips = Clip::query()
            ->when($filters['clip'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->select(['id', 'user_id', 'title', 'status', 'visibility', 'moderation_status', 'slug', 'created_at'])
            ->whereIn('status', ['ready', 'failed', 'processing'])
            ->addSelect([
                'audio_job_class' => GenerationJob::query()
                    ->select('job_class')
                    ->whereColumn('generation_jobs.clip_id', 'clips.id')
                    ->whereIn('job_class', [GenerateSongJob::class, GenerateBedMusicJob::class])
                    ->latest('created_at')
                    ->limit(1),
            ])
            ->with([
                'user:id,name,email,role,is_test',
                'mediaAssets' => fn ($query) => $query
                    ->select(['id', 'clip_id', 'type'])
                    ->where('is_primary', true)
                    ->where('lifecycle_status', 'ready')
                    ->whereIn('type', ['song_audio', 'bed_audio', 'uploaded_audio', 'cover_image', 'reel_video']),
                'latestGenerationJob' => fn ($query) => $query->select([
                    'generation_jobs.id',
                    'generation_jobs.clip_id',
                    'generation_jobs.job_class',
                    'generation_jobs.status',
                    'generation_jobs.created_at',
                ]),
            ])
            ->when($filters['title'] ?? null, fn (Builder $query, string $title) => $query
                ->where('title', 'like', '%'.$title.'%'))
            ->when($filters['user'] ?? null, fn (Builder $query, string $user) => $query
                ->whereHas('user', fn (Builder $userQuery) => $userQuery
                    ->where(function (Builder $match) use ($user): void {
                        $match->where('name', 'like', '%'.$user.'%')
                            ->orWhere('email', 'like', '%'.$user.'%');
                    })))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query
                ->where('status', $status))
            ->when($filters['visibility'] ?? null, fn (Builder $query, string $visibility) => $query
                ->where('visibility', $visibility))
            ->when($filters['type'] ?? null, function (Builder $query, string $type): void {
                $assetTypes = $type === 'bed' ? ['bed_audio'] : ['song_audio', 'uploaded_audio'];
                $jobClass = $type === 'bed' ? GenerateBedMusicJob::class : GenerateSongJob::class;

                $query->where(function (Builder $typeQuery) use ($assetTypes, $jobClass): void {
                    $typeQuery->whereHas('mediaAssets', fn (Builder $assets) => $assets
                        ->where('is_primary', true)
                        ->where('lifecycle_status', 'ready')
                        ->whereIn('type', $assetTypes))
                        ->orWhereHas('generationJobs', fn (Builder $jobs) => $jobs
                            ->where('job_class', $jobClass));
                });
            })
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $publicIds = $clips->getCollection()->where('visibility', 'public')->modelKeys();
        $playerIds = $publicIds ? Clip::publiclyAvailable()->whereKey($publicIds)->pluck('id')->all() : [];

        return view('pages.admin.clips.index', compact('clips', 'filters', 'playerIds'));
    }
    public function publish(Request $request, Clip $clip, \App\Services\MediaStorageService $storage): \Illuminate\Http\RedirectResponse
    {
        return $this->setVisibility($clip, 'public', $storage);
    }

    public function unpublish(Request $request, Clip $clip, \App\Services\MediaStorageService $storage): \Illuminate\Http\RedirectResponse
    {
        return $this->setVisibility($clip, 'private', $storage);
    }

    private function setVisibility(Clip $clip, string $visibility, \App\Services\MediaStorageService $storage): \Illuminate\Http\RedirectResponse
    {
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($clip, $visibility, $storage): void {
                \App\Services\AccountWriteGuard::lock((string) $clip->user_id);
                $clip = Clip::whereKey($clip->id)->lockForUpdate()->firstOrFail();
                abort_unless(\App\Services\ReportAccounts::internal($clip->user), 403);
                if ($visibility === 'public') {
                    abort_if($clip->filesUnavailable(), 422);
                    abort_unless($clip->status === 'ready' && $clip->moderation_status === 'active', 422);
                }
                $storage->transitionVisibility($clip, $visibility);
            });
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable) {
            return back()->with('error', 'Visibility was not fully changed. Existing media remains preserved for review.');
        }

        return back()->with('success', $visibility === 'public' ? 'Clip published.' : 'Clip unpublished.');
    }

}
