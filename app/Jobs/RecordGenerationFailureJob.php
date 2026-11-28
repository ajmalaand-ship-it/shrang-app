<?php

namespace App\Jobs;

use App\Models\GenerationJob;
use App\Services\GenerationTerminalService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Retries a generation job's terminal failure that could not be saved at the time
 * (for example while the database was unavailable). Never calls a provider.
 */
class RecordGenerationFailureJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const BACKOFF = [60, 120, 300, 600, 900, 1800];

    public const RETRY_HOURS = 24;

    public int $timeout = 60;

    public function __construct(
        public readonly string $generationJobId,
        public readonly string $reasonCode,
        public readonly ?int $attempt = null,
        public readonly ?array $diagnostics = null,
    ) {
        $this->onQueue('default');
    }

    public function backoff(): array
    {
        return self::BACKOFF;
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addHours(self::RETRY_HOURS);
    }

    public function handle(GenerationTerminalService $terminal): void
    {
        DB::transaction(function () use ($terminal): void {
            // Same first lock as the terminal service. A newer attempt owns the job now.
            $job = GenerationJob::query()->whereKey($this->generationJobId)->lockForUpdate()->first(['id', 'status', 'attempts']);
            if (! $job || ($this->attempt !== null && (int) $job->attempts !== $this->attempt)) {
                return;
            }
            $terminal->fail($this->generationJobId, $this->reasonCode, null, $this->diagnostics);
        });
    }

    public function failed(?\Throwable $exception): void
    {
        Log::error('Deferred generation failure could not be recorded', [
            'generation_job_id' => $this->generationJobId,
            'reason_code' => $this->reasonCode,
        ]);
    }
}
