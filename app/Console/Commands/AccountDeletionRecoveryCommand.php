<?php

namespace App\Console\Commands;

use App\Models\AccountDeletion;
use App\Services\AccountDeletionService;
use Illuminate\Console\Command;

class AccountDeletionRecoveryCommand extends Command
{
    protected $signature = 'account:deletion-recover {operation?} {--finish} {--restore}';

    protected $description = 'Inspect a deletion operation, or explicitly finish purge / restore an uncommitted operation';

    public function handle(AccountDeletionService $service): int
    {
        if (! $this->argument('operation')) {
            if ($this->option('finish') || $this->option('restore')) {
                return self::FAILURE;
            }
            AccountDeletion::whereNotIn('state', ['complete', 'aborted'])->each(fn ($row) => $this->line($row->id.' '.$row->state));

            return self::SUCCESS;
        }
        $operation = AccountDeletion::findOrFail($this->argument('operation'));
        if ($this->option('finish') && $this->option('restore')) {
            return self::FAILURE;
        }
        if ($this->option('restore')) {
            $service->restore($operation->id);
            $this->line('aborted');

            return self::SUCCESS;
        }
        if ($this->option('finish')) {
            $state = $service->finish($operation->id);
            $this->line($state);

            return $state === 'complete' ? self::SUCCESS : self::FAILURE;
        }
        $this->line($operation->state);

        return self::SUCCESS;
    }
}
