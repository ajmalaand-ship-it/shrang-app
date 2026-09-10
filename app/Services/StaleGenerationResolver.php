<?php

namespace App\Services;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\CreditReservation;
use App\Models\CreditTransaction;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ReflectionClass;

final class StaleGenerationResolver
{
    public function __construct(
        private readonly GenerationAttentionState $attention,
        private readonly AccountQueueGuard $queue,
        private readonly GenerationTerminalService $terminal,
    ) {}

    public function resolve(GenerationJob $candidate): string
    {
        // The existing Redis guard provides an atomic, bounded queue snapshot.
        // Other drivers do not establish absence of external worker ownership here.
        if (config('queue.connections.'.config('queue.default').'.driver') !== 'redis') {
            return 'queue_state_uncertain';
        }

        return DB::transaction(function () use ($candidate): string {
            // Match existing worker start/output lock order. No worker can start or
            // publish output between this final inspection and terminal transition.
            $user = User::query()->whereKey($candidate->user_id)->lockForUpdate()->first();
            if (! $user || $user->deletion_started_at !== null) {
                return 'account_state_uncertain';
            }
            $job = GenerationJob::query()->whereKey($candidate->id)->lockForUpdate()->first();
            if (! $job || $this->attention->forJob($job) !== 'stale') {
                return 'no_longer_stale';
            }
            if (! in_array($job->job_class, [GenerateSongJob::class, GenerateBedMusicJob::class, GenerateCoverImageJob::class, GenerateReelJob::class], true)
                || $job->provider_job_id !== null) {
                return 'provider_state_uncertain';
            }
            $timeout = (new ReflectionClass($job->job_class))->getDefaultProperties()['timeout'];
            // Reuse job execution deadlines + the existing 30-second completion
            // margin from AccountDeletionService; never use Redis retry_after as a deadline.
            if (! $job->updated_at || ($job->status === 'running' && ! $job->started_at)) {
                return 'execution_state_uncertain';
            }
            $lastActivity = $job->updated_at;
            if ($job->started_at && $job->started_at->gt($lastActivity)) {
                $lastActivity = $job->started_at;
            }
            if ($lastActivity->copy()->addSeconds($timeout + 30)->gte(now())) {
                return 'execution_still_possible';
            }
            $clip = Clip::query()->whereKey($job->clip_id)->lockForUpdate()->first();
            if (! $clip || $clip->user_id !== $user->id || ! in_array($clip->status, ['processing', 'ready', 'failed'], true)) {
                return 'clip_state_uncertain';
            }
            if (GenerationJob::query()->where('clip_id', $clip->id)->whereKeyNot($job->id)
                ->whereIn('status', ['pending', 'running'])->lockForUpdate()->first(['id'])) {
                return 'other_clip_work_active';
            }
            // Any output attributed to this attempt, or ambiguous legacy output,
            // requires review. Do not overwrite a successful result or guess billing.
            if (MediaAsset::query()->where('clip_id', $clip->id)->where(function ($query) use ($job) {
                $query->where('generation_job_id', $job->id)->orWhereNull('generation_job_id');
            })->exists()) {
                return 'output_requires_review';
            }
            if ((int) $job->credits_charged > 0 || CreditTransaction::query()->where('reference_id', $job->id)->where('type', 'debit')->exists()) {
                return 'billing_requires_review';
            }
            $reservations = CreditReservation::query()->where('generation_job_id', $job->id)->lockForUpdate()->limit(2)->get();
            if ($reservations->count() > 1 || ($reservations->isEmpty() && (int) $job->credits_reserved !== 0)) {
                return 'billing_requires_review';
            }
            if ($reservation = $reservations->first()) {
                if ($reservation->user_id !== $user->id || (int) $reservation->amount !== (int) $job->credits_reserved
                    || ! in_array($reservation->status, ['held', 'released', 'expired'], true)) {
                    return 'billing_requires_review';
                }
            }
            try {
                $this->queue->assertIdle([(string) $job->id]);
            } catch (ValidationException) {
                return 'queued_or_queue_state_uncertain';
            }

            return $this->terminal->fail($job->id, 'stale_generation_abandoned') ? 'resolved' : 'no_longer_stale';
        });
    }
}
