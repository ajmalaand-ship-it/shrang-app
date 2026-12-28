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

    public static function rows(array $controls, string $language): array
    {
        if (isset($controls['sound_rows'])) {
            return $controls['sound_rows'];
        }
        $rows = [];
        $add = static function ($letter, $position, $action, $to = '', $after = '', $example = '', $except = '') use (&$rows) {
            $rows[] = compact('letter', 'position', 'action', 'after', 'example', 'except') + [
                'eastern' => $to, 'kandahari' => $to, 'enabled' => true, 'note' => null, 'order' => 10 * (count($rows) + 1),
            ];
        };
        if ($language === 'fa_af') {
            $add('ح', 'start', 'connected', 'ه');
            $add('ح', 'middle', 'connected', 'ه');
            foreach (DariSungSpelling::LETTERS as $letter => $to) {
                $add($letter, 'any', 'replace', $to);
            }
            $add('ع', 'start', 'replace', 'ا');
            $add('ع', 'end', 'long', '', 'اوی');
            $add('ع', 'end', 'stop', 'ءْ');
            $add('ع', 'middle', 'replace', 'ء');
            $add('ع', 'end', 'replace', 'ء', '', 'عِ → ءِ');

            return $rows;
        }
        $add('ع', 'start', 'initial', 'ا', '', 'عشق → اِشق');
        $add('ع', 'middle', 'replace', 'ء', '', 'شعر → شِءر');
        $add('ع', 'end', 'remove', '', 'اوی', 'وداع → ودا');
        $add('ع', 'end', 'zabar', '', '', 'شمع → شَمَ');
        $add('ه', 'end', 'silent', '', '', 'شاه → شا', 'قلعه');
        foreach ($controls['sounds'] ?? self::DEFAULTS as $row) {
            $add($row['letter'], 'any', 'preset', $row['eastern'] ?? '');
            $i = array_key_last($rows);
            $rows[$i] = $row + $rows[$i];
        }

        return $rows;
    }

    public static function spoken(string $text, array $dictionary, array $exceptions, array $controls = [], ?PronunciationTrace $trace = null, ?int &$count = null, bool $spoken = true): string
    {
        $keep = array_fill_keys(array_map(WordDictionary::key(...), $exceptions), true);
        $safety = $controls['safety'] ?? [];
        $rows = self::rows($controls + ['sounds' => []], 'ps');
        $preset = $controls['letters'] ?? 'off';
        $count = 0;

        return preg_replace_callback(WordDictionary::WORD, static function ($match) use ($dictionary, $keep, $safety, $rows, $preset, $trace, &$count, $spoken): string {
            $word = $match[0];
            $key = WordDictionary::key($word);
            if ($spoken) {
                $before = $word;
                if (($safety['clusters'] ?? true) && ($dictionary[$key]['source'] ?? null) !== 'admin') {
                    $word = self::cluster($word);
                    $trace?->record('clusters', $before, $word);
                }
                if ($safety['onset'] ?? true) {
                    $before = $word;
                    $word = preg_replace('/^(\p{L})ْ([ېیيهوا]\p{M}*)$/u', '$1$2', $word);
                    $trace?->record('onset', $before, $word);
                }
                if ($safety['alif'] ?? true) {
                    $before = $word;
                    $word = preg_replace('/(?<=َا)َ+/u', '', $word);
                    $trace?->record('alif', $before, $word);
                }
                if (($safety['deep'] ?? true) && $key === 'ژور') {
                    $before = $word;
                    $word = $word === 'ژور' ? 'ژَوَر' : preg_replace('/^ژُو/u', 'ژَو', $word);
                    $trace?->record('deep', $before, $word);
                }
            }

            $before = $word;
            $word = self::transform($word, $key, $rows, $trace, $count, $preset, $keep, $spoken, $safety);
            // Collapse the doubled onset only after the other letter rules have
            // seen their original neighbours. Explicit sing-as tokens are protected.
            if (preg_match('/^ع\p{M}*[اآ]/u', $before)
                || (($dictionary[$key]['source'] ?? null) !== 'admin' && str_starts_with($before, 'اا'))) {
                $single = preg_replace('/^ا\p{M}*[اآ]+/u', 'آ', $word);
                $trace?->record('alif', $word, $single);
                $word = $single;
            }
            if (($dictionary[$key]['source'] ?? null) === 'admin') {
                return $word;
            }
            $dropped = preg_match('/ه\p{M}*$/u', $before) && !preg_match('/ه\p{M}*$/u', $word);

            return preg_replace_callback('/\p{M}+$/u', static function ($match) use ($dropped) {
                return $dropped || str_contains($match[0], 'ْ') ? str_replace('ّ', '', $match[0]) : $match[0];
            }, $word);
        }, ($safety['zwarakai-form'] ?? true) ? Marks::normaliseZwarakai($text) : $text);
    }

    public static function transform(string $word, string $key, array $rows, ?PronunciationTrace $trace, int &$count, string $preset = 'dari', array $keep = [], bool $spoken = true, array $safety = []): string
    {
        // Preset swaps are simultaneous. Never feed one dialect replacement into another.
        $swaps = [];
        foreach ($rows as $row) {
            $letter = $row['letter'];
            $action = $row['action'];
            if ((!$row['enabled'] && empty($row['keep_heh'])) || !str_contains($word, $letter)) {
                continue;
            }
            if ($row['except']) {
                // Keep the entered spelling in Admin. Compare the same keys as before.
                $language = $preset === 'dari' ? 'fa_af' : 'ps';
                $exceptions = array_map(static fn ($value) => WordDictionary::key($value, $language), explode(' ', $row['except']));
                if (in_array($key, $exceptions, true)) {
                    continue;
                }
            }
            if ($action === 'preset') {
                if ($letter !== 'ۀ' && ! empty($row[$preset]) && $row[$preset] !== $letter) {
                    $swaps[] = $row;
                }

                continue;
            }
            if (! $spoken || ($action === 'silent' && isset($keep[$key]))) {
                continue;
            }
            $before = $word;
            $to = $row['eastern'] ?? '';
            $pos = $row['position'];
            $l = preg_quote($letter, '/');
            $after = $row['after'];
            $prefix = $after ? '(?<=['.preg_quote($after, '/').'])' : '';
            $marks = '\p{M}*';
            $join = '[\x{200C}\x{200D}]*';
            $prev = $after ? '['.preg_quote($after, '/').']' : '\p{L}';
            $left = $pos === 'start' ? '^' : (($after || $pos === 'middle') ? '('.$prev.$marks.$join.')' : '');
            $right = match ($pos) {
                'middle' => '(?='.$marks.$join.'\p{L})',
                'end' => '(?='.$marks.'$)',
                default => '',
            };
            if ($preset !== 'dari') {
                if ($letter === 'ع' && ($safety['aynMarks'] ?? true) && preg_match('/'.$left.$l.$right.'/u', $word)) {
                    $word = match ($word) {
                        'شعر' => 'شِعر','شمع' => 'شَمع','قلعه' => 'قَلْعَه',default => $word,
                    };
                    $trace?->record('aynMarks', $before, $word);
                    $before = $word;
                }
            }
            if ($action === 'initial_o') {
                $word = preg_replace('/^اُوْس$/u', 'اوسْ', $word);
                $word = preg_replace('/^اُوْ?/u', 'او', $word);
            } elseif (!empty($row['keep_heh'])) {
                // Place the final vowel on the preceding consonant, retaining the ه.
                $word = preg_replace('/(?<=\p{L})هَ$/u', 'َه', $word);
            } elseif ($action === 'silent') {
                if (preg_match('/'.$left.$l.$right.'/u', $word)) {
                    if ($key === 'الله') {
                        $word = 'اللا';
                    } elseif (preg_match('/(?:[اآ]\p{M}*|َ\p{M}*)'.$l.'\p{M}*$/u', $word)) {
                        $word = preg_replace('/'.$l.'\p{M}*$/u', '', $word);
                    } else {
                        $word = preg_replace('/(?<=\p{L})'.$l.'َ$/u', 'َ', $word);
                    }
                }
            } elseif ($action === 'initial') {
                $vowel = match ($key) {
                    'عشق' => 'ِ','عمر' => 'ُ',default => ''
                };
                $word = preg_replace('/^'.$l.'(?!\p{M})/u', $to.$vowel, $word);
                $word = preg_replace('/^'.$l.'/u', $to, $word);
            } elseif ($action === 'long') {
                $word = preg_replace('/'.$prefix.'\p{M}*'.$l.'[َُْ]*$/u', '', $word);
            } elseif ($action === 'stop') {
                $word = preg_replace('/'.$left.$l.'[َُْ]*$/u', '$1'.$to, $word);
            } elseif ($action === 'zabar' || ($action === 'remove' && $pos === 'end' && $after)) {
                $word = preg_replace_callback('/('.$prev.')(\p{M}*)'.$join.$l.'\p{M}*$/u', static fn ($m) => $m[1].($action === 'zabar' ? preg_replace('/[ًٌٍَُِْ]/u', '', $m[2]).'َ' : $m[2]), $word);
            } else {
                // Match the preceding letter without consuming it. Adjacent
                // occurrences must both see their original neighbours.
                $base = preg_replace('/[^\p{L}]/u', '', $word);
                $index = -1;
                $last = mb_strlen($base) - 1;
                $joiners = [];
                if ($action === 'connected') {
                    preg_match_all('/\p{L}\p{M}*[\x{200C}\x{200D}]*/u', $word, $tokens);
                    foreach ($tokens[0] as $i => $token) {
                        if (preg_match('/[\x{200C}\x{200D}]/u', $token)) {
                            $joiners[$i] = true;
                        }
                    }
                }
                $word = preg_replace_callback('/\p{L}\p{M}*/u', static function ($match) use (&$index, $last, $joiners, $base, $after, $letter, $pos, $action, $to) {
                    $index++;
                    if (! str_starts_with($match[0], $letter)
                        || ($pos === 'start' && $index !== 0)
                        || ($pos === 'middle' && (! $index || $index === $last))
                        || ($pos === 'end' && $index !== $last)
                        || ($after && (! $index || ! str_contains($after, mb_substr($base, $index - 1, 1))))) {
                        return $match[0];
                    }
                    if ($action === 'connected' && ($index === $last || isset($joiners[$index]))) {
                        return $match[0];
                    }

                    return $action === 'remove' ? '' : $to.mb_substr($match[0], mb_strlen($letter));
                }, $word);
            }
            $trace?->record($row['order'].' · '.$letter, $before, $word);
        }
        if (! $swaps) {
            return $word;
        }
        $base = preg_replace('/[^\p{L}]/u', '', $word);
        $index = -1;

        return preg_replace_callback('/\p{L}\p{M}*/u', static function ($m) use ($swaps, $preset, $base, &$index, &$count, $trace, $word) {
            $index++;
            foreach ($swaps as $row) {
                if (!str_starts_with($m[0], $row['letter']) || ($row['after'] && (! $index || ! str_contains($row['after'],mb_substr($base,$index - 1,1))))) {
                    continue;
                }
                $last = mb_strlen($base) - 1;
                if (match ($row['position']) {
                    'start' => $index === 0,'end' => $index === $last,'middle' => $index > 0 && $index < $last,default => true
                }) {
                    $count++;
                    $trace?->record($row['order'].' · '.$word,$row['letter'],$row[$preset]);

                    return $row[$preset].mb_substr($m[0], mb_strlen($row['letter']));
                }
            }

            return $m[0];
        }, $word);
    }
}
