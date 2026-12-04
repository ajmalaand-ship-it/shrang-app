<?php

namespace App\Services;

use App\Jobs\GenerateSongJob;
use App\Models\GenerationJob;
use App\Models\MediaAsset;

final class SongVoices
{
    public const DEFAULT = 'no_preference';
    public const LEGACY = [self::DEFAULT, 'male', 'female'];

    // Exact voice instructions used for the approved Step 13 listening takes.
    public const PROMPTS = [
        'duet' => "Voice: male-and-female duet, one male singer and one female singer\nImportant: use both singers in a duet.",
        'choir' => "Voice: choir vocals, a group of singers singing together\nImportant: use a choir throughout.",
    ];

    public static function values(): array
    {
        return [...self::LEGACY, ...array_keys(self::PROMPTS)];
    }

    public static function normalize(?string $voice): string
    {
        $voice = match ($voice) {
            'deep_male', 'warm_male' => 'male',
            'soft_female', 'strong_female' => 'female',
            default => $voice,
        };

        return in_array($voice, self::values(), true) ? $voice : self::DEFAULT;
    }

    public static function savedFor(MediaAsset $audio): string
    {
        $jobs = GenerationJob::query()->where('clip_id', $audio->clip_id)
            ->where('job_class', GenerateSongJob::class)->where('status', 'done');
        $job = $audio->generation_job_id
            ? $jobs->whereKey($audio->generation_job_id)->first()
            : $jobs->latest()->first();
        $voice = $job?->request_metadata['voice'] ?? $job?->retry_request['input']['voice'] ?? null;

        return self::normalize(is_string($voice) ? $voice : null);
    }
}
