<?php

namespace App\Console\Commands;

use App\Models\GenerationJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class MonitorStaleGeneration extends Command
{
    protected $signature = 'generation:monitor-stale {--json : Emit sanitized JSON}';

    protected $description = 'Report stale active generation states without changing application, queue, billing, or media state';

    public function handle(): int
    {
        $staleDays = (int) config('generation.monitor.stale_days', 7);
        $pendingMinutes = (int) config('generation.monitor.pending_minutes', 30);
        $runningMinutes = (array) config('generation.monitor.running_minutes', []);
        $jobs = GenerationJob::query()->whereIn('status', ['pending', 'running'])
            ->get(['id', 'job_class', 'status', 'created_at', 'started_at']);
        $stale = $jobs->filter(fn (GenerationJob $job): bool => $job->created_at !== null
            && $job->created_at->lte(now()->subDays($staleDays)));
        $staleIds = $stale->modelKeys();
        $attention = $jobs->reject(fn (GenerationJob $job): bool => in_array($job->getKey(), $staleIds, true))
            ->filter(function (GenerationJob $job) use ($pendingMinutes, $runningMinutes): bool {
                $type = class_basename((string) $job->job_class);
                $threshold = $job->status === 'pending' ? $pendingMinutes : (int) ($runningMinutes[$type] ?? 30);
                $clock = $job->status === 'running' ? ($job->started_at ?? $job->created_at) : $job->created_at;

                return $clock !== null && $clock->lte(now()->subMinutes($threshold));
            });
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
        if ($report['stale_total'] > 0) {
            Log::warning('Stale generation states detected', $report);
        }
        if ($this->option('json')) {
            $this->line((string) json_encode($report, JSON_UNESCAPED_SLASHES));
        } else {
            $this->info("Stale active generation jobs (>={$staleDays} days): ".$report['stale_total']);
            $this->table(['Job type', 'Status', 'Count'], array_map(fn (array $g): array => [$g['job_type'], $g['status'], $g['count']], $report['stale_groups']));
            $this->info('Attention-threshold active generation jobs: '.$report['attention_total']);
            $this->table(['Job type', 'Status', 'Count'], array_map(fn (array $g): array => [$g['job_type'], $g['status'], $g['count']], $report['attention_groups']));
        }

        return self::SUCCESS;
    }
}
