<?php

namespace App\Services\Pashto;

use App\Services\AdminSettingsService;

/** Final, local rendering for fa_af. Never feed this back into dictionary learning. */
final class DariSungSpelling
{
    private const EZAFE = "\u{0650}";

    public const LETTERS = ['ض' => 'ز', 'ظ' => 'ز', 'ذ' => 'ز', 'ث' => 'س', 'ص' => 'س', 'ط' => 'ت'];

    private const READINGS = [
        'حضور' => 'هُزور', 'بغض' => 'بُغز', 'ظلم' => 'زُلم', 'صبر' => 'سَبر', 'طلوع' => 'تُلو',
    ];

    // The rollback path has no remote marking pass. Use the same dictionary and final renderer.
    public static function local(string $text, ?PronunciationTrace $trace = null, bool $four = false, bool $ownerTrial = false): string
    {
        $controls = SingerRules::controls(app(AdminSettingsService::class)->pashtoControls('fa_af'), 'fa_af', $four);
        $dictionary = new WordDictionary('fa_af');
        $entries = rescue(fn () => $dictionary->lookup($text), [], false);
        $final = new FinalReadings;
        $protected = $final->protect($dictionary->apply($text, $entries), $text, $dictionary, $entries, trace: $trace);

        return KabuliDari::finish($final->restore(self::render($protected, $controls, $trace)), $controls, $entries, $ownerTrial);
    }

    public static function render(string $text, array $controls = [], ?PronunciationTrace $trace = null, int &$swaps = 0): string
    {
        // Remove tanwin, dagger alif and Quranic annotations. Keep Dari vowels,
        // ezafe, tashdid, sukun and the hamza used in Persian spellings.
        $safety = $controls['safety'] ?? [];
        $rows = SingingLetters::rows($controls, 'fa_af');
        if ($safety['prefix'] ?? true) {
            $text = KabuliDari::verbPrefixes($text);
        }
        $text = KabuliDari::consistent($text, $controls);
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
