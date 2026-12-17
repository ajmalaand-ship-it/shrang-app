<?php

namespace App\Jobs\Concerns;

use App\Models\GenerationJob;
use App\Services\AccountWriteGuard;
use App\Services\GenerationErrorCatalog;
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
                $this->retryOrFailGeneration($id, GenerationFailureDiagnostics::make('storage_error', 'Temporary disk reserve unavailable.', $this->attempts()),
                    delay: (int) config('temporary.retry_seconds', 180) * $this->attempts());

                return;
            }
        }
        try {
            $workspace = $temporary->begin($id);
        } catch (\Throwable $error) {
            $this->retryOrFailGeneration($id, GenerationFailureDiagnostics::make('storage_error', 'Temporary workspace unavailable.', $this->attempts(), exception: $error),
                delay: (int) config('temporary.retry_seconds', 180) * $this->attempts());
            return;
        }
        try {
            $work();
        } catch (\Throwable $error) {
            $diagnostics = GenerationFailureDiagnostics::fromResult([], $error->getMessage(), $this->attempts(), $error);
            $this->retryOrFailGeneration($id, $diagnostics);
        } finally {
            $workspace->close();
        }
    }

    private function retryOrFailGeneration(string $id, array $diagnostics, ?int $startedAttempt = null, ?int $delay = null): void
    {
        $code = $diagnostics['error_code'];
        $attempt = $this->attempts();
        // Only a pre-dispatch workspace failure or an explicit 429 proves no work was accepted.
        $safe = ($delay !== null && $code === 'storage_error')
            || (($diagnostics['provider_http_status'] ?? null) === 429
                && GenerationErrorCatalog::code($code) === 'provider_rate_limited');
        if ($this->job && $attempt < 3 && $safe) {
            $scheduled = false;
            AccountWriteGuard::generationOutput($id, static function () use ($id, $startedAttempt, $delay, &$scheduled): void {
                $current = GenerationJob::query()->findOrFail($id);
                if ($startedAttempt !== null && $current->attempts !== $startedAttempt) {
                    return;
                }
                $metadata = $current->request_metadata ?? [];
                // A fresh paid request is authorized only after a known transient result.
                if ($delay === null) {
                    $metadata['provider_retry_number'] = min(3, (int) ($metadata['provider_retry_number'] ?? 1) + 1);
                }
                $current->update(['progress_stage' => 'queued', 'request_metadata' => $metadata]);
                $scheduled = true;
            });
            if ($scheduled) {
                $this->release($delay ?? ($attempt === 1 ? 15 : 45));
            }
            return;
        }

        app(GenerationTerminalService::class)->failOrDefer($id, 'terminal_provider_or_output_failure', null, $startedAttempt, $diagnostics);
    }
}
