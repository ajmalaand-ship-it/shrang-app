<?php

namespace App\Services;

use RuntimeException;

final class OwnerAlertState
{
    public function __construct(private ?string $directory = null) {}

    private function path(string $name): string
    {
        $this->directory ??= storage_path('app/owner-alerts');
        if (! is_dir($this->directory) && ! mkdir($this->directory, 0700, true) && ! is_dir($this->directory)) {
            throw new RuntimeException('Owner alert state unavailable.');
        }

        return $this->directory.'/'.$name;
    }

    public function locked(callable $callback, bool $mail = false): mixed
    {
        $handle = fopen($this->path($mail ? 'mail.lock' : 'monitor.lock'), 'c');
        if ($handle === false) {
            throw new RuntimeException('Owner alert lock unavailable.');
        }
        if (! flock($handle, $mail ? LOCK_EX : LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return null;
        }
        try {
            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function read(string $name): array
    {
        $path = $this->path($name);
        if (! is_file($path)) {
            return [];
        }
        $value = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        if (! is_array($value)) {
            throw new RuntimeException('Invalid owner alert state.');
        }

        return $value;
    }

    public function write(string $name, array $value): void
    {
        $path = $this->path($name);
        $temporary = tempnam(dirname($path), '.alert-');
        if ($temporary === false) {
            throw new RuntimeException('Owner alert state unavailable.');
        }
        try {
            chmod($temporary, 0600);
            if (file_put_contents($temporary, json_encode($value, JSON_THROW_ON_ERROR)) === false || ! rename($temporary, $path)) {
                throw new RuntimeException('Owner alert state unavailable.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
