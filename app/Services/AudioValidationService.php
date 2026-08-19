<?php

namespace App\Services;

use Symfony\Component\Process\Process;

class AudioValidationService
{
    public function decode(string $encoded): ?string
    {
        if ($encoded === '') {
            return null;
        }
        $decoded = base64_decode($encoded, true);

        return is_string($decoded) && strlen($decoded) >= 1000 ? $decoded : null;
    }

    public function probeMp3(string $path): ?array
    {
        if (! is_file($path) || filesize($path) < 1000) {
            return null;
        }
        $process = new Process(['/usr/bin/ffprobe', '-v', 'error', '-show_entries', 'format=format_name,duration', '-of', 'json', $path]);
        $process->setTimeout(15);
        $process->run();
        if (! $process->isSuccessful()) {
            return null;
        }
        $probe = json_decode($process->getOutput(), true);
        $format = strtolower((string) ($probe['format']['format_name'] ?? ''));
        $duration = (float) ($probe['format']['duration'] ?? 0);
        if (! str_contains($format, 'mp3') || $duration <= 0) {
            return null;
        }

        return ['format' => 'mp3', 'duration_seconds' => $duration];
    }
}
