<?php

namespace App\Console\Commands;

use App\Models\MediaAsset;
use App\Services\MediaStorageService;
use Illuminate\Console\Command;

class MediaReconcileStorageCommand extends Command
{
    protected $signature = 'media:reconcile-storage {--apply : Perform verified moves} {--id=* : Explicit MediaAsset UUIDs} {--limit=100 : Maximum assets}';

    protected $description = 'Classify or safely reconcile MediaAsset physical storage';

    public function handle(MediaStorageService $storage): int
    {
        $limit = max(1, min(1000, (int) $this->option('limit')));
        $ids = array_values(array_filter((array) $this->option('id')));
        $query = MediaAsset::query()->with('clip:id,visibility,moderation_status');
        if ($ids !== []) {
            $query->whereIn('id', $ids);
        }
        $assets = $query->orderBy('id')->limit($limit)->get();
        $counts = [];
        foreach ($assets as $asset) {
            $duplicatePrimary = $asset->is_primary && MediaAsset::query()
                ->where('clip_id', $asset->clip_id)->where('type', $asset->type)
                ->where('is_primary', true)->where('id', '!=', $asset->id)->exists();
            if ($duplicatePrimary) {
                $category = 'duplicate_conflicting_asset';
            } else {
                try {
                    $category = $storage->reconcile($asset, (bool) $this->option('apply'));
                } catch (\RuntimeException $e) {
                    $category = str_contains($e->getMessage(), 'destination conflict')
                        ? 'destination_conflict'
                        : 'manual_review';
                }
            }
            $counts[$category] = ($counts[$category] ?? 0) + 1;
        }
        ksort($counts);
        $this->line('mode='.(($this->option('apply')) ? 'APPLY' : 'DRY-RUN'));
        $this->line('scanned='.$assets->count());
        foreach ($counts as $category => $count) {
            $this->line($category.'='.$count);
        }

        return self::SUCCESS;
    }
}
