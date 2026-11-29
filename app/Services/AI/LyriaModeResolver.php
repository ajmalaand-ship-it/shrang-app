<?php

namespace App\Services\AI;

use InvalidArgumentException;

final class LyriaModeResolver
{
    private const MODES = [
        'dev_clip_30' => ['provider' => 'developer', 'model' => 'lyria-3-clip-preview', 'hint' => '', 'duration_seconds' => 30],
        'dev_pro_60' => ['provider' => 'developer', 'model' => 'lyria-3-pro-preview', 'hint' => ' Up to 1 minute.', 'duration_seconds' => 60],
        'dev_pro_180' => ['provider' => 'developer', 'model' => 'lyria-3-pro-preview', 'hint' => ' Up to 3 minutes.', 'duration_seconds' => 180],
        'vertex_002_30' => ['provider' => 'vertex', 'model' => 'lyria-002', 'hint' => '', 'duration_seconds' => 30],
        'vertex_lyria3_pro' => ['provider' => 'vertex_interactions', 'model' => 'lyria-3-pro-preview', 'hint' => '', 'duration_seconds' => 180],
    ];

    /** Preserve existing language policies; Step 8A languages use Pro 60s. */
    public static function songMode(?string $storedMode, string $language = 'en', ?string $pashtoMode = null): string
    {
        if ($language === 'ps') {
            return $pashtoMode ?? 'dev_clip_30';
        }
        if (in_array($language, ['de', 'es', 'fr', 'pt', 'ja', 'ko'], true)) {
            return 'dev_pro_60';
        }

        return $storedMode ?? 'dev_pro_60';
    }

    public static function song(?string $storedMode, string $language = 'en', ?string $pashtoMode = null): array
    {
        return self::resolve(self::songMode($storedMode, $language, $pashtoMode), 'dev_pro_60');
    }

    public static function resolve(?string $storedMode, string $missingDefault): array
    {
        $mode = $storedMode ?? $missingDefault;

        if (! isset(self::MODES[$mode])) {
            throw new InvalidArgumentException('Unsupported AI generation mode.');
        }

        return self::MODES[$mode];
    }
}
