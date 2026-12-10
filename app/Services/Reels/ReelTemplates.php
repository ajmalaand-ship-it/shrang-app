<?php

namespace App\Services\Reels;

use App\Models\Clip;
use App\Models\MediaAsset;
use App\Services\AdminSettingsService;

final class ReelTemplates
{
    public const LYRICS = [
        'lyric_wave' => 'Lyric Wave',
        'vinyl_spin' => 'Vinyl Spin',
        'now_playing' => 'Now Playing',
        'cinematic_poster' => 'Cinematic Poster',
        'bold_words' => 'Bold Words',
    ];

    public const PHOTO = [
        'light_leaks' => 'Light Leaks',
        'floating_sparks' => 'Floating Sparks',
        'photo_card' => 'Photo Card',
    ];

    public static function hasLyrics(Clip $clip, MediaAsset $audio): bool
    {
        return $audio->type === 'song_audio' && LyricTiming::lines(ClipLyricTiming::lyrics($clip)) !== [];
    }

    public static function supportsWithoutLyrics(string $template): bool
    {
        return in_array($template, ['vinyl_spin', 'now_playing'], true);
    }

    public static function available(Clip $clip, ?MediaAsset $audio, AdminSettingsService $settings): array
    {
        if (! $audio) {
            return [];
        }

        $hasLyrics = self::hasLyrics($clip, $audio);

        return array_filter(self::LYRICS, fn (string $template) =>
            ($hasLyrics || self::supportsWithoutLyrics($template)) && $settings->reelTemplateEnabled($template),
            ARRAY_FILTER_USE_KEY) + self::PHOTO;
    }

    public static function setting(string $template): string
    {
        return 'reel_'.$template.'_enabled';
    }
}
