<?php

namespace App\Services\Reels;

use Symfony\Component\Process\Process;

final class LyricWaveRenderer
{
    public static function displayText(array $design): array
    {
        array_walk_recursive($design, static function (&$value): void {
            if (is_string($value)) {
                $value = self::stripHarakat($value);
            }
        });

        return $design;
    }

    private static function stripHarakat(string $text): string
    {
        return preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $text) ?? $text;
    }

    public function render(string $directory, string $cover, string $audio, string $output, array $design, float $timeout): void
    {
        if ($timeout < 1) {
            throw new \RuntimeException('Reel render budget exhausted.');
        }
        $payload = $directory.'/lyric-wave.json';
        file_put_contents($payload, json_encode(self::displayText($design), JSON_THROW_ON_ERROR));
        chmod($payload, 0600);
        $this->execute(['render', $directory, $cover, $audio, $output, $payload], $timeout);
    }

    public function legacyWatermark(string $directory, string $backdrop, array $watermark): void
    {
        $payload = $directory.'/reel-watermark.json';
        file_put_contents($payload, json_encode(self::displayText($watermark), JSON_THROW_ON_ERROR));
        chmod($payload, 0600);
        $this->execute(['legacy-watermark', $directory, $backdrop, $payload], 8);
    }

    public function legacyTitle(string $directory, string $title): string
    {
        $payload = $directory.'/legacy-title.json';
        file_put_contents($payload, json_encode(self::stripHarakat($title), JSON_THROW_ON_ERROR));
        chmod($payload, 0600);
        $path = $directory.'/legacy-title.png';
        $this->execute(['legacy-title', $directory, $path, $payload], 8);

        return $path;
    }

    private function execute(array $arguments, float $timeout): void
    {
        $directory = $arguments[1];
        $process = new Process(['/usr/bin/python3', resource_path('reels/lyric-wave.py'), ...$arguments], env: [
            'TMPDIR' => $directory, 'MAGICK_TEMPORARY_PATH' => $directory,
            'SHRANG_REEL_ARTWORK_TIMEOUT' => (string) $timeout, 'PYTHONDONTWRITEBYTECODE' => '1',
        ]);
        $process->setTimeout($timeout + 2);
        $process->disableOutput();
        $process->run();
        if (! $process->isSuccessful()) {
            throw new \RuntimeException('Reel artwork or encoding failed.');
        }
    }
}
