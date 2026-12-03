<?php

namespace App\Services;

use Illuminate\Support\Facades\File;

/** One attempt's private scratch files and subprocess environment. */
final class TemporaryWorkspace
{
    private array $previous = [];

    private $lease;

    public function __construct(public readonly string $directory)
    {
        $this->lease = fopen($directory.'/.active.lock', 'x');
        if (! $this->lease || ! flock($this->lease, LOCK_EX | LOCK_NB)) {
            throw new \RuntimeException('Temporary workspace lease unavailable.');
        }
        // PHP caches its temp directory for the worker lifetime. Resolve the stable
        // directory before pointing subprocesses at scratch that this attempt removes.
        sys_get_temp_dir();
        foreach (['TMPDIR', 'TMP', 'TEMP', 'MAGICK_TEMPORARY_PATH'] as $key) {
            $this->previous[$key] = getenv($key);
            putenv($key.'='.$directory);
        }
    }

    public function close(): void
    {
        try {
            // Only this attempt's randomly named directory, never source media.
            if (! File::deleteDirectory($this->directory)) {
                \Illuminate\Support\Facades\Log::warning('Temporary workspace cleanup deferred', ['reason_code' => 'temporary_cleanup_unavailable']);
            }
        } finally {
            if (is_resource($this->lease)) {
                fclose($this->lease);
            }
            foreach ($this->previous as $key => $value) {
                putenv($value === false ? $key : $key.'='.$value);
            }
        }
    }
}
