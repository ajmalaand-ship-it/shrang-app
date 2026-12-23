<?php

namespace App\Services;

use App\Models\MusicLabSong;
use App\Models\User;
use App\Services\AI\PoemVoice;
use App\Support\ListeningTrial;
use App\Support\SpokenText;

final class Narration
{
    public const VOICES = [
        'smooth' => 'Algieba', 'strong' => 'Alnilam', 'firm' => 'Orus', 'crisp' => 'Rasalgethi',
        'lively' => 'Sadachbia', 'steady' => 'Schedar', 'relaxed' => 'Umbriel', 'casual' => 'Zubenelgenubi',
        'bright' => 'Autonoe', 'gentle' => 'Despina', 'confident' => 'Kore', 'cheerful' => 'Laomedeia',
        'fresh' => 'Leda', 'warm' => 'Sulafat', 'light' => 'Zephyr',
    ];
    public const MALE = ['smooth', 'strong', 'firm', 'crisp', 'lively', 'steady', 'relaxed', 'casual'];
    public const TYPES = ['poem', 'story', 'podcast', 'news'];
    // Median sample words/minute. Scale PS Yalda and news rates by relative sample speed.
    // Podcast retains its previous pace relative to story until separately measured.
    public const RATES = [
        'ps' => ['poem' => 126, 'story' => 181, 'podcast' => 176, 'news' => 137],
        'fa_af' => ['poem' => 113, 'story' => 163, 'podcast' => 158, 'news' => 123],
        'fa_ir' => ['poem' => 101, 'story' => 145, 'podcast' => 141, 'news' => 110],
    ];
    public const SETTINGS = 'narration_settings';

    public static function direction(string $language, string $type, string $feeling): string
    {
        return SpokenText::style($type, $feeling);
    }

    public static function spoken(string $text, string $language): string
    {
        $settings = self::settings();

        return SpokenText::prepare($text, $language === 'ps' ? $settings['method'] : 'PLAIN',
            $settings['readings'][$language] ?? []);
    }

    public static function sample(string $key): ?MusicLabSong
    {
        return ListeningTrial::recording($key);
    }

    public static function settings(): array
    {
        $value = app(AdminSettingsService::class)->get(self::SETTINGS, []);
        $settings = is_array($value) ? $value : (json_decode($value, true) ?: []);
        if (empty($settings['roster'])) {
            $settings['voices'] = ['ps' => array_keys(self::VOICES)];
        }

        return $settings + ['method' => 'PLAIN', 'readings' => [], 'types' => []];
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
                $choices[$language] = compact('types', 'voices') + ['rates' => self::RATES[$language], 'male' => self::MALE];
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
