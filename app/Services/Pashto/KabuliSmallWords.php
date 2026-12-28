<?php

namespace App\Services\Pashto;

/** Render only the singing copy. Source captions and word timing stay separate. */
final class KabuliSmallWords
{
    // Only join reviewed combinations. For example, ب + دل would become بدل.
    private const JOIN = ['خانه', 'پیش', 'کوه', 'محفل', 'جشن', 'ساحل', 'دیدار', 'شوق', 'زندگی'];

    private const PARTICLES = [
        'به'=>'بَ', 'که'=>'کی', 'چه'=>'چی', 'نه'=>'نَ',
        'اگرچه'=>'اَگَرچی', 'هرچه'=>'هَرچی', 'آنچه'=>'آنچی',
        'بلکه'=>'بَلکی', 'چنانکه'=>'چُنانکی',
    ];

    // Limit heh removal to known silent endings. Never infer it from ه alone.
    private const SILENT = ['خانه','گریه','همیشه','دیده','ستاره','کرده','مانده'];

    // The original imported readings carry the admin source too. Only change
    // their surface spelling while they still match the approved dictionary.
    private static function imported(string $key, array $entry): bool
    {
        if (!in_array($key, self::SILENT, true) && $key !== 'نه') return false;
        static $seeds;
        if ($seeds === null) {
            $seeds = [];
            foreach (file(database_path('data/kabuli-dari-approved.tsv'), FILE_IGNORE_NEW_LINES) as $row) {
                [$word, $marked, , , $hint] = explode("\t", $row);
                $seeds[$word] = [$marked, $hint];
            }
        }
        return isset($seeds[$key]) && $seeds[$key] === [$entry['marked'] ?? null, $entry['sing_as'] ?? null];
    }

    public static function render(string $text, array $entries, string $mode = 'plain'): string
    {
        preg_match_all(WordDictionary::WORD, $text, $matches, PREG_OFFSET_CAPTURE);
        $out = '';
        $offset = 0;
        $prefix = false;
        foreach ($matches[0] as [$word, $start]) {
            $gap = substr($text, $offset, $start - $offset);
            $offset = $start + strlen($word);
            $key = WordDictionary::key(strtr($word, ['ے'=>'ی', 'ې'=>'ی', 'ۆ'=>'و']), 'fa_af');
            $entry = $entries[$key] ?? [];
            $protected = ($entry['source'] ?? null) === 'admin'
                && !self::imported($key, $entry) && !in_array($key, ['به','که','چه'], true);
            $join = !$protected && $prefix && preg_match('/^\h+$/uD', $gap) && in_array($key, self::JOIN, true);
            $prefix = !$protected && $key === 'به';
            if (!$protected) {
                $ezafe = str_ends_with($word, 'ِ') ? 'ِ' : '';
                if (isset(self::PARTICLES[$key])) {
                    $word = self::PARTICLES[$key].$ezafe;
                } elseif ($join && $key === 'خانه') {
                    $word = 'خانه'.$ezafe;
                } elseif (in_array($key, self::SILENT, true)) {
                    $word = preg_replace('/[َُِْ]*ه\p{M}*$/u', 'َ'.$ezafe, $word);
                } elseif (str_contains($word, '‌') && str_starts_with($key, 'بی')) {
                    $word = preg_replace('/^ب\p{M}*ی\p{M}*‌/u', KabuliDari::spell('بې‌', $mode), $word);
                } elseif ($key === 'خانهای' && str_contains($word, "ه‌")) {
                    $word = preg_replace('/[َُِْ]*ه‌/u', 'َ‌', $word);
                }
            }
            $out .= ($join ? '' : $gap).$word;
        }

        return $out.substr($text, $offset);
    }
}
