<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\MediaAsset;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class AccountDeletionMedia
{
    public function manifest(string $operation, string $userId, array $clipIds, array $jobIds): array
    {
        $logo = \App\Services\Reels\ReelLogo::key($userId);
        $private = config('media.private_disk');
        $files = [];
        foreach ($clipIds as $clipId) {
            foreach (Storage::disk($private)->allFiles('reel-scenes/'.$clipId) as $key) {
                $files[$private.':'.$key] = [$private, $key];
            }
        }
        if (Storage::disk($private)->exists($logo)) {
            $files[$private.':'.$logo] = [$private, $logo];
        }
        $disks = array_unique([config('media.public_disk'), config('media.private_disk'), config('media.temp_disk')]);
        foreach (MediaAsset::where('user_id', $userId)->orWhereIn('clip_id', $clipIds)->get() as $asset) {
            if ($asset->user_id !== $userId || ! in_array($asset->storage_disk, $disks, true)) {
                throw new RuntimeException('media_ownership_review_required');
            }
            if (MediaAsset::where('storage_disk', $asset->storage_disk)->where('storage_key', $asset->storage_key)->where('user_id', '!=', $userId)->exists()) {
                throw new RuntimeException('shared_media_review_required');
            }
            $files[$asset->storage_disk.':'.$asset->storage_key] = [$asset->storage_disk, $asset->storage_key];
        }
        foreach (Clip::whereIn('id', $clipIds)->whereNotNull('cover_image_key')->get() as $clip) {
            foreach ($disks as $disk) {
                if (Storage::disk($disk)->exists($clip->cover_image_key)) {
                    $files[$disk.':'.$clip->cover_image_key] = [$disk, $clip->cover_image_key];
                }
            }
        }
        // Include managed leftovers tied to this account's known clip/job IDs, using existing prefixes.
        $ids = [...$clipIds, ...$jobIds];
        foreach ($disks as $disk) {
            $prefixes = $disk === config('media.temp_disk') ? config('media.temp_prefixes') : config('media.managed_prefixes');
            foreach ($prefixes as $prefix) {
                foreach (Storage::disk($disk)->allFiles($prefix) as $key) {
                    foreach ($ids as $id) {
                        if (str_contains($key, $id)) {
                            $files[$disk.':'.$key] = [$disk, $key];
                            break;
                        }
                    }
                }
            }
        }
        $sessionConfirmations = [];
        if (config('session.driver') === 'file' && is_dir(config('session.files'))) {
            foreach (new \DirectoryIterator(config('session.files')) as $entry) {
                if (! $entry->isFile() || $entry->isLink() || ! preg_match('/^[A-Za-z0-9]{40}$/D', $entry->getFilename())) {
                    continue;
                }
                $data = json_decode(file_get_contents($entry->getPathname()), true);
                if (! is_array($data)) {
                    continue;
                } // Current production uses JSON, never deserialize object payloads.
                $owned = false;
                foreach ($data as $key => $value) {
                    if (str_starts_with($key, 'login_web_') && $value === $userId) {
                        $owned = true;
                    }
                }
                $nonce = $data['google_confirmation'] ?? null;
                if (is_string($nonce) && preg_match('/^[a-f0-9]{64}$/D', $nonce)) {
                    $state = Cache::get('google-confirm:'.$nonce);
                    if (($state['user_id'] ?? null) === $userId) {
                        $owned = true;
                        $sessionConfirmations[$entry->getFilename()] = $nonce;
                    }
                }
                if ($owned) {
                    $files['account_sessions:'.$entry->getFilename()] = ['account_sessions', $entry->getFilename()];
                }
            }
        }
        $result = [];
        foreach ($files as [$disk, $key]) {
            $path = $this->source($disk, $key);
            if (! is_file($path)) {
                continue;
            }
            if (MediaAsset::where('storage_disk', $disk)->where('storage_key', $key)->where('user_id', '!=', $userId)->exists()) {
                throw new RuntimeException('shared_media_review_required');
            }
            $result[] = ['disk' => $disk, 'key' => $key, 'staged' => '.account-deletions/'.$operation.'/'.hash('sha256', $disk.':'.$key).'.bin', 'checksum' => hash_file('sha256', $path), 'confirmation' => $sessionConfirmations[$key] ?? null];
        }

        return $result;
    }

    public function stage(array $files): void
    {
        foreach ($files as $file) {
            $source = $this->source($file['disk'], $file['key']);
            $target = $this->staged($file['staged']);
            if (is_file($target) && ! file_exists($source)) {
                $this->verify($target, $file['checksum']);

                continue;
            }
            if (file_exists($target)) {
                throw new RuntimeException('staging_conflict');
            }
            if ($file['disk'] === 'account_sessions' && (! is_file($source) || hash_file('sha256', $source) !== $file['checksum'])) {
                continue;
            }
            $this->verify($source, $file['checksum']);
            if (! is_dir(dirname($target)) && ! mkdir(dirname($target), 0700, true)) {
                throw new RuntimeException('staging_directory_failed');
            }
            if (stat(dirname($source))['dev'] !== stat(dirname($target))['dev']) {
                throw new RuntimeException('staging_requires_same_filesystem');
            }
            $this->move($source, $target);
        }
    }

    public function restore(array $files): void
    {
        foreach (array_reverse($files) as $file) {
            $source = $this->source($file['disk'], $file['key']);
            $target = $this->staged($file['staged']);
            if ($file['disk'] === 'account_sessions') {
                if (is_file($target)) {
                    $this->remove($target);
                }

continue;
            }
            if (is_file($source) && ! file_exists($target)) {
                $this->verify($source, $file['checksum']);

                continue;
            }
            if (file_exists($source)) {
                throw new RuntimeException('restore_conflict');
            }
            $this->verify($target, $file['checksum']);
            $this->move($target, $source);
        }
        $this->removeEmptyDirectory($files);
    }

    public function purge(array $files): void
    {
        foreach ($files as $file) {
            if (! empty($file['confirmation'])) {
                Cache::forget('google-confirm:'.$file['confirmation']);
                if (Cache::has('google-confirm:'.$file['confirmation'])) {
                    throw new RuntimeException('confirmation_cleanup_failed');
                }
            }
            $path = $this->staged($file['staged']);
            if (file_exists($path)) {
                $this->verify($path, $file['checksum']);
                $this->remove($path);
            }
        }
        $this->removeEmptyDirectory($files);
    }

    protected function move(string $from, string $to): void
    {
        if (! @rename($from, $to)) {
            throw new RuntimeException('media_move_failed');
        }
    }

    protected function remove(string $path): void
    {
        if (! @unlink($path)) {
            throw new RuntimeException('media_purge_failed');
        }
    }

    private function verify(string $path, string $checksum): void
    {
        if (! is_file($path) || is_link($path) || hash_file('sha256', $path) !== $checksum) {
            throw new RuntimeException('media_integrity_failed');
        }
    }

    private function source(string $disk, string $key): string
    {
        if (! in_array($disk, array_unique([config('media.public_disk'), config('media.private_disk'), config('media.temp_disk'), 'account_sessions']), true)
            || $key === '' || str_contains($key, "\0") || str_contains($key, '\\') || str_starts_with($key, '/')
            || array_intersect(explode('/', $key), ['', '.', '..'])) {
            throw new RuntimeException('unsafe_media_path');
        }
        $storage = $disk === 'account_sessions' ? Storage::build(['driver' => 'local', 'root' => config('session.files')]) : Storage::disk($disk);
        $root = realpath($storage->path(''));
        $path = $storage->path($key);
        $parent = dirname($path);
        while (! file_exists($parent) && $parent !== dirname($parent)) {
            $parent = dirname($parent);
        }
        $resolvedParent = realpath($parent);
        if (! $root || ! $resolvedParent || ($resolvedParent !== $root && ! str_starts_with($resolvedParent, $root.DIRECTORY_SEPARATOR))) {
            throw new RuntimeException('unsafe_media_parent');
        }
        if (file_exists($path) && (! $root || ! str_starts_with((string) realpath($path), $root.DIRECTORY_SEPARATOR) || is_link($path))) {
            throw new RuntimeException('unsafe_media_path');
        }

        return $path;
    }

    private function staged(string $key): string
    {
        if (! preg_match('~^\.account-deletions/[0-9a-f-]{36}/[0-9a-f]{64}\.bin$~D', $key)) {
            throw new RuntimeException('unsafe_staging_path');
        }

        return $this->source(config('media.private_disk'), $key);
    }

    private function removeEmptyDirectory(array $files): void
    {
        if ($files) {
            $dir = dirname($this->staged($files[0]['staged']));
            if (is_dir($dir) && ! @rmdir($dir)) {
                throw new RuntimeException('staging_directory_cleanup_failed');
            }
        }
    }
}
