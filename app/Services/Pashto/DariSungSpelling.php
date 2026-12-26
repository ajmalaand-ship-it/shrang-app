<?php

namespace App\Services\Pashto;

use App\Services\AdminSettingsService;

/** Final, local rendering for fa_af. Never feed this back into dictionary learning. */
final class DariSungSpelling
{
    private const EZAFE = "\u{0650}";

    private const TARGET = '/[حظضذثصطعق]/u';

    public const LETTERS = ['ض' => 'ز', 'ظ' => 'ز', 'ذ' => 'ز', 'ث' => 'س', 'ص' => 'س', 'ط' => 'ت'];

    private const READINGS = [
        'حضور' => 'هُزور', 'بغض' => 'بُغز', 'ظلم' => 'زُلم', 'صبر' => 'سَبر', 'طلوع' => 'تُلو',
    ];

    // Outside the Admin marking pipeline consult only the words needing a sound change.
    public static function local(string $text, ?PronunciationTrace $trace = null, bool $four = false): string
    {
        $controls = SingerRules::controls(app(AdminSettingsService::class)->pashtoControls('fa_af'), 'fa_af', $four);
        $targets = self::TARGET;
        if (! empty($controls['sound_rows'])) {
            $targets = '/[حظضذثصطعق'.preg_quote(implode('', array_column(array_filter($controls['sound_rows'], fn ($row) => $row['enabled']), 'letter')), '/').']/u';
        }
        if (preg_match($targets, $text)) {
            $dictionary = new WordDictionary('fa_af');
            $targets = array_filter(WordDictionary::words($text), static fn ($word) => preg_match($targets, $word));
            $entries = rescue(fn () => $dictionary->lookup(implode(' ', $targets)), [], false);
            $final = new FinalReadings;
            $text = $final->protect($text, $text, $dictionary, array_filter($entries, fn ($e) => $e['source'] !== WordDictionary::SUGGESTED), trace: $trace);
            $text = preg_replace_callback(WordDictionary::WORD, static function ($match) use ($dictionary, $entries, $trace) {
                $word = $match[0];
                $entry = $entries[$dictionary->wordKey($word)] ?? null;
                if (! $entry) {
                    return $word;
                }

                $reading = $entry['sing_as'] ?? $entry['marked'];

                $trace?->record('Dictionary', $word, $reading);

                return str_ends_with($word, self::EZAFE) && ! str_ends_with($reading, self::EZAFE)
                    ? $reading.self::EZAFE : $reading;
            }, $text) ?? $text;

            return $final->restore(self::render($text, $controls, $trace));
        }

        return self::render($text, $controls, $trace);
    }

    public static function render(string $text, array $controls = [], ?PronunciationTrace $trace = null, int &$swaps = 0): string
    {
        // Remove tanwin, dagger alif and Quranic annotations. Keep Dari vowels,
        // ezafe, tashdid, sukun and the hamza used in Persian spellings.
        $safety = $controls['safety'] ?? [];
        $rows = SingingLetters::rows($controls, 'fa_af');
        $clean = ! ($safety['annotations'] ?? true) ? $text : preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{064D}\x{0670}\x{06D6}-\x{06DC}\x{06DF}-\x{06E4}\x{06E7}\x{06E8}\x{06EA}-\x{06ED}]/u', '', $text) ?? $text;
        $trace?->record('annotations', $text, $clean);
        $sung = preg_replace_callback(WordDictionary::WORD, static function ($m) use ($rows, $safety, $trace, &$swaps) {
            $word = self::word($m[0], $rows, $safety, $trace);
            if (WordDictionary::key($word, 'fa_af') !== WordDictionary::key($m[0], 'fa_af')) {
                $swaps++;
            }

            return $word;
        }, $clean) ?? $clean;
        if (! ($safety['phrases'] ?? true)) {
            return $sung;
        }

        return preg_replace_callback('/[^\r\n]+/u', static fn ($m) => self::phrases($m[0]), $sung) ?? $sung;
    }

    private static function word(string $word, array $rows, array $safety, ?PronunciationTrace $trace): string
    {
        $plain = WordDictionary::key($word, 'fa_af');
        if (($safety['readings'] ?? true) && isset(self::READINGS[$plain])) {
            $out = self::READINGS[$plain].(str_ends_with($word, self::EZAFE) ? self::EZAFE : '');
            $trace?->record('readings', $word, $out);

            return $out;
        }
        $count = 0;

        return SingingLetters::transform($word, $plain, $rows, $trace, $count);
    }

    private static function phrases(string $line): string
    {
        if (str_contains($line, '[') || ! preg_match('/\p{Arabic}/u', $line)) {
            return $line;
        }

        preg_match_all('/\H+/u', $line, $matches, PREG_OFFSET_CAPTURE);
        $words = $matches[0];
        $count = count($words);
        $start = 0;
        $offset = 0;
        $phrases = '';
        // Only wrap dense prose. Prefer a natural pause between words 4–10.
        while ($count - $start > 12) {
            $next = $start + 8;
            for ($i = $start + 9; $i >= $start + 3; $i--) {
                if (preg_match('/[،,؛;.!؟?…]$/u', $words[$i][0])) {
                    $next = $i + 1;
                    break;
                }
            }
            $end = $words[$next - 1][1] + strlen($words[$next - 1][0]);
            $phrases .= substr($line, $offset, $end - $offset)."\n";
            $offset = $words[$next][1];
            $start = $next;
        }

        return $phrases.substr($line, $offset);
    }
}
