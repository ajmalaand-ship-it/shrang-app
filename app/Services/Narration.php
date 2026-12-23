<?php

namespace App\Services;

use App\Models\MusicLabSong;
use App\Models\User;
use App\Services\AI\PoemVoice;
use Ramsey\Uuid\Uuid;

final class Narration
{
    public const VOICES = [
        'deep' => 'Algenib', 'calm' => 'Charon', 'friendly' => 'Achird',
        'soft' => 'Achernar', 'warm' => 'Sulafat', 'clear' => 'Erinome',
    ];
    public const TYPES = ['poem', 'story', 'podcast', 'news'];
    // Words/minute. Pashto poem median (17 lab readings), timed type tests,
    // scaled by relative median words/second across six identical-voice samples per locale.
    public const RATES = [
        'ps' => ['poem' => 107, 'story' => 180, 'podcast' => 175, 'news' => 160],
        'fa_af' => ['poem' => 95, 'story' => 160, 'podcast' => 156, 'news' => 142],
        'fa_ir' => ['poem' => 83, 'story' => 140, 'podcast' => 136, 'news' => 124],
    ];
    public const SETTINGS = 'narration_settings';

    public static function direction(string $language, string $type, string $feeling): string
    {
        $approved = trans("music_lab.direction_$language", [], 'en');
        if ($type === 'poem' && $feeling === 'deep') {
            return $approved;
        }
        $accent = match ($language) {
            'ps' => 'Afghan Pashto', 'fa_af' => 'Afghan Dari', 'fa_ir' => 'Iranian Farsi',
        };
        $style = match ($type) {
            'poem' => 'Read poetry slowly, with feeling, short pauses at line endings and longer pauses between stanzas.',
            'story' => 'Tell a story to one listener with natural changes of pace and pauses.',
            'podcast' => 'Speak as a friendly conversational podcast host.',
            'news' => 'Read a news bulletin clearly and steadily. Stay factual and composed.',
        };
        $tone = match ($feeling) {
            'deep' => 'Use deep, heartfelt expression and meaningful pauses without exaggeration.',
            'warm' => 'Use gentle warmth and restrained expression.',
            'calm' => 'Use a quiet, simple, even delivery.',
        };
        $ending = $language === 'ps' ? mb_substr($approved, mb_strpos($approved, 'The final')) : '';

        return trim("Speak in native $accent. Speak, never sing. Read every word exactly as written. $style $tone $ending");
    }

    public static function sampleToken(string $key): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, 'shrang:narration:samples:20261223:'.$key)->toString();
    }

    public static function sample(string $key): ?MusicLabSong
    {
        // Only this release's designated samples can be streamed, never arbitrary lab recordings.
        $keys = User::where('role', 'admin')->pluck('id')->map(
            fn ($id) => hash('sha256', 'music-lab:'.$id.':'.self::sampleToken($key))
        );

        return MusicLabSong::whereIn('exposure_key', $keys)->where('status', 'ready')->first();
    }

    public static function settings(): array
    {
        $value = app(AdminSettingsService::class)->get(self::SETTINGS, []);
        return is_array($value) ? $value : (json_decode($value, true) ?: []);
    }

    public static function choices(?User $user): array
    {
        $settings = self::settings();
        if (!$user || (!$user->isAdmin() && empty($settings['everyone']))) {
            return [];
        }
        $choices = [];
        foreach (array_keys(PoemVoice::LANGUAGES) as $language) {
            $types = self::TYPES;
            $voices = array_keys(self::VOICES);
            if (!$user->isAdmin()) {
                $types = array_values(array_intersect($types, $settings['types'][$language] ?? []));
                $voices = array_values(array_intersect($voices, $settings['voices'][$language] ?? []));
            }
            if ($types && $voices) {
                $choices[$language] = compact('types', 'voices') + ['rates' => self::RATES[$language]];
            }
        }
        return $choices;
    }

    public static function estimate(string $text, string $language, string $type): array
    {
        $words = count(preg_split('/[\s\p{Z}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY));
        $rate = self::RATES[$language][$type];
        $seconds = (int) ceil(60 * $words / $rate);
        $tier = $seconds <= 30 ? 30 : ($seconds <= 60 ? 60 : 180);

        return ['seconds' => $seconds, 'tier' => $tier, 'remove' => max(0, $words - 3 * $rate)];
    }
}
