<?php

namespace App\Console\Commands;

use App\Models\AccountDeletion;
use App\Models\User;
use App\Services\AccountDeletionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AccountDeletionRecoveryCommand extends Command
{
    protected $signature = 'account:deletion-recover {operation?} {--finish} {--restore} {--resume}';

    protected $description = 'Inspect a deletion operation, or explicitly finish purge / restore an uncommitted operation';

    public function handle(AccountDeletionService $service): int
    {
        if ($this->option('resume')) {
            if ($this->argument('operation') || $this->option('finish') || $this->option('restore')) {
                return self::FAILURE;
            }
            foreach (AccountDeletion::whereIn('state', ['waiting', 'purge_required'])->orderBy('updated_at')->limit(25)->get() as $operation) {
                try {
                    if ($operation->state === 'purge_required') {
                        $service->finish($operation->id);
                    } elseif ($user = User::find($operation->user_id)) {
                        $service->delete($user);
                    }
                } catch (\Throwable) {
                    Log::warning('Account deletion completion will be retried.');
                }
            }

            return self::SUCCESS;
        }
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
