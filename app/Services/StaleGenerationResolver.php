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
    private const JOB_CLASSES = [GenerateSongJob::class, GenerateBedMusicJob::class, GenerateCoverImageJob::class, GenerateReelJob::class];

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
            $reason = $job ? $this->reasonFor($job) : null;
            if ($reason === null) {
                return 'no_longer_stale';
            }
            if (! in_array($job->job_class, self::JOB_CLASSES, true) || $job->provider_job_id !== null) {
                return 'provider_state_uncertain';
            }
            $timeout = $this->timeoutFor($job);
            // Reuse job execution deadlines + the existing 30-second completion
            // margin from AccountDeletionService; never use Redis retry_after as a deadline.
            if (! $job->updated_at || ($job->status === 'running' && ! $job->started_at)) {
                return 'execution_state_uncertain';
            }
            if ($this->lastActivity($job)->addSeconds($timeout + 30)->gte(now())) {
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

            return $this->terminal->fail($job->id, $reason) ? 'resolved' : 'no_longer_stale';
        });
    }

    public function reconcileMoveCancelledClips(?string $completedAt = null): int
    {
        $candidates = GenerationJob::query()
            ->where('job_class', GenerateSongJob::class)
            ->where('status', 'failed')
            ->whereNotNull('request_metadata->migration_cancellation')
            ->when($completedAt, fn ($query) => $query->where('completed_at', $completedAt))
            ->whereHas('clip', fn ($query) => $query->where('status', 'processing'))
            ->orderBy('id')->limit(25)->get(['id', 'user_id', 'clip_id']);

        return $candidates->sum(fn (GenerationJob $candidate) => DB::transaction(function () use ($candidate): int {
            $user = User::query()->whereKey($candidate->user_id)->lockForUpdate()->first();
            $job = GenerationJob::query()->whereKey($candidate->id)->lockForUpdate()->first();
            $clip = Clip::query()->whereKey($candidate->clip_id)->lockForUpdate()->first();
            if (! $user || $user->deletion_started_at || ! $job || ! $clip || $clip->status !== 'processing'
                || $clip->user_id !== $user->id || $job->user_id !== $user->id || $job->clip_id !== $clip->id
                || $job->status !== 'failed' || $job->job_class !== GenerateSongJob::class
                || empty($job->request_metadata['migration_cancellation']) || $job->started_at !== null
                || (int) $job->credits_charged !== 0) {
                return 0;
            }
            $otherJobs = GenerationJob::query()->where('clip_id', $clip->id)->whereKeyNot($job->id);
            if ($otherJobs->whereNotIn('status', ['failed', 'cancelled'])->exists()
                || MediaAsset::query()->where('clip_id', $clip->id)->exists()
                || CreditTransaction::query()->where('reference_id', $job->id)->where('type', 'debit')->exists()) {
                return 0;
            }
            $reservations = CreditReservation::query()->whereIn('generation_job_id',
                GenerationJob::query()->where('clip_id', $clip->id)->select('id'))->lockForUpdate()->get();
            if ($reservations->contains(fn (CreditReservation $reservation) => ! in_array($reservation->status, ['released', 'expired'], true))
                || ((int) $job->credits_reserved > 0 && ! $reservations->contains(
                    fn (CreditReservation $reservation) => $reservation->generation_job_id === $job->id
                        && $reservation->user_id === $user->id && (int) $reservation->amount === (int) $job->credits_reserved
                ))) {
                return 0;
            }

            return Clip::query()->whereKey($clip->id)->where('status', 'processing')->update(['status' => 'failed']);
        }, 3));
    }

    /**
     * Why an active job may be resolved once every proof in resolve() holds, or null.
     * Seven-day stale work (unchanged), running work well past its execution deadline,
     * or pending work that never reached a worker.
     */
    public function reasonFor(GenerationJob $job): ?string
    {
        if ($this->attention->forJob($job) === 'stale') {
            return 'stale_generation_abandoned';
        }
        if ($job->status === 'running') {
            $timeout = $this->timeoutFor($job);
            if ($timeout === null || ! $job->started_at || ! $job->updated_at) {
                return null;
            }
            $grace = (int) config('generation.monitor.abandoned_grace_minutes', 60);

            return $this->lastActivity($job)->addSeconds($timeout + 30)->addMinutes($grace)->lte(now())
                ? 'overdue_generation_abandoned' : null;
        }
        if ($job->status === 'pending' && $job->created_at) {
            $minutes = (int) config('generation.monitor.lost_pending_minutes', 120);

            return $job->created_at->lte(now()->subMinutes($minutes)) ? 'lost_pending_generation' : null;
        }

        return null;
    }

    /**
     * When the abandonment windows in reasonFor() first apply to an active job, or null
     * when resolve() would not act on it. Read-only; the proofs in resolve() still decide.
     */
    public function resolvableAt(GenerationJob $job): ?\Carbon\CarbonInterface
    {
        $timeout = $this->timeoutFor($job);
        if ($timeout === null || $job->provider_job_id !== null || ! $job->updated_at) {
            return null;
        }
        $deadline = $this->lastActivity($job)->addSeconds($timeout + 30);
        if ($job->status === 'running') {
            return $job->started_at ? $deadline->addMinutes((int) config('generation.monitor.abandoned_grace_minutes', 60)) : null;
        }
        if ($job->status === 'pending' && $job->created_at) {
            $lost = $job->created_at->copy()->addMinutes((int) config('generation.monitor.lost_pending_minutes', 120));

            return $lost->gt($deadline) ? $lost : $deadline;
        }

        return null;
    }

    private function timeoutFor(GenerationJob $job): ?int
    {
        if (! in_array($job->job_class, self::JOB_CLASSES, true)) {
            return null;
        }

        if (($job->request_metadata['scene_style'] ?? '') === Reels\ReelScenes::WIDE) return Reels\ReelScenes::WIDE_TIMEOUT;
        return (int) (new ReflectionClass($job->job_class))->getDefaultProperties()['timeout'];
    }

    private function lastActivity(GenerationJob $job): \Carbon\CarbonInterface
    {
        $lastActivity = $job->updated_at->copy();
        if ($job->started_at && $job->started_at->gt($lastActivity)) {
            $lastActivity = $job->started_at->copy();
        }

        return $lastActivity;
    }
}
