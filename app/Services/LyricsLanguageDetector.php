<?php

namespace App\Services;

final class LyricsLanguageDetector
{
    private const LABELS = [
        'en' => 'English', 'hi' => 'Hindi', 'ps' => 'Pashto', 'ur' => 'Urdu',
        'ar' => 'Arabic', 'fa' => 'Dari/Farsi',
    ];

    private const PASHTO_HINTS = 'ټډړږښګځڅڼۍې';
    private const URDU_HINTS = 'ٹڈڑںےھ';
    private const ARABIC_HINTS = 'ةى';
    private const PERSIAN_HINTS = 'پچژگ';

    /** @return array{language:string,label:string}|null */
    public function detect(string $lyrics): ?array
    {
        $latin = $this->count('/\p{Latin}/u', $lyrics);
        $devanagari = $this->count('/\p{Devanagari}/u', $lyrics);
        $arabic = $this->count('/\p{Arabic}/u', $lyrics);
        $total = $latin + $devanagari + $arabic;

        if ($total < 3) {
            return null;
        }
        if ($devanagari >= 3 && $devanagari / $total >= 0.7) {
            return $this->result('hi');
        }
        if ($latin >= 3 && $latin / $total >= 0.7) {
            return $this->result('en');
        }
        if ($arabic < 3 || $arabic / $total < 0.7) {
            return null;
        }

        foreach ([
            'ps' => self::PASHTO_HINTS,
            'ur' => self::URDU_HINTS,
            'ar' => self::ARABIC_HINTS,
            'fa' => self::PERSIAN_HINTS,
        ] as $language => $hints) {
            if (preg_match('/['.$hints.']/u', $lyrics) === 1) {
                return $this->result($language);
            }
        }

        return null;
    }

    public function mismatches(?array $detected, string $selected): bool
    {
        if ($detected === null) {
            return false;
        }
        if ($detected['language'] === 'fa') {
            return ! in_array($selected, ['fa', 'fa_af', 'fa_ir'], true);
        }

        return $detected['language'] !== $selected;
    }

    /** @return array<string, mixed> */
    public function clientConfig(): array
    {
        return [
            'minimumLetters' => 3,
            'dominance' => 0.7,
            'hints' => [
                'ps' => self::PASHTO_HINTS,
                'ur' => self::URDU_HINTS,
                'ar' => self::ARABIC_HINTS,
                'fa' => self::PERSIAN_HINTS,
            ],
            'labels' => self::LABELS,
            'persianFamily' => ['fa', 'fa_af', 'fa_ir'],
        ];
    }

    private function count(string $pattern, string $value): int
    {
        return preg_match_all($pattern, $value) ?: 0;
    }

    /** @return array{language:string,label:string} */
    private function result(string $language): array
    {
        return ['language' => $language, 'label' => self::LABELS[$language]];
    }
}
