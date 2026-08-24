<?php

namespace App\Console\Commands;

use App\Models\MediaAsset;
use App\Services\MediaExceptionRepairService;
use Illuminate\Console\Command;
use Throwable;

class MediaRepairExceptionCommand extends Command
{
    protected $signature = 'media:repair-exception
        {--action= : separate-shared-key, refresh-metadata, or restore-from-asset}
        {--asset-id= : Explicit target MediaAsset UUID}
        {--source-asset-id= : Explicit proven alternate MediaAsset UUID}
        {--target-key= : Explicit new managed storage key}
        {--apply : Perform the guarded repair}';

    protected $description = 'Dry-run or apply one explicit deterministic media exception repair';

    public function handle(MediaExceptionRepairService $repair): int
    {
        $action = (string) $this->option('action');
        $assetId = (string) $this->option('asset-id');
        if ($assetId === '') return $this->refuse('asset_id_required');
        $asset = MediaAsset::query()->find($assetId);
        if (! $asset) return $this->refuse('asset_not_found');
        $apply = (bool) $this->option('apply');

        try {
            $result = match ($action) {
                'separate-shared-key' => $repair->separateSharedKey($asset, (string) $this->option('target-key'), $apply),
                'refresh-metadata' => $repair->refreshMetadata($asset, $apply),
                'restore-from-asset' => $this->restore($repair, $asset, $apply),
                default => throw new \RuntimeException('unsupported_action'),
            };
        } catch (Throwable $e) {
            return $this->refuse($e->getMessage());
        }

        $this->line('mode='.($apply ? 'APPLY' : 'DRY-RUN'));
        $this->line('scanned=1');
        $this->line('result='.$result);

        return self::SUCCESS;
    }

    private function restore(MediaExceptionRepairService $repair, MediaAsset $asset, bool $apply): string
    {
        $sourceId = (string) $this->option('source-asset-id');
        $source = $sourceId === '' ? null : MediaAsset::query()->find($sourceId);
        if (! $source) throw new \RuntimeException('source_asset_required');

        return $repair->restoreFromAsset($asset, $source, $apply);
    }

    private function refuse(string $reason): int
    {
        $safeReason = preg_replace('/[^a-z0-9_-]/i', '_', $reason) ?: 'refused';
        $this->line('mode='.($this->option('apply') ? 'APPLY' : 'DRY-RUN'));
        $this->line('scanned=0');
        $this->line('result=refused');
        $this->line('reason='.$safeReason);

        return self::FAILURE;
    }
}
