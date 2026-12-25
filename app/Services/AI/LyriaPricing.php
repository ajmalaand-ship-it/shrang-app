<?php

namespace App\Services\AI;

use RuntimeException;

final class LyriaPricing
{
    public const SOURCE = 'https://ai.google.dev/gemini-api/docs/pricing#lyria-3';

    public const VERIFIED = '2026-09-09';

    public function quote(string $provider, string $model, int $count): array
    {
        if ($provider === 'gemini_tts' && $model === PoemVoice::MODEL && $count > 0) {
            return PoemVoice::quote($count);
        }

        if ($provider === 'elevenlabs' && $model === ElevenLabsProvider::MODEL && in_array($count, ElevenLabsHelper::DURATIONS, true)) {
            return [
                'micro_usd' => 2500 * $count,
                'reference' => 'https://elevenlabs.io/pricing/api;unit=second;unit_micro_usd=2500',
            ];
        }

        $unit = match ($provider.':'.$model) {
            'developer:lyria-4', 'developer_interactions:lyria-4' => 100000,
            'developer:lyria-3-clip-preview' => 40000,
            'developer:lyria-3-pro-preview', 'developer_interactions:lyria-3.5' => 80000,
            default => throw new RuntimeException('Provider pricing is unavailable.'),
        };
        if ($count < 1 || $count > 1000) {
            throw new RuntimeException('Billable count is unavailable.');
        }

        $source = $model === 'lyria-3.5' ? 'https://ai.google.dev/gemini-api/docs/pricing#lyria-3-5' : self::SOURCE;
        $verified = $model === 'lyria-3.5' ? '2026-12-04' : self::VERIFIED;

        if ($model === 'lyria-4') {
            $source = 'https://ai.google.dev/gemini-api/docs/music-generation';
            $verified = '2026-12-24';
        }

        return ['micro_usd' => $unit * $count, 'reference' => $source.';verified='.$verified.';unit_micro_usd='.$unit];
    }
}
