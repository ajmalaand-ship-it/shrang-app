<?php

namespace App\Console\Commands;

use App\Models\GenerationJob;
use App\Services\GenerationAttentionState;
use App\Services\StaleGenerationResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class MonitorStaleGeneration extends Command
{
    protected $signature = 'generation:monitor-stale {--json : Emit sanitized JSON} {--report-only : Inspect without resolving or advancing the scheduled cursor}';

    protected $description = 'Report a bounded batch and safely fail proven abandoned generations';

    public function handle(GenerationAttentionState $attentionState, StaleGenerationResolver $resolver): int
    {
        $staleDays = (int) config('generation.monitor.stale_days', 7);
        $reportOnly = (bool) $this->option('report-only');
        $cursorKey = 'generation:monitor-stale:cursor';
        try {
            $cursor = $reportOnly ? null : Cache::get($cursorKey);
            if ($cursor !== null && (! is_string($cursor) || ! Str::isUuid($cursor))) {
                throw new \RuntimeException('Invalid monitor cursor.');
            }
            $query = GenerationJob::query()->select(['id', 'user_id', 'job_class', 'status', 'created_at', 'started_at', 'updated_at'])->orderBy('id');
            $jobs = (clone $query)->when($cursor, fn ($query) => $query->where('id', '>', $cursor))->limit(25)->get();
            if ($jobs->isEmpty() && $cursor !== null) {
                $jobs = $query->limit(25)->get();
            }
            if (! $reportOnly) {
                // Rotate past uncertain records so they cannot starve later candidates.
                if (! Cache::forever($cursorKey, $jobs->last()?->id)) {
                    throw new \RuntimeException('Monitor cursor unavailable.');
                }
            }
        } catch (\Throwable) {
            $this->error('Generation monitoring is unavailable; no records were resolved.');

            return self::FAILURE;
        }
        $stale = $jobs->filter(fn (GenerationJob $job): bool => $attentionState->forJob($job) === 'stale');
        $attention = $jobs->filter(fn (GenerationJob $job): bool => $attentionState->forJob($job) === 'attention');
        $group = fn ($collection): array => $collection
            ->groupBy(fn (GenerationJob $job): string => class_basename((string) $job->job_class).'|'.$job->status)
            ->map(function ($group, string $key): array {
                [$type, $status] = explode('|', $key, 2);

                return ['job_type' => $type, 'status' => $status, 'count' => $group->count()];
            })->values()->sortBy(fn (array $group): string => $group['job_type'].'|'.$group['status'])->values()->all();
        $report = [
            'stale_policy_days' => $staleDays,
            'stale_total' => $stale->count(),
            'stale_groups' => $group($stale),
            'attention_total' => $attention->count(),
            'attention_groups' => $group($attention),
        ];
        $report['scope'] = 'current_batch';
        $report['batch_limit'] = 25;
        $report['inspected_total'] = $jobs->count();
        $report['report_only'] = $reportOnly;
        $report['resolved_total'] = 0;
        $report['deferred_groups'] = [];
        if (! $reportOnly) {
            foreach ($stale as $job) {
                try {
                    $result = $resolver->resolve($job);
                } catch (\Throwable) {
                    // Unknown inspection/DB errors must never become permission to fail work.
                    $result = 'inspection_failed';
                }
                if ($result === 'resolved') {
                    $report['resolved_total']++;
                } else {
                    $report['deferred_groups'][$result] = ($report['deferred_groups'][$result] ?? 0) + 1;
                }
            }
        }
        if ($report['stale_total'] > 0) {
            Log::warning('Stale generation states detected', $report);
        }
        if ($this->option('json')) {
            $this->line((string) json_encode($report, JSON_UNESCAPED_SLASHES));
        } else {
            $this->info("Current batch: stale active generation jobs (>={$staleDays} days): ".$report['stale_total']);
            $this->table(['Job type', 'Status', 'Count'], array_map(fn (array $g): array => [$g['job_type'], $g['status'], $g['count']], $report['stale_groups']));
            $this->info('Current batch: attention-threshold active generation jobs: '.$report['attention_total']);
            $this->table(['Job type', 'Status', 'Count'], array_map(fn (array $g): array => [$g['job_type'], $g['status'], $g['count']], $report['attention_groups']));
        }

        if (! $this->option('json')) {
            $this->info('Abandoned generations resolved: '.$report['resolved_total']);
        }

        return self::SUCCESS;
    }
}
