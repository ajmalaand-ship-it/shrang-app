<?php

namespace App\Services\Pashto;

/** Final, local rendering for fa_af. Never feed this back into dictionary learning. */
final class DariSungSpelling
{
    private const EZAFE = "\u{0650}";
    private const TARGET = '/[حظضذثصطعق]/u';
    private const LETTERS = ['ض' => 'ز', 'ظ' => 'ز', 'ذ' => 'ز', 'ث' => 'س', 'ص' => 'س', 'ط' => 'ت'];
    private const READINGS = [
        'حضور' => 'هُزور', 'بغض' => 'بُغز', 'ظلم' => 'زُلم', 'صبر' => 'سَبر', 'طلوع' => 'تُلو',
    ];

    // Outside the Admin marking pipeline consult only the words needing a sound change.
    public static function local(string $text): string
    {
        if (preg_match(self::TARGET, $text)) {
            $dictionary = new WordDictionary('fa_af');
            $targets = array_filter(WordDictionary::words($text), static fn ($word) => preg_match(self::TARGET, $word));
            $entries = rescue(fn () => $dictionary->lookup(implode(' ', $targets)), [], false);
            $final = new FinalReadings();
            $text = $final->protect($text, $text, $dictionary, array_filter($entries, fn ($e) => $e['source'] !== WordDictionary::SUGGESTED));
            $text = preg_replace_callback(WordDictionary::WORD, static function ($match) use ($dictionary, $entries) {
                $word = $match[0];
                $entry = $entries[$dictionary->wordKey($word)] ?? null;
                if (! $entry) {
                    return $word;
                }

                $reading = $entry['sing_as'] ?? $entry['marked'];

                return str_ends_with($word, self::EZAFE) && ! str_ends_with($reading, self::EZAFE)
                    ? $reading.self::EZAFE : $reading;
            }, $text) ?? $text;
            return $final->restore(self::render($text));
        }

        return self::render($text);
    }

    public static function render(string $text): string
    {
        // Remove tanwin, dagger alif and Quranic annotations. Keep Dari vowels,
        // ezafe, tashdid, sukun and the hamza used in Persian spellings.
        $clean = preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{064D}\x{0670}\x{06D6}-\x{06DC}\x{06DF}-\x{06E4}\x{06E7}\x{06E8}\x{06EA}-\x{06ED}]/u', '', $text) ?? $text;
        $sung = preg_replace_callback(WordDictionary::WORD, static fn ($m) => self::word($m[0]), $clean) ?? $clean;

        return preg_replace_callback('/[^\r\n]+/u', static fn ($m) => self::phrases($m[0]), $sung) ?? $sung;
    }

    private static function word(string $word): string
    {
        if (! preg_match(self::TARGET, $word)) {
            return $word;
        }

        $plain = WordDictionary::key($word, 'fa_af');
        if (isset(self::READINGS[$plain])) {
            return self::READINGS[$plain].(str_ends_with($word, self::EZAFE) ? self::EZAFE : '');
        }

        // Final ه cues a vowel in Kabuli. Retain ح before a word boundary,
        // even if the last consonant carries marks or precedes a joiner.
        $word = preg_replace('/ح(?=\p{M}*\p{L})/u', 'ه', $word);
        $word = strtr($word, self::LETTERS);
        if (! str_contains($word, 'ع')) {
            return $word;
        }

        // Initial ayn carries a vowel. After a long vowel it can fall silent.
        // Elsewhere use a soft hiatus, retaining any following vowel marks.
        $word = preg_replace('/^ع/u', 'ا', $word);
        // Drop final ayn after a long vowel. Close consonant clusters with
        // a soft stop and sukun. Keep explicit ezafe intact.
        $word = preg_replace('/(?<=[اوی])\p{M}*ع[\x{064E}\x{064F}\x{0652}]*$/u', '', $word);
        $word = preg_replace('/ع[\x{064E}\x{064F}\x{0652}]*$/u', 'ءْ', $word);

        return str_replace('ع', 'ء', $word);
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
