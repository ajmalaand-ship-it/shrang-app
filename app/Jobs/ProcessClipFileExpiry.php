<?php

namespace App\Jobs;

use App\Services\ClipExpiryRunner;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class ProcessClipFileExpiry implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $timeout = 120;

    public int $tries = 1;

    public int $uniqueFor = 900;

    public function handle(ClipExpiryRunner $runner): void
    {
        $runner->run();
        app(\App\Services\ScheduleHealth::class)->completed('clip-file-expiry');
    }
}
