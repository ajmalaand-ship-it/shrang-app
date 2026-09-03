<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\GenerationJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class GenerationTerminalService
{
    public function __construct(private readonly CreditService $credits) {}

    public function fail(string $generationJobId, string $reasonCode, ?CreditService $credits = null): bool
    {
        $failureContext = DB::transaction(function () use ($generationJobId, $reasonCode, $credits): ?array {
            $job = GenerationJob::query()->whereKey($generationJobId)->lockForUpdate()->first();
            if (! $job || ! in_array($job->status, ['pending', 'running'], true)) {
                return null;
            }

            $job->update([
                'status' => 'failed',
                'completed_at' => now(),
                'error_message' => 'Generation ended before durable output was completed.',
            ]);
            if ($job->clip_id) {
                Clip::query()->whereKey($job->clip_id)->where('status', 'processing')->update(['status' => 'failed']);
            }
            ($credits ?? $this->credits)->releaseReservation($generationJobId);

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
}
