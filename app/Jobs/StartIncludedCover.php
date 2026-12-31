<?php

namespace App\Jobs;

use App\Models\GenerationJob;
use App\Services\SongCoverService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class StartIncludedCover implements ShouldQueue, ShouldBeEncrypted
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 150;

    public function __construct(public string $audioId, private array $input)
    {
        $this->onQueue('cover-generation');
    }

    // The account guard scans queue payloads for job IDs. Keep lyrics encrypted.
    public function displayName(): string
    {
        return self::class.' '.$this->audioId;
    }

    public function handle(SongCoverService $covers): void
    {
        $audio = GenerationJob::find($this->audioId);
        if (!$audio || !in_array($audio->status, ['running','done'], true) || $covers->forAudio($audio)) return;
        if ($audio->started_at && $audio->started_at->copy()->addSeconds(5)->isFuture()) {
            $this->release(1);
            return;
        }
        if ($covers->waitingForPrevious($audio)) {
            $this->release(5);
            return;
        }
        $covers->start($audio, $this->input);
    }
}
