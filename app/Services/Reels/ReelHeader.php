<?php

namespace App\Services\Reels;

use App\Models\Clip;

final class ReelHeader
{
    public static function title(Clip $clip, bool $allowLyricFallback = true): string
    {
        $title = self::clean((string) $clip->title);
        if ($title === '' || strcasecmp($title, 'Untitled Clip') === 0) {
            $line = $allowLyricFallback ? (LyricTiming::lines(ClipLyricTiming::lyrics($clip))[0]['text'] ?? '') : '';
            $title = self::clean($line);
        }

        return strcasecmp($title, 'Untitled Clip') === 0 ? '' : $title;
    }

    public static function intro(Clip $clip, bool $allowLyricFallback = true): array
    {
        return ['title' => implode(' ', array_slice(explode(' ', self::title($clip, $allowLyricFallback)), 0, 2))];
    }

    private static function clean(string $text): string
    {
        $text = preg_replace('/[\p{Cc}\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', ' ', $text) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
