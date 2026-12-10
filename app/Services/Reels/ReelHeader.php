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

    public const FIELDS = ['opening_line_1', 'opening_line_2'];

    public static function intro(Clip $clip, bool $allowLyricFallback = true, array $input = []): array
    {
        $lines = [];
        foreach (self::FIELDS as $field) {
            $line = self::clean(is_string($input[$field] ?? null) ? $input[$field] : '');
            if ($line !== '') {
                $lines[] = mb_substr($line, 0, 60);
            }
        }

        return ['title' => self::title($clip, $allowLyricFallback), 'opening_lines' => $lines,
            'language' => (string) $clip->language];
    }

    public static function endCard(string $locale): array
    {
        if (! array_key_exists($locale, config('interface.locales'))) {
            $locale = 'en';
        }

        return ['locale' => $locale, 'brand' => config('interface.locales.'.$locale.'.brand'),
            'tagline' => __('reel_photo.end_tagline', [], $locale),
            'direction' => app(\App\Services\LanguageService::class)->getDirection($locale)->value];
    }

    private static function clean(string $text): string
    {
        $text = preg_replace('/[\p{Cc}\x{061C}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', ' ', $text) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
