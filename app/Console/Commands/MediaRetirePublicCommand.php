<?php

namespace App\Console\Commands;

use App\Models\MediaAsset;
use App\Services\MediaStorageService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class MediaRetirePublicCommand extends Command
{
    protected $signature = 'media:retire-public
        {--dry-run : Only report (the default)}
        {--apply : Perform the moves}
        {--superseded : Also retire old versions that were never marked retired (ready, not primary, a ready primary exists)}
        {--reverse= : Undo the changes listed in a manifest written by --apply}
        {--manifest= : Manifest path for --apply (default: storage/app/private)}';

    protected $description = 'Move retired media files off the public disk to the private disk (never deletes)';

    public function handle(MediaStorageService $storage): int
    {
        if ($this->option('apply') && $this->option('dry-run')) {
            $this->error('Choose either --dry-run or --apply.');

            return self::FAILURE;
        }
        $apply = (bool) $this->option('apply');
        if ($this->option('reverse')) {
            return $this->reverse($storage, (string) $this->option('reverse'), $apply);
        }

        $public = (string) config('media.public_disk', 'public');
        $private = (string) config('media.private_disk', 'media_private');
        $counts = [];
        $manifest = [];
        $failed = 0;
        $retired = MediaAsset::query()->where('storage_disk', $public)->where('lifecycle_status', 'retired')
            ->where('is_temp', false)->orderBy('id')->get();
        foreach ($retired as $asset) {
            try {
                $result = $storage->moveRetiredOffPublicDisk($asset, null, $apply);
            } catch (\Throwable) {
                $result = 'failed';
                $failed++;
            }
            $counts[$result] = ($counts[$result] ?? 0) + 1;
            if ($result === 'moved') {
                $manifest[] = $this->entry($asset, 'retired', $public, $private, true);
            }
        }
        $superseded = collect();
        if ($this->option('superseded')) {
            $superseded = MediaAsset::query()->where('storage_disk', $public)->where('lifecycle_status', 'ready')
                ->where('is_primary', false)->where('is_temp', false)->orderBy('clip_id')->orderBy('type')->orderBy('created_at')->get()
                ->filter(fn (MediaAsset $asset): bool => $storage->isSuperseded($asset));
            foreach ($superseded as $asset) {
                try {
                    $result = $storage->retireSuperseded($asset, $apply);
                } catch (\Throwable) {
                    $result = 'failed';
                    $failed++;
                }
                $counts['superseded_'.$result] = ($counts['superseded_'.$result] ?? 0) + 1;
                $this->line(sprintf('superseded clip=%s type=%s row=%s %s', substr((string) $asset->clip_id, 0, 8), $asset->type, substr((string) $asset->id, 0, 8), $result));
                if (in_array($result, ['retired_and_moved', 'retired_file_kept_shared'], true)) {
                    $manifest[] = $this->entry($asset, 'ready', $public, $result === 'retired_and_moved' ? $private : $public, $result === 'retired_and_moved');
                }
            }
        }
        $this->line('mode='.($apply ? 'APPLY' : 'DRY-RUN'));
        $this->line('retired_on_public_disk='.$retired->count());
        if ($this->option('superseded')) {
            $this->line('superseded_candidates='.$superseded->count());
        }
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

    private function entry(MediaAsset $asset, string $previous, string $from, string $to, bool $fileMoved): array
    {
        return ['asset_id' => $asset->id, 'clip_id' => $asset->clip_id, 'type' => $asset->type, 'key' => $asset->storage_key,
            'previous_lifecycle' => $previous, 'from' => $from, 'to' => $to, 'file_moved' => $fileMoved];
    }

    private function reverse(MediaStorageService $storage, string $path, bool $apply): int
    {
        $entries = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($entries)) {
            $this->error('Manifest not found or not valid.');

            return self::FAILURE;
        }
        $counts = [];
        $failed = 0;
        foreach ($entries as $entry) {
            try {
                $result = $storage->restoreFromManifest(is_array($entry) ? $entry : [], $apply);
            } catch (\Throwable) {
                $result = 'failed';
                $failed++;
            }
            $counts[$result] = ($counts[$result] ?? 0) + 1;
        }
        $this->line('mode=REVERSE-'.($apply ? 'APPLY' : 'DRY-RUN'));
        $this->line('entries='.count($entries));
        ksort($counts);
        foreach ($counts as $category => $count) {
            $this->line($category.'='.$count);
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
