<?php

namespace App\Console\Commands;

use App\Models\MediaAsset;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class MediaCleanupTempCommand extends Command
{
    protected $signature = 'media:cleanup-temp {--apply : Delete eligible application-owned temp artifacts} {--age-hours= : Conservative minimum age}';

    protected $description = 'Report or remove stale files only from the managed media temp disk';

    public function handle(): int
    {
        $diskName = (string) config('media.temp_disk', 'media_temp');
        $disk = Storage::disk($diskName);
        $hours = max(24, (int) ($this->option('age-hours') ?: config('media.temp_retention_hours', 48)));
        $cutoff = now()->subHours($hours)->timestamp;
        $eligible = [];
        foreach ((array) config('media.temp_prefixes') as $prefix) {
            foreach ($disk->allFiles($prefix) as $key) {
                if ($disk->lastModified($key) >= $cutoff) {
                    continue;
                }
                $readyReference = MediaAsset::query()->where('storage_disk', $diskName)
                    ->where('storage_key', $key)->where('lifecycle_status', 'ready')->exists();
                if (! $readyReference) {
                    $eligible[] = $key;
                }
            }
        }
        $deleted = 0;
        if ($this->option('apply')) {
            foreach (array_unique($eligible) as $key) {
                if ($disk->delete($key)) {
                    MediaAsset::query()->where('storage_disk', $diskName)->where('storage_key', $key)
                        ->where('is_temp', true)->delete();
                    $deleted++;
                }
            }
        }
        $this->line('mode='.($this->option('apply') ? 'APPLY' : 'DRY-RUN'));
        $this->line('eligible='.count(array_unique($eligible)));
        $this->line('deleted='.$deleted);

        return self::SUCCESS;
    }
}
