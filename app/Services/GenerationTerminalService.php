<?php

namespace App\Services;

use App\Jobs\RecordGenerationFailureJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class GenerationTerminalService
{
    public function __construct(private readonly CreditService $credits) {}

    public function fail(string $generationJobId, string $reasonCode, ?CreditService $credits = null, ?array $diagnostics = null): bool
    {
        $failureContext = DB::transaction(function () use ($generationJobId, $reasonCode, $credits, $diagnostics): ?array {
            $job = GenerationJob::query()->whereKey($generationJobId)->lockForUpdate()->first();
            if (! $job || ! in_array($job->status, ['pending', 'running'], true)) {
                return null;
            }

            $diagnostics ??= GenerationFailureDiagnostics::make(GenerationErrorCatalog::code($reasonCode), $reasonCode, (int) $job->attempts);
            $metadata = $job->request_metadata ?? [];
            $metadata['failure'] = $diagnostics;
            if (isset($metadata['song_content_retry'])) {
                $metadata['song_content_retry']['result'] = 'failed';
            }
            $metadata['failed_progress_stage'] = $job->progress_stage === 'queued'
                ? ($metadata['last_work_stage'] ?? 'queued')
                : ($job->progress_stage ?? ($job->status === 'pending' ? 'queued' : 'generating'));
            $providerResponse = $job->provider_response ?? [];
            foreach (['provider_http_status' => 'http_status', 'finish_reason' => 'finish_reason', 'block_reason' => 'block_reason'] as $source => $target) {
                if (($diagnostics[$source] ?? null) !== null) {
                    $providerResponse[$target] = $diagnostics[$source];
                }
            }
            $job->update([
                'status' => 'failed',
                'progress_stage' => 'failed',
                'completed_at' => now(),
                'error_message' => $diagnostics['error_code'],
                'request_metadata' => $metadata,
                'provider_response' => $providerResponse,
            ]);
            if ($job->clip_id && $job->job_class !== \App\Jobs\GenerateCoverImageJob::class) {
                Clip::query()->whereKey($job->clip_id)->where('status', 'processing')->update(['status' => 'failed']);
            }
            ($credits ?? $this->credits)->releaseReservation($generationJobId);

            if (($metadata['cover_mode'] ?? null) === 'automatic') {
                DB::afterCommit(fn()=>app(ProductAnalytics::class)->capture('auto_cover_failed',$job->user_id,'auto-cover-failed:'.$job->id,now()->toIso8601String(),['generation_type'=>'cover']));
            }
            return [
                'generation_job_id' => $generationJobId,
                'job_type' => class_basename((string) $job->job_class),
                'reason_code' => $reasonCode,
            ];
        });

        if ($failureContext === null) {
            return false;
        }

        try {
            Log::warning('Generation terminal failure recorded', [
                ...$failureContext,
            ]);
        } catch (\Throwable) {
            // Diagnostic logging must not overturn the committed terminal lifecycle.
        }

        return true;
    }

    /**
     * Record a terminal failure now or, if that write fails (for example the database is
     * unavailable), retry it later from the Redis queue instead of leaving the job active.
     * Never rethrows, so a provider is not called again because the failure was unsaved.
     * $attempt, when given, lets the retry stand down if a newer attempt has started.
     */
    public function failOrDefer(string $generationJobId, string $reasonCode, ?CreditService $credits = null, ?int $attempt = null, ?array $diagnostics = null): void
    {
        try {
            $this->fail($generationJobId, $reasonCode, $credits, $diagnostics);

            return;
        } catch (\Throwable) {
            // Fall through to a durable retry; the unsaved failure must not keep the job running.
        }
        $context = ['generation_job_id' => $generationJobId, 'reason_code' => $reasonCode];
        try {
            RecordGenerationFailureJob::dispatch($generationJobId, $reasonCode, $attempt, $diagnostics)
                ->delay(now()->addSeconds(RecordGenerationFailureJob::BACKOFF[0]));
        } catch (\Throwable) {
            try {
                Log::error('Generation terminal failure could not be recorded or deferred', $context);
            } catch (\Throwable) {
                // The stale monitor still resolves proven-abandoned work later.
            }

            return;
        }
        try {
            Log::warning('Generation terminal failure deferred', $context);
        } catch (\Throwable) {
            // Diagnostic logging must not undo the queued retry.
        }
    }
}
