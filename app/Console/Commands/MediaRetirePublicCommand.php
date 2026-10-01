<?php

namespace App\Console\Commands;

use App\Models\MediaAsset;
use App\Services\MediaStorageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class MediaRetirePublicCommand extends Command
{
    protected $signature = 'media:retire-public {--dry-run : Only report (the default)} {--apply : Move retired files to the private disk} {--manifest= : Manifest path for --apply (default: storage/app/private)}';

    protected $description = 'Move retired media files off the public disk to the private disk (never deletes)';

    public function handle(MediaStorageService $storage): int
    {
        if ($this->option('apply') && $this->option('dry-run')) {
            $this->error('Choose either --dry-run or --apply.');

            return self::FAILURE;
        }
        $apply = (bool) $this->option('apply');
        $public = (string) config('media.public_disk', 'public');
        $counts = [];
        $manifest = [];
        $failed = 0;
        $assets = MediaAsset::query()->where('storage_disk', $public)->where('lifecycle_status', 'retired')
            ->where('is_temp', false)->orderBy('id')->get();
        foreach ($assets as $asset) {
            try {
                $result = $storage->moveRetiredOffPublicDisk($asset, null, $apply);
            } catch (\Throwable) {
                $result = 'failed';
                $failed++;
            }
            $counts[$result] = ($counts[$result] ?? 0) + 1;
            if ($result === 'moved') {
                $manifest[] = ['asset_id' => $asset->id, 'key' => $asset->storage_key, 'from' => $public, 'to' => config('media.private_disk', 'media_private')];
            }
        }
        $this->line('mode='.($apply ? 'APPLY' : 'DRY-RUN'));
        $this->line('retired_on_public_disk='.$assets->count());
        ksort($counts);
        foreach ($counts as $category => $count) {
            $this->line($category.'='.$count);
        }
        if ($apply && $manifest !== []) {
            $path = $this->option('manifest') ?: storage_path('app/private/media-retire-public-'.gmdate('Ymd-His').'.json');
            File::put($path, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            @chmod($path, 0600);
            $this->line('manifest='.$path);
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
