<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\File;

/** Temporary Step 12A files only; no song, reel, billing or generation writes. */
final class LyricSyncExperiment
{
    public function __construct(private string $directory = '/home/shrang/experiments/lyric-sync-step12a') {}

    public function manifest(User $user): array
    {
        abort_unless($user->isAdmin() && $user->is_active, 403);
        abort_unless(is_file($this->directory.'/manifest.json'), 404);
        $data = json_decode(File::get($this->directory.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        abort_unless(hash_equals((string) ($data['owner_id'] ?? ''), (string) $user->id), 403);

        return $data;
    }

    public function songs(User $user): array
    {
        $data = $this->manifest($user);
        foreach ($data['songs'] as &$song) {
            foreach (['A', 'B', 'C'] as $method) {
                $path = $this->directory.'/'.$song['key'].'-'.$method.'.json';
                try {
                    $song['methods'][$method] = is_file($path)
                        ? json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR)
                        : ['status' => 'pending', 'segments' => []];
                } catch (\JsonException) {
                    // Interrupted experiments can leave partial files; keep them for recovery.
                    $song['methods'][$method] = ['status' => 'error', 'error_code' => 'alignment_result_incomplete', 'segments' => []];
                }
            }
            // Internal ownership/storage identifiers never need to reach the view.
            unset($song['clip_id'], $song['asset_id'], $song['created_at']);
        }
        unset($song);

        return $data['songs'];
    }

    public function audio(User $user, string $key): string
    {
        $song = $this->song($user, $key);
        abort_unless(($song['audio_file'] ?? '') === $key.'.wav', 404);
        $path = $this->directory.'/'.$key.'.wav';
        abort_unless(is_file($path), 404);

        return $path;
    }

    public function votes(User $user): array
    {
        $this->manifest($user);
        $path = $this->directory.'/votes.json';

        return is_file($path) ? json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR) : [];
    }

    public function vote(User $user, string $key, string $method): void
    {
        $this->song($user, $key);
        abort_unless(in_array($method, ['A', 'B', 'C'], true), 422);
        $lock = fopen($this->directory.'/votes.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX)) abort(503);
        try {
            $votes = $this->votes($user);
            $votes[$key] = ['method' => $method, 'updated_at' => now()->toIso8601String()];
            $temp = $this->directory.'/votes-'.bin2hex(random_bytes(8)).'.tmp';
            if (file_put_contents($temp, json_encode($votes, JSON_THROW_ON_ERROR)) === false) abort(503);
            chmod($temp, 0600);
            if (! rename($temp, $this->directory.'/votes.json')) abort(503);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function song(User $user, string $key): array
    {
        abort_unless(preg_match('/\Asong-[1-5]\z/', $key), 404);
        foreach ($this->manifest($user)['songs'] as $song) {
            if ($song['key'] === $key) return $song;
        }
        abort(404);
    }
}
