<?php

namespace App\Jobs;

use App\Services\CardCover;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class BuildCardCover implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $uniqueFor = 3600;

    public function __construct(public string $assetId) {}

    public function uniqueId(): string
    {
        return $this->assetId;
    }

    public function handle(CardCover $cards): void
    {
        $cards->build($this->assetId);
    }
}
