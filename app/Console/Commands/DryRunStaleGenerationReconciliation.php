<?php

namespace App\Console\Commands;

use App\Models\GenerationJob;
use App\Services\StaleGenerationDryRunService;
use Illuminate\Console\Command;

final class DryRunStaleGenerationReconciliation extends Command
{
    protected $signature = 'generation:reconcile-stale-dry-run
        {--job-id=* : Explicit generation job UUID(s); at least one is required}
        {--json : Emit the complete report as JSON}';

    protected $description = 'Classify explicitly selected stale generation jobs without changing any state';

    public function handle(StaleGenerationDryRunService $service): int
    {
        $ids = array_values(array_unique(array_filter(
            array_map('strval', (array) $this->option('job-id'))
        )));

        if ($ids === []) {
            $this->error('DRY-RUN requires at least one explicit --job-id. No state changed.');

            return self::FAILURE;
        }

        $jobs = GenerationJob::query()
            ->whereIn('id', $ids)
            ->orderBy('created_at')
            ->get()
            ->keyBy(fn (GenerationJob $job): string => (string) $job->id);
        $missing = array_values(array_diff($ids, $jobs->keys()->all()));

        if ($missing !== []) {
            $this->error('No report produced because one or more explicit job IDs were not found.');
            $this->line('Missing job IDs: '.implode(', ', $missing));
            $this->line('No state changed.');

            return self::FAILURE;
        }

        $reports = array_map(
            fn (string $id): array => $service->classify($jobs->get($id)),
            $ids
        );

        $this->warn('DRY-RUN ONLY: no jobs, clips, queues, Redis, credits, payments, media, records, or providers are changed.');

        if ($this->option('json')) {
            $this->line((string) json_encode($reports, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->table(
            ['Job', 'Job state', 'Clip', 'Media', 'Billing', 'Classifications', 'Proposed action', 'Automatic safe', 'Decision', 'Reason'],
            array_map(fn (array $report): array => [
                $report['job_id'],
                $report['current_job_state'],
                $report['clip_state'],
                $report['media_evidence']['durable_output'] ? 'durable expected output' : 'no durable expected output',
                $report['billing_evidence']['state'],
                implode(', ', $report['classifications']),
                $report['proposed_reconciliation_action'],
                $report['automatic_write_safe'] ? 'yes' : 'no',
                $report['decision'],
                $report['reason'],
            ], $reports)
        );

        return self::SUCCESS;
    }
}
