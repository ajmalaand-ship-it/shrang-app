<?php

namespace App\Services;

use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class AdminSongPublication
{
    public function eligible(): Builder
    {
        return Clip::query()->showcaseSongs()->whereHas('user', fn (Builder $user) => $user->where('role', 'admin'))
            ->whereHas('generationJobs', fn (Builder $job) => $job->where('job_class', GenerateSongJob::class)
                ->where('status', 'done')->whereColumn('generation_jobs.user_id', 'clips.user_id'));
    }

    public function published(): Builder
    {
        return $this->eligible()->where('clips.visibility', 'public')->where('clips.lyrics_public', true);
    }

    public function newSongUpdates(Clip $clip, GenerationJob $job, bool $regenerating): array
    {
        return ! $regenerating && $clip->status !== 'ready' && $clip->moderation_status === 'active'
            && ! $clip->filesUnavailable() && (string) $clip->user_id === (string) $job->user_id
            && User::query()->whereKey($job->user_id)->where('role', 'admin')->where('is_active', true)->exists()
            ? ['visibility' => 'public', 'lyrics_public' => true]
            : [];
    }

    public function setVisibility(Clip $clip, string $visibility, User $actor): void
    {
        abort_unless($actor->isAdmin() && (string) $actor->id === (string) $clip->user_id, 403);

        DB::transaction(function () use ($clip, $visibility): void {
            AccountWriteGuard::lock((string) $clip->user_id);
            $current = $this->eligible()->whereKey($clip->id)->lockForUpdate()->firstOrFail();
            if ($current->visibility === $visibility) {
                return;
            }
            $metadata = $current->ai_metadata ?? [];
            if ($visibility === 'private') {
                $metadata['admin_song_private'] = true;
            } else {
                $audio = $current->mediaAssets()->where('type', 'song_audio')->where('is_primary', true)
                    ->where('is_temp', false)->where('lifecycle_status', 'ready')->firstOrFail();
                abort_unless(\Illuminate\Support\Facades\Storage::disk($audio->storage_disk)->exists($audio->storage_key), 422);
                unset($metadata['admin_song_private']);
            }
            app(MediaStorageService::class)->applyClipStorage($current, [
                'visibility' => $visibility,
                'ai_metadata' => $metadata,
                ...($visibility === 'public' ? ['lyrics_public' => true] : []),
            ]);
        }, 3);
    }
}
