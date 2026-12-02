<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class GenerationTemporaryStorage
{
    public function root(): string
    {
        $root = rtrim((string) config('temporary.root', storage_path('app/runtime-temp')), '/');
        if (! str_starts_with($root, '/home/') || str_contains($root, '/../') || str_ends_with($root, '/..')) {
            throw new \RuntimeException('Temporary storage must be under /home.');
        }
        $parent = $root;
        while (! file_exists($parent) && dirname($parent) !== $parent) {
            $parent = dirname($parent);
        }
        $resolved = realpath($parent);
        if ($resolved === false || ($resolved !== '/home' && ! str_starts_with($resolved, '/home/'))) {
            throw new \RuntimeException('Temporary storage resolves outside /home.');
        }

        return $root;
    }

    public function hasSpace(): bool
    {
        $minimum = max(1, (int) config('temporary.minimum_free_bytes', 1073741824));
        // Temp and durable output may live on different mounts on a new host.
        foreach (array_unique([$this->root(), Storage::disk(config('media.temp_disk', 'media_temp'))->path(''),
            Storage::disk(config('media.private_disk', 'media_private'))->path(''),
            Storage::disk(config('media.public_disk', 'public'))->path('')]) as $path) {
            while (! is_dir($path) && dirname($path) !== $path) {
                $path = dirname($path);
            }
            $available = $this->freeBytes($path);
            if ($available === false || $available < $minimum) {
                return false;
            }
        }

        return true;
    }

    protected function freeBytes(string $path): float|false
    {
        return @disk_free_space($path);
    }

    public function cleanup(): void
    {
        if (config('temporary.system_timer', false)) {
            // The root-owned systemd path unit watches this fixed marker.
            // It starts the SAME hourly service, with full process visibility.
            File::put($this->root().'/.cleanup-request', (string) hrtime(true));

            return;
        }
        // Reuse the existing cleanup entry point, including its ready-media guard.
        Artisan::call('media:cleanup-temp', ['--apply' => true]);
    }

    public function begin(string $id): TemporaryWorkspace
    {
        $root = $this->root();
        if (! is_dir($root)) {
            File::makeDirectory($root, 0700, true);
        }
        if (is_link($root) || ! is_writable($root)) {
            throw new \RuntimeException('Temporary workspace root unavailable.');
        }
        $directory = $root.'/attempt-'.hash('sha256', $id).'-'.bin2hex(random_bytes(12));
        File::makeDirectory($directory, 0700);

        try {
            return new TemporaryWorkspace($directory);
        } catch (\Throwable $e) {
            File::deleteDirectory($directory);
            throw $e;
        }
    }
}
