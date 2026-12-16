<?php

namespace App\Services\AI;

use App\Services\Pashto\DariSungSpelling;
use App\Services\Pashto\WordDictionary;
use App\Services\PromptService;
use App\Services\SongVoices;
use InvalidArgumentException;

final class ElevenLabsHelper
{
    public const LAB_LANGUAGES = ['ps' => 'Pashto', 'pt' => 'Portuguese', 'es' => 'Spanish'];

    public const DURATIONS = [30, 60, 300, 360];

    public const POP_OPTIONS = ['modern_pop', 'sections', 'adherence'];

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

    private const PLAIN = ['style', 'negative', 'dictionary', 'sections', 'adherence'];

    public const OPTIONS = [...self::PLAIN, 'harakat'];

    public function shortPlan(array $song): array
    {
        return $this->plan($song, 30, self::PLAIN);
    }

    public function plan(array $song, int $seconds, array $options, ?string $marked = null): array
    {
        $language = $song['language'];
        if (in_array($language, ['pt', 'es'], true)) {
            $name = self::LAB_LANGUAGES[$language];
            $styles = ['positive_styles' => ["$name vocals"], 'context_adherence' => 'high'];
            if (in_array('modern_pop', $options, true)) {
                $styles['positive_styles'][] = "Modern $name pop arrangement";
            }
            $lyrics = $song['lyrics'];
        } else {
            $styles = $this->traditionalStyles($song, $options);
            $lyrics = $marked ?? $this->sungSpelling($language, $song['lyrics'], in_array('dictionary', $options, true));
        }
        if (!in_array('adherence', $options, true)) {
            $styles['context_adherence'] = 'low';
        }
        $lines = preg_split('/\R+/u', trim($lyrics), -1, PREG_SPLIT_NO_EMPTY);
        $sections = in_array('sections', $options, true);
        $count = max($seconds >= 300 ? 4 : 2, (int) ceil(count($lines) / 29));
        if (!in_array($seconds, self::DURATIONS, true) || count($lines) < $count || count($lines) > 116
            || max(array_map('mb_strlen', $lines)) > 200) {
            throw new InvalidArgumentException('Invalid lab lyrics or duration.');
        }

        $bookend = $sections ? match ($seconds) {
            30 => 3000, 60 => 5000, 300, 360 => 10000,
        } : 0;
        // A labelled song already has its own structure. Never lay synthetic
        // verse/chorus boundaries over it, even with optional helpers off.
        $groups = [];
        foreach ($lines as $line) {
            if (!$groups || preg_match('/^\s*\[[^\]\r\n]+\]/u', $line)) {
                $groups[] = [];
            }
            $groups[count($groups) - 1][] = $line;
        }
        if (count($groups) > 1 || preg_match('/^\s*\[[^\]]+\]/u', $lines[0])) {
            return $this->labelledPlan($groups, $styles, $seconds, $bookend);
        }

        $chunks = [];
        if ($sections) {
            $chunks[] = ['text' => '[Intro] {short instrumental}', 'duration_ms' => $bookend] + $styles;
        }
        $vocal = $seconds * 1000 - 2 * $bookend;
        $labels = match ($count) {
            2 => ['Verse', 'Chorus'],
            3 => ['Verse 1', 'Verse 2', 'Chorus'],
            4 => ['Verse 1', 'Chorus', 'Verse 2', 'Final Chorus'],
        };
        foreach ($labels as $i => $label) {
            $start = intdiv(count($lines) * $i, $count);
            $end = intdiv(count($lines) * ($i + 1), $count);
            $text = implode("\n", array_slice($lines, $start, $end - $start));
            $chunks[] = [
                'text' => $sections ? "[$label]\n$text" : $text,
                'duration_ms' => intdiv($vocal * ($i + 1), $count) - intdiv($vocal * $i, $count),
            ] + $styles;
        }
        if ($sections) {
            $chunks[] = ['text' => '[Outro] {instrumental ending}', 'duration_ms' => $bookend] + $styles;
        }

        return ['chunks' => $chunks];
    }

    private function labelledPlan(array $groups, array $styles, int $seconds, int $bookend): array
    {
        $intro = preg_match('/^\s*\[intro/iu', $groups[0][0]) ? 0 : $bookend;
        $outro = preg_match('/^\s*\[(outro|final|coda|encerramento|salida)\b/iu', $groups[array_key_last($groups)][0]) ? 0 : $bookend;
        $count = count($groups);
        $vocal = $seconds * 1000 - $intro - $outro;
        if ($count + (int) ($intro > 0) + (int) ($outro > 0) > 30
            || $vocal < 3000 * $count || $vocal > 120000 * $count) {
            throw new \LengthException('Section durations cannot fit this length.');
        }

        $chunks = [];
        if ($intro) {
            $chunks[] = ['text' => '[Intro] {short instrumental}', 'duration_ms' => $intro] + $styles;
        }
        foreach ($groups as $i => $group) {
            $chunks[] = [
                'text' => implode("\n", $group),
                'duration_ms' => intdiv($vocal * ($i + 1), $count) - intdiv($vocal * $i, $count),
            ] + $styles;
        }
        if ($outro) {
            $chunks[] = ['text' => '[Outro] {instrumental ending}', 'duration_ms' => $outro] + $styles;
        }

        return ['chunks' => $chunks];
    }

    private function traditionalStyles(array $song, array $options): array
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

        if (!in_array('style', $options, true)) {
            $styles['positive_styles'] = [$region];
        }
        if (!in_array('negative', $options, true)) {
            unset($styles['negative_styles']);
        }

        return $styles;
    }

    private function sungSpelling(string $language, string $lyrics, bool $dictionaryEnabled): string
    {
        if ($dictionaryEnabled && in_array($language, ['ps', 'fa_af'], true)) {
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
