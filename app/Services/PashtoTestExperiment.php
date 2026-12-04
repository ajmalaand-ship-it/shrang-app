<?php

namespace App\Services;

use App\Models\User;

final class PashtoTestExperiment
{
    public const DIRECTORY = '/home/shrang/experiments/step14-owner-normalized';
    public const PRIOR_DIRECTORY = '/home/shrang/experiments/step14-owner-poems';
    public const MUSIC_CAP = 40;
    public const MARKS = PashtoLongSong::MARKS;

    public function __construct(
        private readonly LyricSyncExperiment $source,
        private readonly string $directory = self::DIRECTORY,
    ) {}

    public static function normalizeForTest(string $poem): string
    {
        return PashtoLongSong::normalize($poem);
    }

    public static function additions(string $original, string $marked): ?array
    {
        return PashtoLongSong::additions($original, $marked);
    }

    public function directory(): string
    {
        return $this->directory;
    }

    public function results(User $user): array
    {
        $this->source->manifest($user);

        return $this->read('manifest.json');
    }

    public function read(string $file): array
    {
        $path = $this->directory.'/'.$file;

        return is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];
    }

    public function write(string $file, array $data): void
    {
        $path = tempnam($this->directory, 'write-');
        try {
            $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            if (file_put_contents($path, $json) !== strlen($json) || ! chmod($path, 0600) || ! rename($path, $this->directory.'/'.$file)) {
                throw new \RuntimeException('Experiment file could not be saved.');
            }
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function review(User $user, string $category, string $id, array $input): void
    {
        $data = $this->results($user);
        abort_unless(match ($category) {
            'marks', 'reference' => isset($data['poems'][$id]),
            'pairs' => isset($data['pairs'][$id]) && self::readyPair($data, $data['pairs'][$id]),
            default => false,
        }, 404);

        $lock = fopen($this->directory.'/reviews.lock', 'c');
        abort_unless($lock, 503);
        try {
            abort_unless(flock($lock, LOCK_EX), 503);
            $reviews = $this->read('reviews.json');
            abort_if($category === 'pairs' && isset($reviews[$category][$id]), 409);
            $reviews[$category][$id] = $input;
            $this->write('reviews.json', $reviews);
        } finally {
            fclose($lock);
        }
    }

    public static function readyPair(array $data, array $pair): bool
    {
        return ($data['calls'][$pair['sides']['A']]['status'] ?? '') === 'ready'
            && ($data['calls'][$pair['sides']['B']]['status'] ?? '') === 'ready';
    }

    public function audio(User $user, string $id, string $side): string
    {
        $data = $this->results($user);
        $take = $data['pairs'][$id]['sides'][$side] ?? '';
        abort_unless(preg_match('/\A[a-z0-9-]+\z/', $take) && ($data['calls'][$take]['status'] ?? '') === 'ready', 404);
        $path = $this->directory.'/'.$take.'.mp3';
        abort_unless(is_readable($path), 404);

        return $path;
    }
}
