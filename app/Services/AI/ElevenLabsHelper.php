<?php

namespace App\Services\AI;

use App\Services\Pashto\DariSungSpelling;
use App\Services\Pashto\WordDictionary;
use App\Services\PromptService;
use App\Services\SongVoices;
use InvalidArgumentException;

final class ElevenLabsHelper
{
    private const PACKS = [
        'ps' => ['Pashto language song from Afghanistan', 'Pashto folk pop', 'Afghan rubab', 'tabla', 'harmonium', 'Pashto', 90],
        'fa_af' => ['Kabuli Dari language song from Afghanistan', 'Afghan pop', 'Afghan rubab', 'tabla', 'harmonium', 'Dari', 88],
        'ur' => ['Urdu language song from Pakistan', 'Pakistani pop ghazal', 'harmonium', 'tabla', 'sitar', 'Urdu', 84],
        'ar' => ['Arabic language song from the Middle East', 'Arabic pop', 'oud', 'qanun', 'darbuka', 'Arabic', 96],
    ];

    private const AVOID = [
        'Quran recitation', 'religious chanting', 'nasheed', 'Arabic maqam recitation',
        'spoken word', 'rap', 'English accent', 'Western pop vocals',
    ];

    public function __construct(private PromptService $prompts) {}

    /** The short comparison has two vocal sections between instrumental bookends. */
    public function shortPlan(array $song): array
    {
        $language = $song['language'];
        [$region, $genre, $first, $second, $third, $singer, $tempo] = self::PACKS[$language]
            ?? throw new InvalidArgumentException('Unsupported song language.');
        $style = $song['style'] ?? '';
        $label = $this->prompts->getStylesForLanguage($language)[$style] ?? null;
        if ($label !== null) {
            $genre = match ($style) {
                'pop' => $language === 'ur' ? 'Pakistani pop' : 'Arabic pop',
                'ghazal' => 'Pakistani ghazal',
                'romantic', 'sad', 'patriotic', 'modern_emotional' => $label.' '.$genre,
                default => $label,
            };
            $tempo = match ($style) {
                'attan_wedding' => 120,
                'ghazal', 'slow_ghazal', 'dari_ghazal', 'sad', 'sad_migration' => 72,
                'romantic', 'classical', 'afghan_classical', 'arabic_classical' => 80,
                'khaleeji', 'qawwali', 'pop', 'modern_pop' => 104,
                default => $tempo,
            };
        }
        $voice = match (SongVoices::normalize($song['voice'] ?? null)) {
            'female' => "emotional female $singer singer",
            'duet' => "male and female $singer duet",
            'choir' => "$singer choir",
            default => "emotional male $singer singer",
        };
        $styles = [
            'positive_styles' => [$region, $genre, $first, $second, $third, $voice, 'sung melody with clear rhythm', "$tempo BPM"],
            'negative_styles' => $language === 'ar'
                ? array_values(array_diff(self::AVOID, ['Arabic maqam recitation', 'English accent']))
                : self::AVOID,
            'context_adherence' => 'high',
        ];

        $lyrics = $this->sungSpelling($language, $song['lyrics']);
        $lines = preg_split('/\R+/u', trim($lyrics), -1, PREG_SPLIT_NO_EMPTY);
        if (count($lines) < 2 || count($lines) > 58 || max(array_map('mb_strlen', $lines)) > 200) {
            throw new InvalidArgumentException('Invalid comparison lyrics.');
        }
        $split = intdiv(count($lines), 2);
        $verse = implode("\n", array_slice($lines, 0, $split));
        $chorus = implode("\n", array_slice($lines, $split));

        return ['chunks' => [
            ['text' => '[Intro] {short instrumental}', 'duration_ms' => 3000] + $styles,
            ['text' => "[Verse]\n$verse", 'duration_ms' => 12000] + $styles,
            ['text' => "[Chorus]\n$chorus", 'duration_ms' => 12000] + $styles,
            ['text' => '[Outro] {instrumental ending}', 'duration_ms' => 3000] + $styles,
        ]];
    }

    private function sungSpelling(string $language, string $lyrics): string
    {
        if (in_array($language, ['ps', 'fa_af'], true)) {
            $dictionary = new WordDictionary($language);
            $entries = $dictionary->lookup($lyrics);
            $lyrics = preg_replace_callback(WordDictionary::WORD, static function ($match) use ($dictionary, $entries) {
                $entry = $entries[$dictionary->wordKey($match[0])] ?? null;

                return $entry['sing_as'] ?? $match[0];
            }, $lyrics);
            if ($language === 'fa_af') {
                $lyrics = DariSungSpelling::render($lyrics);
            }
        }

        // Keep spelling letters including hamza. Remove vowels, tanwin, shadda and sukun.
        return preg_replace('/[\x{064B}-\x{0652}\x{0670}]/u', '', $lyrics);
    }
}
