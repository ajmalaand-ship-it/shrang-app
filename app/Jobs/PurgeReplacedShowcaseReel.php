<?php

namespace App\Jobs;

use App\Models\MediaAsset;
use App\Services\AccountWriteGuard;
use App\Services\MediaStorageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class PurgeReplacedShowcaseReel implements ShouldQueue
{
    use Dispatchable, Queueable;

    public int $tries = 5;

    public int $backoff = 3600;

    public function __construct(
        private readonly string $assetId,
        private readonly string $replacementKey,
        private readonly int $notBefore,
    ) {}

    public function handle(MediaStorageService $storage): void
    {
        if (now()->getTimestamp() < $this->notBefore) {
            throw new \RuntimeException('The retired reel retention period has not ended.');
        }

        DB::transaction(function () use ($storage): void {
            $owner = MediaAsset::whereKey($this->assetId)->value('user_id');
            if (! $owner) {
                return;
            }
            AccountWriteGuard::lock((string) $owner);
            $old = MediaAsset::whereKey($this->assetId)->lockForUpdate()->first();
            if (! $old || $old->type !== 'reel_video' || $old->is_primary || $old->is_temp
                || ! in_array($old->lifecycle_status, ['retired', 'delete_failed'], true)
                || ($old->metadata['showcase_replacement_key'] ?? null) !== $this->replacementKey
                || ($old->metadata['showcase_purge_after'] ?? null) !== $this->notBefore
                || ! in_array($old->storage_disk, [config('media.public_disk'), config('media.private_disk')], true)) {
                return;
            }

            $replacement = MediaAsset::where('clip_id', $old->clip_id)->where('user_id', $owner)
                ->where('type', 'reel_video')->where('is_primary', true)->where('is_temp', false)
                ->where('lifecycle_status', 'ready')->where('storage_key', '!=', $old->storage_key)->first();
            if (! $replacement || ! Storage::disk($replacement->storage_disk)->exists($replacement->storage_key)) {
                throw new \RuntimeException('A playable primary reel must exist before purging an older reel.');
            }

            if (! $storage->deleteAsset($old)) {
                throw new \RuntimeException('The retired reel could not be removed.');
            }
        });
    }
}
