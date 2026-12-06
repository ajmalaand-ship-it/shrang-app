<?php

namespace App\Jobs;

use App\Services\FeaturePermissionCampaign;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class SendFeaturePermissionEmail implements ShouldQueue
{
    use Queueable;

    public int $timeout = 45;

    public function __construct(public readonly string $ownerId) {}

    public function handle(FeaturePermissionCampaign $campaign): void
    {
        $campaign->sendToOwner($this->ownerId);
    }
}
