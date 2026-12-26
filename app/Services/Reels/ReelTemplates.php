<?php

namespace App\Services\Reels;

use App\Models\Clip;
use App\Models\MediaAsset;
use App\Services\AdminSettingsService;

final class ReelTemplates
{
    public const AUDIENCE = 'new_reel_styles_everyone';
    public const PICTURE = ['full_picture' => 'Full picture', 'moving_camera' => 'Moving camera'];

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
        return isset(self::PICTURE[$template]) || in_array($template, ['vinyl_spin', 'now_playing'], true);
    }

    public static function available(Clip $clip, ?MediaAsset $audio, AdminSettingsService $settings, ?\App\Models\User $viewer = null): array
    {
        if (! $audio) {
            return [];
        }

        $hasLyrics = self::hasLyrics($clip, $audio);

        $preview = $viewer?->isAdmin() || filter_var($settings->get(self::AUDIENCE, false), FILTER_VALIDATE_BOOLEAN);

        return ($preview ? self::PICTURE : []) + array_filter(self::LYRICS, fn (string $template) =>
            ($hasLyrics || self::supportsWithoutLyrics($template)) && $settings->reelTemplateEnabled($template),
            ARRAY_FILTER_USE_KEY) + self::PHOTO + ($audio->type === 'song_audio' && $clip->mediaAssets()->where('type', 'cover_image')->where('lifecycle_status', 'ready')->where('is_primary', true)->exists()
                ? ReelScenes::styles($clip, (bool) $viewer?->isAdmin(), $settings) : []);
    }

    public static function setting(string $template): string
    {
        return 'reel_'.$template.'_enabled';
    }
}
