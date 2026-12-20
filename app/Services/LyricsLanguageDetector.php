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

    private function body(string $lyrics): string
    {
        // Only discard an unlabelled Latin heading when Arabic lyrics follow it.
        $lyrics = preg_replace('/\A\h*[^\r\n\p{Arabic}]+\R(?=[\s\S]*\p{Arabic})/u', '', $lyrics);
        $body = Pashto\SongShape::withoutHeading($lyrics);
        $body = preg_replace('/\[[^\]\r\n]*\]|^\h*(?:title\s*:.+|(?:intro|outro|verse|chorus|bridge|pre-chorus|instrumental|closing|refrain)\h*\d*\h*:?)\h*$/imu', ' ', $body);

        return LyricsCharacterCount::withoutMarks($body);
    }

    /** @return array{script:string,label:string}|null */
    public function detect(string $lyrics, ?string $selected = null): ?array
    {
        preg_match_all('/\p{L}/u', $this->body($lyrics), $matches);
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
        $lyrics = $this->body($lyrics);
        if (preg_match('/(?=\p{L})\p{Arabic}/u', $lyrics)) {
            $script = 'arabic';
        }
        if ($script !== 'arabic') {
            return match ($script) {
                'latin' => 'latin', 'devanagari' => 'hi', 'japanese' => 'ja', 'hangul' => 'ko', default => null,
            };
        }

        $markers = $this->markers();
        $words = array_unique(preg_split('/[^\p{L}]+/u', str_replace('ہ', 'ه', $lyrics)));
        $persian = array_intersect($words, ['است', 'هست', 'هستم', 'نیست', 'را', 'از', 'برای', 'به', 'در', 'با', 'این', 'آن', 'می', 'من', 'تو', 'شود', 'بود', 'دارم', 'هستی', 'هستند']);
        $pashto = array_intersect($words, ['یم', 'راغلی', 'جوند', 'زما', 'ستا', 'زموږ', 'لپاره', 'سره', 'نن', 'پښتو']);
        $urdu = preg_match('/['.$markers['ur'].']/u', $lyrics);
        return match (true) {
            (bool) preg_match('/['.$markers['ps'].']|ئ(?!\p{L})/u', $lyrics) => 'ps',
            count($persian) >= 2 && ! $pashto && ! $urdu => in_array($selected, ['ps', 'fa_af'], true) ? 'fa_af' : 'fa',
            count($pashto) >= 2, $pashto && $selected === 'ps' => 'ps',
            $selected === 'ps' && ! preg_match('/[ٹڈڑں]|ہیں|ہے/u', $lyrics) => 'ps',
            $selected === 'fa_af' && ! $urdu => 'fa_af',
            (bool) $urdu => 'ur',
            (bool) preg_match('/['.$markers['fa'].']/u', $lyrics) => 'fa',
            (bool) preg_match('/['.$markers['ar'].']/u', $lyrics) => 'ar',
            default => null,
        };
    }

    public function route(string $selected, ?string $detected): string
    {
        if ($detected === 'ps' && in_array($selected, ['fa_af', 'fa', 'fa_ir', 'ur'], true)) {
            return 'ps';
        }

        return $selected === 'ps' && $detected === 'fa_af' ? 'fa_af' : $selected;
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
