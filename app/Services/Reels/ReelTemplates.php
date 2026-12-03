<?php

namespace App\Services\Reels;

final class ReelTemplates
{
    public const LYRICS = [
        'lyric_wave' => 'Lyric Wave',
        'vinyl_spin' => 'Vinyl Spin',
        'now_playing' => 'Now Playing',
        'cinematic_poster' => 'Cinematic Poster',
        'bold_words' => 'Bold Words',
    ];

    public static function setting(string $template): string
    {
        return 'reel_'.$template.'_enabled';
    }
}
