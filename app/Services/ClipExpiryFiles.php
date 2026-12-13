<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\MediaAsset;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class ClipExpiryFiles
{
    private const RUNTIME = 'clip_expiry_runtime';

    public function disks(): array
    {
        return array_values(array_unique(array_filter([
            config('media.public_disk'), config('media.private_disk'), config('media.temp_disk'), 'local',
            ...MediaAsset::distinct()->pluck('storage_disk')->all(),
        ])));
    }

    public function index(array $disks): array
    {
        $index = [];
        foreach ($disks as $disk) {
            foreach ($this->prefixes() as $prefix) {
                foreach ($this->disk($disk)->allFiles($prefix) as $key) {
                    preg_match_all('/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}/i', $key, $ids);
                    foreach ($ids[0] as $id) {
                        $index[strtolower($id)][] = [$disk, $key];
                    }
                }
            }
        }
        $root = app(GenerationTemporaryStorage::class)->root();
        if (is_dir($root) && ! is_link($root)) {
            foreach ($this->disk(self::RUNTIME)->allFiles() as $key) {
                if (preg_match('~^attempt-([a-f0-9]{64})-[a-f0-9]{24}/~D', $key, $match)) {
                    $index[$match[1]][] = [self::RUNTIME, $key];
                }
            }
        }

        return $index;
    }

    public function manifest(Clip $clip, array $disks, array $index): array
    {
        $jobs = $clip->generationJobs()->pluck('id')->all();
        $matched = [];
        foreach ([$clip->id, ...$jobs] as $id) {
            array_push($matched, ...($index[strtolower($id)] ?? []), ...($index[hash('sha256', $id)] ?? []));
        }
        $keys = $clip->mediaAssets()->pluck('storage_key');
        if ($clip->cover_image_key) {
            $keys->push($clip->cover_image_key);
        }
        foreach ($keys->unique() as $key) {
            foreach ($disks as $disk) {
                $matched[] = [$disk, $key];
            }
        }

        $files = [];
        foreach ($matched as [$disk, $key]) {
            $id = $disk.':'.$key;
            if (isset($files[$id]) || ! $this->exists($disk, $key) || $this->shared($clip, $key)) {
                continue;
            }
            $files[$id] = ['disk' => $disk, 'key' => $key, 'bytes' => $this->disk($disk)->size($key), 'state' => 'pending'];
        }
        uasort($files, fn ($first, $second) => (str_ends_with($first['key'], '/.active.lock') <=> str_ends_with($second['key'], '/.active.lock')));

        return array_values($files);
    }

    public function fingerprint(array $file): string
    {
        $disk = $this->disk($file['disk']);
        $key = $file['key'];

        return hash('sha256', json_encode([$file['disk'], $key, $disk->size($key), $disk->lastModified($key)], JSON_THROW_ON_ERROR));
    }

    public function delete(Clip $clip, array $file): string
    {
        ['disk' => $disk, 'key' => $key] = $file;
        if ($this->shared($clip, $key)) {
            return 'shared';
        }
        if (! $this->exists($disk, $key)) {
            return 'absent';
        }

        if (! hash_equals($file['fingerprint'], $this->fingerprint($file))) {
            throw new RuntimeException('expiry_file_changed');
        }
        $storage = $this->disk($disk);
        $lease = null;
        try {
            if ($disk === self::RUNTIME) {
                $lock = $storage->path(strtok($key, '/').'/.active.lock');
                if (is_link($lock)) {
                    throw new RuntimeException('unsafe_runtime_lease');
                }
                if (is_file($lock)) {
                    $lease = fopen($lock, 'r');
                    if (! $lease || ! flock($lease, LOCK_EX | LOCK_NB)) {
                        throw new RuntimeException('active_runtime_lease');
                    }
                }
            }
            if (! $storage->delete($key) || $storage->exists($key)) {
                throw new RuntimeException('expiry_storage_delete_failed');
            }

            return 'deleted';
        } finally {
            if (is_resource($lease)) {
                fclose($lease);
            }
        }
    }

    private function shared(Clip $clip, string $key): bool
    {
        return MediaAsset::where('storage_key', $key)->where(fn ($query) => $query->whereNull('clip_id')->orWhere('clip_id', '!=', $clip->id))->exists()
            || Clip::where('cover_image_key', $key)->whereKeyNot($clip->id)->exists();
    }

    private function prefixes(): array
    {
        return array_unique([...config('media.managed_prefixes'), ...config('media.temp_prefixes')]);
    }

    private function exists(string $disk, string $key): bool
    {
        if (str_contains($key, "\\") || str_contains($key, "\0")
            || array_intersect(explode('/', $key), ['', '.', '..'])
            || ($disk !== self::RUNTIME && ! in_array(strtok($key, '/'), $this->prefixes(), true))) {
            throw new RuntimeException('unsafe_expiry_key');
        }
        $storage = $this->disk($disk);
        if ($disk === self::RUNTIME || config("filesystems.disks.$disk.driver") === 'local') {
            $root = realpath($storage->path(''));
            $path = $storage->path($key);
            if (is_link($path) || (file_exists($path) && (! $root || ! str_starts_with((string) realpath($path), $root.'/')))) {
                throw new RuntimeException('unsafe_expiry_path');
            }
        }

        return $storage->fileExists($key);
    }

    private function disk(string $disk): FilesystemAdapter
    {
        if ($disk === self::RUNTIME) {
            return Storage::build(['driver' => 'local', 'root' => app(GenerationTemporaryStorage::class)->root(), 'throw' => true]);
        }
        if (! in_array(config("filesystems.disks.$disk.driver"), ['local', 's3'], true)) {
            throw new RuntimeException('unrecognized_expiry_disk');
        }

        return Storage::disk($disk);
    }
}
