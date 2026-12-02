<?php

namespace App\Jobs\Concerns;

use App\Services\AccountWriteGuard;
use App\Services\GenerationFailureDiagnostics;
use App\Services\GenerationTemporaryStorage;
use App\Services\GenerationTerminalService;
use Illuminate\Support\Facades\Log;

trait UsesGenerationTemporaryStorage
{
    private function withTemporaryStorage(string $id, \Closure $work): void
    {
        $temporary = app(GenerationTemporaryStorage::class);
        if (! $temporary->hasSpace()) {
            try {
                $temporary->cleanup();
            } catch (\Throwable) {
                Log::warning('Temporary storage cleanup deferred', ['reason_code' => 'temporary_cleanup_unavailable']);
            }
            if (! $temporary->hasSpace()) {
                if ($this->attempts() >= $this->tries) {
                    app(GenerationTerminalService::class)->failOrDefer($id, 'temporary_storage_exhausted', null, null,
                        GenerationFailureDiagnostics::make('storage_error', 'Temporary disk reserve still unavailable after cleanup; retries exhausted.', $this->attempts()));
                } else {
                    AccountWriteGuard::progress($id, 'queued');
                    $this->release((int) config('temporary.retry_seconds', 180));
                }

                return;
            }
        }
        $workspace = $temporary->begin($id);
        try {
            $work();
        } finally {
            $workspace->close();
        }
    }
}
