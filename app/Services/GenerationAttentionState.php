<?php

namespace App\Services;

use App\Models\GenerationJob;

final class GenerationAttentionState
{
    public function forJob(GenerationJob $job): ?string
    {
        if (! in_array($job->status, ['pending', 'running'], true) || ! $job->created_at) {
            return null;
        }

        if ($job->created_at->lte(now()->subDays((int) config('generation.monitor.stale_days', 7)))) {
            return 'stale';
        }

        $type = class_basename((string) $job->job_class);
        $threshold = $job->status === 'pending'
            ? (int) config('generation.monitor.pending_minutes', 30)
            : (int) (config("generation.monitor.running_minutes.{$type}") ?? 30);
        $clock = $job->status === 'running' ? ($job->started_at ?? $job->created_at) : $job->created_at;

        return $clock->lte(now()->subMinutes($threshold)) ? 'attention' : null;
    }
}
