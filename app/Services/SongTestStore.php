<?php

namespace App\Services;

use Illuminate\Support\Facades\File;

final class SongTestStore
{
    public function seed(): array
    {
        $path = storage_path('app/private/song-test-seed.json');

        return is_file($path) ? json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR) : [];
    }

    public function allows(?\App\Models\User $user): bool
    {
        return $user?->isAdmin() && (string) $user->id === (string) ($this->seed()['owner'] ?? '');
    }

    public function read(): array
    {
        $path = storage_path('app/private/song-test-state.json');

        return is_file($path) ? json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR) : [];
    }

    public function update(\Closure $change): void
    {
        $path = storage_path('app/private/song-test-state.json');
        $lock = fopen($path.'.lock', 'c');
        if ($lock === false) {
            throw new \RuntimeException('Could not open the song tests lock.');
        }

        try {
            if (! flock($lock, LOCK_EX)) {
                throw new \RuntimeException('Could not lock song tests.');
            }
            File::replace($path, json_encode($change($this->read()), JSON_THROW_ON_ERROR), 0600);
        } finally {
            fclose($lock);
        }
    }

    public function groups(array $state): array
    {
        $first = $this->seed()['group'] ?? null;

        return ($first ? ['timing' => $first] : []) + ($state['groups'] ?? []);
    }
}
