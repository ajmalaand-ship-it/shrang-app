<?php

namespace App\Console\Commands;

use App\Models\Clip;
use App\Models\MediaAsset;
use App\Services\MediaStorageService;
use App\Services\PublicMediaExposureScanner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class MediaAuditCommand extends Command
{
    protected $signature = 'media:audit {--limit=1000 : Maximum rows/files per category} {--list : Also print the public-disk files that should not be public (key, reason, size only)}';

    protected $description = 'Read-only MediaAsset and managed-file consistency report';

    public function handle(MediaStorageService $storage, PublicMediaExposureScanner $exposure): int
    {
        $limit = max(1, min(10000, (int) $this->option('limit')));
        $counts = [
            'row_missing_file' => 0,
            'file_without_row' => 0,
            'legacy_key_without_asset' => 0,
            'duplicate_primary' => 0,
            'privacy_storage_mismatch' => 0,
            'non_ready_primary' => 0,
            'public_disk_not_servable' => 0,
        ];
        foreach (MediaAsset::query()->with('clip:id,visibility,moderation_status')->limit($limit)->get() as $asset) {
            if (! Storage::disk($asset->storage_disk)->exists($asset->storage_key)) {
                $counts['row_missing_file']++;
            }
            if ($asset->clip && $asset->storage_disk !== $storage->expectedDiskForAsset($asset)) {
                $counts['privacy_storage_mismatch']++;
            }
            if ($asset->is_primary && $asset->lifecycle_status !== 'ready') {
                $counts['non_ready_primary']++;
            }
        }
        $counts['duplicate_primary'] = MediaAsset::query()
            ->selectRaw('clip_id, type, COUNT(*) AS aggregate')->where('is_primary', true)
            ->groupBy('clip_id', 'type')->havingRaw('COUNT(*) > 1')->limit($limit)->get()->count();
        $counts['legacy_key_without_asset'] = Clip::query()->whereNotNull('cover_image_key')
            ->whereDoesntHave('mediaAssets', fn ($query) => $query->whereColumn('storage_key', 'clips.cover_image_key'))
            ->limit($limit)->count();

        $managedDisks = array_unique([config('media.public_disk'), config('media.private_disk')]);
        foreach ($managedDisks as $disk) {
            foreach ((array) config('media.managed_prefixes') as $prefix) {
                foreach (array_slice(Storage::disk($disk)->allFiles($prefix), 0, $limit) as $key) {
                    // A private card file belongs to the original cover row, never a separate playable asset.
                    if ($disk === config('media.private_disk')
                        && preg_match('~^covers/([a-f0-9-]{36})/cards/([a-f0-9-]{36})-(400|800)\.webp$~D', $key, $parts)
                        && MediaAsset::whereKey($parts[2])->where('clip_id', $parts[1])->where('type', 'cover_image')
                            ->where('is_primary', true)->where('lifecycle_status', 'ready')->exists()) {
                        continue;
                    }
                    if (! MediaAsset::query()->where('storage_disk', $disk)->where('storage_key', $key)->exists()) {
                        $counts['file_without_row']++;
                    }
                }
            }
        }
        $notServable = $exposure->scan();
        $counts['public_disk_not_servable'] = count($notServable);
        if (\Illuminate\Support\Facades\Schema::hasTable('account_deletions')) {
            $counts['account_deletion_pending'] = \App\Models\AccountDeletion::whereNotIn('state', ['complete', 'aborted'])->count();
        }
        $this->line('mode=READ-ONLY');
        foreach ($counts as $category => $count) {
            $this->line($category.'='.$count);
        }

        if ($this->option('list')) {
            foreach (array_slice($notServable, 0, $limit) as $item) {
                $this->line(sprintf('public_disk_not_servable: %s reason=%s bytes=%d', $item['key'], $item['reason'], $item['bytes']));
            }
        }

        return self::SUCCESS;
    }
}
