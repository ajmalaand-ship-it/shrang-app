<?php

namespace App\Services;

final class LyricsLanguageDetector
{
    private const LABELS = ['latin' => 'Latin', 'arabic' => 'Arabic-script', 'devanagari' => 'Devanagari'];
    private const LANGUAGE_SCRIPTS = [
        'en' => 'latin', 'hi' => 'devanagari',
        'ps' => 'arabic', 'fa' => 'arabic', 'fa_af' => 'arabic', 'fa_ir' => 'arabic', 'ur' => 'arabic', 'ar' => 'arabic',
    ];

    /** @return array{script:string,label:string}|null */
    public function detect(string $lyrics): ?array
    {
        preg_match_all('/\p{L}/u', $lyrics, $matches);
        $total = count($matches[0]);
        $config = $this->clientConfig();
        if ($total < $config['minimumLetters']) {
            return null;
        }
        $letters = implode('', $matches[0]);
        foreach (['latin' => '/\p{Latin}/u', 'arabic' => '/\p{Arabic}/u', 'devanagari' => '/\p{Devanagari}/u'] as $script => $pattern) {
            if (preg_match_all($pattern, $letters) / $total > $config['dominance']) {
                return ['script' => $script, 'label' => self::LABELS[$script]];
            }
        }

        return null;
    }

    public function mismatches(?array $detected, string $selected): bool
    {
        $expected = self::LANGUAGE_SCRIPTS[$selected] ?? null;

        return $detected !== null && $expected !== null && $detected['script'] !== $expected;
    }

    /** @return array<string, mixed> */
    public function clientConfig(): array
    {
        return [
            'minimumLetters' => 10,
            'dominance' => 0.6,
            'labels' => self::LABELS,
            'languageScripts' => self::LANGUAGE_SCRIPTS,
        ];
    }
}
