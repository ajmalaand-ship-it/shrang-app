<?php

namespace App\Console\Commands;

use App\Services\GenerationBillingAuditService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AuditGenerationBilling extends Command
{
    protected $signature = 'generation:audit-billing {--job-id=* : Explicit generation job UUID; repeatable} {--json : Emit sanitized JSON}';

    protected $description = 'Read-only reservation, ledger, and GenerationJob billing comparison for explicit job IDs';

    public function handle(GenerationBillingAuditService $audit): int
    {
        $ids = array_values(array_unique(array_map('strval', (array) $this->option('job-id'))));
        if ($ids === [] || count($ids) > 50 || collect($ids)->contains(fn (string $id): bool => ! Str::isUuid($id))) {
            $this->error('Provide 1-50 explicit generation job UUIDs with repeated --job-id options.');

            return self::INVALID;
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement('SET TRANSACTION READ ONLY');
        }
        DB::beginTransaction();
        try {
            $report = ['read_only' => true, 'jobs' => $audit->audit($ids)];
            if ($this->option('json')) {
                $this->line((string) json_encode($report, JSON_UNESCAPED_SLASHES));
            } else {
                $this->table(
                    ['Job ref', 'Reservation', 'Debit', 'Metadata charged', 'Classification', 'Manual review'],
                    collect($report['jobs'])->map(fn (array $job): array => [
                        $job['job_ref'],
                        $job['found'] ? implode('+', $job['reservation_truth']['statuses']) ?: 'none' : 'not found',
                        $job['found'] ? $job['ledger_truth']['debit_count'].'/'.$job['ledger_truth']['debit_amount'] : 'not found',
                        $job['found'] ? ($job['job_metadata']['credits_charged'] ?? 'null') : 'not found',
                        $job['classification'],
                        $job['manual_review'] ? 'YES' : 'NO',
                    ])->all(),
                );
            }

            return self::SUCCESS;
        } finally {
            DB::rollBack();
        }
    }
}
