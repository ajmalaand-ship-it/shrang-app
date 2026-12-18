<?php

namespace App\Services\Pashto;

final class SingingLetters
{
    public const PRESETS = ['eastern' => 'Eastern', 'kandahari' => 'Kandahari', 'off' => 'Off'];

    public const DEFAULTS = [
        ['letter' => 'ږ', 'note' => "Eastern: like g in 'go'. Kandahari: like s in 'measure'.", 'eastern' => 'ګ', 'kandahari' => 'ژ', 'enabled' => true],
        ['letter' => 'ښ', 'note' => 'Eastern: like kh. Kandahari: like sh.', 'eastern' => 'خ', 'kandahari' => 'ش', 'enabled' => true],
        ['letter' => 'ځ', 'note' => 'Like z (or dz).', 'eastern' => 'ز', 'kandahari' => 'ز', 'enabled' => true],
        ['letter' => 'څ', 'note' => 'Like s (or ts).', 'eastern' => 'س', 'kandahari' => 'س', 'enabled' => true],
    ];

    // Two written consonants alone do not prove a cluster. Correct known readings
    // even on a learned or fallback take. Leave other readings to the marker.
    private const CLUSTER_READINGS = [
        'زمکه' => 'زْمَکَه', 'ځمکه' => 'ځْمَکَه', 'خیال' => 'خْیَال',
        'خیالونه' => 'خْیَالُونَه', 'خیالات' => 'خْیَالَات',
        'ستونه' => 'سْتُونَه', 'سترګې' => 'سْتَرْګې', 'سترګو' => 'سْتَرْګو',
        'سپین' => 'سْپِین', 'سپینه' => 'سْپِینَه', 'سپینې' => 'سْپِینې',
        'زړه' => 'زْړۀ', 'دروند' => 'دْرُوند', 'سپوږمۍ' => 'سْپَوږمۍ',
    ];

    public static function apply(string $text, string $preset = 'eastern', array $rows = self::DEFAULTS, ?int &$count = null): string
    {
        $text = Marks::normaliseZwarakai($text);
        $count = 0;
        $map = [];
        foreach ($rows as $row) {
            $replacement = $row[$preset] ?? null;
            if ($row['enabled'] && $row['letter'] !== 'ۀ' && $replacement && $replacement !== $row['letter']) {
                $map[$row['letter']] = $replacement;
            }
        }

        if ($map === []) {
            return $text;
        }

        return preg_replace_callback('/\p{L}/u', function (array $match) use ($map, &$count): string {
            $letter = $match[0];
            if (isset($map[$letter])) {
                $count++;
            }

            return $map[$letter] ?? $letter;
        }, $text);
    }

    private static function cluster(string $word): string
    {
        $key = str_replace('ي', 'ی', WordDictionary::key($word));
        if (isset(self::CLUSTER_READINGS[$key])) {
            $marked = self::CLUSTER_READINGS[$key];
            if (str_contains($word, 'ي')) {
                $marked = str_replace('ی', 'ي', $marked);
            }

            return str_ends_with($word, 'ۀ') ? preg_replace('/َ?ه$/u', 'ۀ', $marked) : $marked;
        }

        // Repair reversed marks only on established stems, never on a lookalike
        // such as زمانه. Preserve suffixes and any marks beyond the onset.
        $vowel = match (true) {
            preg_match('/^(ستا|سترګ|ستړ|سپوږ|زما$|پلار|ګران|ښکلا|ښکار|خپل|ځوان|ژوند)/u', $key) === 1 => 'َ',
            str_starts_with($key, 'خیال') => 'َ',
            preg_match('/^(سپین|زړګ)/u', $key) === 1 => 'ِ',
            preg_match('/^(زړون|زمونږ|زموږ|دروند|ستونز|ستوری|ستوري|ورور|ښکل)/u', $key) === 1 => 'ُ',
            default => null,
        };

        if ($vowel !== null) {
            return preg_replace('/^(\p{L})[َُِْ]*(\p{L})[َُِْ]*/u', '$1ْ$2'.$vowel, $word);
        }

        // An ambiguous vowel letter is not evidence for a new cluster.
        // Known onsets above (including consonantal waw) are intentional.
        if (preg_match('/^(?:[ېیيهوا]|.[ېیيهوا])/u', $key)) {
            return $word;
        }

        // For other AI-identified clusters keep jazm alone on the first
        // consonant and move any misplaced short vowel onto the second.
        return preg_replace('/^(\p{L})(?:ْ([َُِ])|([َُِ])ْ)(\p{L})(?![َُِْ])/u', '$1ْ$4$2$3', $word);
    }

    public static function spoken(string $text, array $dictionary, array $exceptions): string
    {
        $keep = array_fill_keys(array_map(WordDictionary::key(...), $exceptions), true);

        return preg_replace_callback(WordDictionary::WORD, static function ($match) use ($dictionary, $keep): string {
            $word = $match[0];
            $key = WordDictionary::key($word);
            $entry = $dictionary[$key] ?? [];
            if (($entry['source'] ?? null) !== 'admin') {
                $word = self::cluster($word);
            }
            // A two-letter vowel ending is not a pair of onset consonants.
            $word = preg_replace('/^(\p{L})ْ([ېیيهوا]\p{M}*)$/u', '$1$2', $word);
            // Long alif already follows zabar. Do not remove a vowel on
            // initial alif or on alif without that preceding short vowel.
            $word = preg_replace('/(?<=َا)َ+/u', '', $word);
            if ($key === 'ژور') {
                $word = match ($word) {
                    'ژور' => 'ژَوَر',
                    default => preg_replace('/^ژُو/u', 'ژَو', $word),
                };
            }
            if (str_starts_with($word, 'ع')) {
                $word = preg_replace('/^ع(?!\p{M})/u', match ($key) {
                    'عشق' => 'اِ', 'عمر' => 'اُ', default => 'ا',
                }, $word);
                $word = preg_replace('/^ع/u', 'ا', $word);
            }
            // FinalReadings has already shielded explicit Admin readings.
            if (str_contains($word, 'ع')) {
                $word = match ($word) {
                    'شعر' => 'شِعر',
                    'شمع' => 'شَمع',
                    'قلعه' => 'قَلْعَه',
                    default => $word,
                };
                $word = preg_replace('/ع(?=[\p{M}\x{200C}\x{200D}]*\p{L})/u', 'ء', $word);
                $word = preg_replace_callback('/(\p{L})(\p{M}*)[\x{200C}\x{200D}]*ع\p{M}*$/u', static function ($m) {
                    if (in_array($m[1], ['ا', 'و', 'ی'], true)) {
                        return $m[1].$m[2];
                    }

                    return $m[1].preg_replace('/[ًٌٍَُِْ]/u', '', $m[2]).'َ';
                }, $word);
                // Preserve the owner's explicit ending before silent-heh processing.
                if ($key === 'قلعه') {
                    return $word;
                }
            }
            if (isset($keep[$key]) || ! preg_match('/ه\p{M}*$/u', $word)) {
                return $word;
            }
            if ($key === 'الله') {
                return 'اللا';
            }
            if (preg_match('/(?:[اآ]\p{M}*|َ\p{M}*)ه\p{M}*$/u', $word)) {
                return preg_replace('/ه\p{M}*$/u', '', $word);
            }

            return preg_replace('/(?<=\p{L})هَ$/u', 'َ', $word);
        }, Marks::normaliseZwarakai($text));
    }
}
