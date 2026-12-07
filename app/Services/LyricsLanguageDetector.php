<?php

namespace App\Services;

final class LyricsLanguageDetector
{
    private const LABELS = ['latin' => 'Latin', 'arabic' => 'Arabic-script', 'devanagari' => 'Devanagari', 'japanese' => 'Japanese', 'hangul' => 'Hangul'];
    private const LANGUAGE_SCRIPTS = [
        'en' => 'latin', 'hi' => 'devanagari',
        'de' => 'latin', 'es' => 'latin', 'fr' => 'latin', 'pt' => 'latin',
        'ja' => 'japanese', 'ko' => 'hangul',
        'ps' => 'arabic', 'fa' => 'arabic', 'fa_af' => 'arabic', 'fa_ir' => 'arabic', 'ur' => 'arabic', 'ar' => 'arabic',
    ];

    /** @return array{script:string,label:string}|null */
    public function detect(string $lyrics, ?string $selected = null): ?array
    {
        preg_match_all('/\p{L}/u', LyricsCharacterCount::withoutMarks($lyrics), $matches);
        $total = count($matches[0]);
        $config = $this->clientConfig();
        if ($total < $config['minimumLetters']) {
            return null;
        }
        $letters = implode('', $matches[0]);
        foreach (['latin' => '/\p{Latin}/u', 'arabic' => '/\p{Arabic}/u', 'devanagari' => '/\p{Devanagari}/u', 'japanese' => '/[\p{Hiragana}\p{Katakana}\p{Han}]/u', 'hangul' => '/\p{Hangul}/u'] as $script => $pattern) {
            // Han alone is ambiguous unless the user selected Japanese.
            if ($script === 'japanese' && $selected !== 'ja' && ! preg_match('/[\p{Hiragana}\p{Katakana}]/u', $letters)) {
                continue;
            }
            if (preg_match_all($pattern, $letters) / $total > $config['dominance']) {
                return ['script' => $script, 'label' => self::LABELS[$script]];
            }
        }

        return null;
    }

    public function language(string $lyrics, ?string $selected = null): ?string
    {
        $script = $this->detect($lyrics, $selected)['script'] ?? null;
        if ($script !== 'arabic') {
            return match ($script) {
                'latin' => 'latin', 'devanagari' => 'hi', 'japanese' => 'ja', 'hangul' => 'ko', default => null,
            };
        }

        $markers = $this->markers();
        $pashto = preg_match('/['.$markers['ps'].']/u', $lyrics);
        $urdu = preg_match('/['.$markers['ur'].']/u', $lyrics);
        return match (true) {
            $pashto && $urdu => null,
            (bool) $pashto => 'ps',
            (bool) $urdu => 'ur',
            (bool) preg_match('/['.$markers['fa'].']/u', $lyrics) => 'fa',
            (bool) preg_match('/['.$markers['ar'].']/u', $lyrics) => 'ar',
            default => null,
        };
    }

    private function markers(): array
    {
        return \App\Services\Pashto\PoemLearningLanguage::MARKERS + ['fa' => 'پچژگ', 'ar' => 'ة'];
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
            'ignoredCharacterRanges' => LyricsCharacterCount::IGNORED,
            'languageMarkers' => $this->markers(),
            'minimumLetters' => 10,
            'dominance' => 0.6,
            'labels' => self::LABELS,
            'languageScripts' => self::LANGUAGE_SCRIPTS,
        ];
    }
}
