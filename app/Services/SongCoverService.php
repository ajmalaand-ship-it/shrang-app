<?php

namespace App\Services;

use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;

final class SongCoverService
{
    // Only an exact Try again may inherit a picture. Never share storage keys across clips.
    public function previous(GenerationJob $audio): ?GenerationJob
    {
        $seen = [];
        while ($id = $audio->request_metadata['cover_retry_of'] ?? null) {
            if (isset($seen[$id])) break;
            $seen[$id] = true;
            $audio = GenerationJob::whereUserId($audio->user_id)->whereJobClass(GenerateSongJob::class)
                ->whereStatus('failed')->find($id);
            if (!$audio || !$audio->clip || $audio->clip->moderation_status !== 'active') break;
            $prior = $this->forAudio($audio);
            if ($prior && in_array($prior->status, ['pending','running','done'], true)) return $prior;
        }
        return null;
    }

    public function waitingForPrevious(GenerationJob $audio): bool
    {
        return in_array($this->previous($audio)?->status, ['pending','running'], true);
    }

    public function start(GenerationJob $audio, array $input): ?GenerationJob
    {
        if (!in_array($audio->status, ['running','done'], true) || $audio->job_class !== GenerateSongJob::class
            || ! ($audio->request_metadata['auto_cover_included'] ?? false)
            || ! app(AdminSettingsService::class)->autoCoverEnabled()) {
            return null;
        }
        try {
            return $this->claim($audio, $input);
        } catch (\Throwable $e) {
            Log::warning('Included cover could not be queued', ['failure_code' => 'cover_dispatch_deferred', 'exception' => $e::class]);

            return null;
        }
    }

    private function claim(GenerationJob $audio, array $input, ?GenerationJob $retryOf = null): GenerationJob
    {
        $id = Uuid::uuid5(Uuid::NAMESPACE_URL, 'shrang:included-cover:'.($retryOf ? 'retry:'.$retryOf->id : $audio->id))->toString();
        $job = DB::transaction(function () use ($audio, $input, $id, $retryOf) {
            AccountWriteGuard::lock((string) $audio->user_id);
            $existing = GenerationJob::whereKey($id)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }
            $audio = GenerationJob::whereKey($audio->id)->lockForUpdate()->firstOrFail();
            if (!in_array($audio->status, ['running','done'], true)) throw new \RuntimeException('Inactive song');
            $new = new GenerationJob(['id' => $id, 'user_id' => $audio->user_id, 'clip_id' => $audio->clip_id,
                'job_class' => GenerateCoverImageJob::class, 'ai_provider' => 'gemini', 'parent_generation_job_id' => $audio->id,
                'cover_sequence' => $retryOf ? $retryOf->cover_sequence + 1 : 0, 'status' => 'pending', 'progress_stage' => 'queued', 'credits_reserved' => 0, 'credits_charged' => 0,
                'retry_request' => ['route' => 'studio.cover', 'input' => $input],
                'request_metadata' => ['cover_mode' => 'automatic', 'progress_kind' => 'automatic_cover', 'included_in_song' => true, 'replaces_cover_id' => MediaAsset::where('clip_id', $audio->clip_id)->where('type', 'cover_image')->where('is_primary', true)->where('lifecycle_status', 'ready')->value('id')]]);
            $new->id = $id;
            $new->save();

            return $new;
        });
        if ($job->wasRecentlyCreated) {
            $this->dispatch($job, $input);
        }

        return $job;
    }

    public function dispatch(GenerationJob $job, array $input): void
    {
        try {
            $due = $job->parent_generation_job_id ? GenerationJob::find($job->parent_generation_job_id)?->started_at?->copy()->addSeconds(5) : null;
            GenerateCoverImageJob::dispatch($job->clip_id, [...$input, 'user_id' => $job->user_id, 'generation_job_id' => $job->id, 'text_on_cover' => 'none'])->onQueue('cover-generation')->delay($due && $due->isFuture() ? $due : 0)->afterCommit();
        } catch (\Throwable) {
            app(GenerationTerminalService::class)->failOrDefer($job->id, 'queue_dispatch_failed');
        }
    }

    public function recover(Clip $clip): GenerationJob
    {
        return DB::transaction(function () use ($clip) {
            AccountWriteGuard::lock((string) $clip->user_id);
            $parentId = $clip->mediaAssets()->where('type', 'song_audio')->where('is_primary', true)->where('lifecycle_status', 'ready')->value('generation_job_id');
            $audio = GenerationJob::whereKey($parentId)->where('status', 'done')->firstOrFail();
            $latest = $this->forAudio($audio);
            abort_unless(($audio->request_metadata['auto_cover_included'] ?? false) === true || $latest, 409);
            if (! $latest) {
                return $this->claim($audio, [...($audio->retry_request['input'] ?? []), 'title' => $clip->title, 'lyrics' => $clip->lyrics_input, 'language' => $clip->language, 'style' => 'painting', 'song_style' => $audio->retry_request['input']['style'] ?? '', 'sound_description' => $audio->retry_request['input']['creative_direction'] ?? '']);
            }
            if (in_array($latest->status, ['pending', 'running', 'done'], true)) {
                return $latest;
            }
            // A recovered first automatic cover remains included, but an existing success is never a free new variant.
            abort_if(GenerationJob::where('parent_generation_job_id', $audio->id)->where('status', 'done')->exists(), 409);

            return $this->claim($audio, $latest->retry_request['input'] ?? [], $latest);
        });
    }

    public function forAudio(GenerationJob $audio): ?GenerationJob
    {
        return GenerationJob::where('parent_generation_job_id', $audio->id)->orderByDesc('cover_sequence')->first();
    }

    public function audioCompleted(GenerationJob $audio, array $input): void
    {
        $cover = $this->forAudio($audio);
        if (! $cover) {
            if ($this->waitingForPrevious($audio)) {
                if ($audio->request_metadata['auto_cover_included'] ?? false) {
                    \App\Jobs\StartIncludedCover::dispatch($audio->id, $input)->delay(5);
                }
                return;
            }
            $this->start($audio, $input);
        } elseif ($cover->status === 'done') {
            $asset = MediaAsset::where('generation_job_id', $cover->id)->where('type', 'cover_image')->first();
            if ($asset) {
                app(CoverSelectionService::class)->selectAutomatic($cover, $asset);
            }
        }
    }

    public function isIncluded(GenerationJob $job): bool
    {
        return $job->job_class === GenerateCoverImageJob::class && $job->parent_generation_job_id
            && ($job->request_metadata['cover_mode'] ?? null) === 'automatic'
            && ($job->request_metadata['included_in_song'] ?? false) === true
            && GenerationJob::whereKey($job->parent_generation_job_id)->where('clip_id', $job->clip_id)->where('user_id',$job->user_id)->where('job_class',GenerateSongJob::class)->exists();
    }
}
