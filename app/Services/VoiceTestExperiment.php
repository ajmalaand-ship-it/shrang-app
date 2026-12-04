<?php

namespace App\Services;

use App\Models\User;

final class VoiceTestExperiment
{
    public const RATINGS = ['right' => 'Right voice', 'wrong' => 'Wrong voice', 'quality' => 'Bad quality'];

    public function __construct(
        private readonly LyricSyncExperiment $lyricTest,
        private readonly string $directory = '/home/shrang/experiments/step13-voice-test',
    ) {}

    public function results(User $user): array
    {
        // Song 4 and its derived takes use the existing lyric-test owner boundary.
        $this->lyricTest->manifest($user);

        $manifest = $this->read('manifest.json');

        return $manifest === [] ? [] : $manifest + ['source' => GenerationOutcome::EXPERIMENT];
    }

    public function votes(User $user): array
    {
        $this->results($user);

        return $this->read('votes.json');
    }

    public function audio(User $user, string $take): string
    {
        $this->readyTake($user, $take);
        $path = $this->directory.'/'.$take.'.mp3';
        abort_unless(is_file($path) && is_readable($path), 404);

        return $path;
    }

    public function vote(User $user, string $take, string $rating, ?string $note): void
    {
        $this->readyTake($user, $take);
        abort_unless(isset(self::RATINGS[$rating]), 422);
        $lock = fopen($this->directory.'/votes.lock', 'c');
        abort_unless($lock, 503);
        try {
            abort_unless(flock($lock, LOCK_EX), 503);
            $votes = $this->read('votes.json');
            $votes[$take] = ['rating' => $rating, 'note' => $note];
            $temp = $this->directory.'/vote-'.bin2hex(random_bytes(8)).'.tmp';
            try {
                $json = json_encode($votes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                abort_unless(file_put_contents($temp, $json) === strlen($json), 503);
                abort_unless(chmod($temp, 0600) && rename($temp, $this->directory.'/votes.json'), 503);
            } finally {
                if (is_file($temp)) {
                    unlink($temp);
                }
            }
        } finally {
            fclose($lock);
        }
    }

    private function readyTake(User $user, string $take): void
    {
        abort_unless(preg_match('/\A(?:ps|en)-[a-z]+-[12]\z/', $take), 404);
        $manifest = $this->results($user);
        abort_unless(($manifest['takes'][$take]['status'] ?? null) === 'ready', 404);
    }

    private function read(string $file): array
    {
        $path = $this->directory.'/'.$file;

        return is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : [];
    }
}
