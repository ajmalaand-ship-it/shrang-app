<?php

namespace App\Services\Pashto;

final class KabuliDari
{
    public const SINGER = 'Afghan Dari, as sung in Kabul. Keep ē and ō long and open.';

    public const RULES = "Use natural Afghan Kabuli Dari, NOT Iranian Persian or a Tehran accent. Fatha (zabar) before final silent ه = 'a' (خندَه khanda, خانَه khāna, بچَه bacha). Kasra (zer) = 'i' and damma (pesh) = 'u' (دِل dil, گُل gul, کِتاب kitāb). Ezafe = '-i' (دلِ من dil-i man). Keep the majhul long vowels ē and ō (شیر shēr, روز rōz, کوه kōh, دیر dēr, پیش pēsh, گوش gōsh). Use the diphthongs 'aw', not 'ow', and 'ay' (نو naw, روشن rawshan). Pronounce the verb prefix می as mē (میروم mēravam). Keep ق and غ distinct. Use Kabuli accent and rhythm.";

    // Consonantal h after alif is visible in the spelling. These common
    // spellings also retain h, or use a different short vowel, in Kabuli.
    private const NON_A_ENDINGS = ['آه', 'الله', 'تنبیه', 'توجیه', 'تشبیه', 'چه', 'که', 'ده', 'ره',
        'شبه', 'شکوه', 'انبوه', 'گروه', 'کوه', 'وجه', 'منزه', 'فقیه', 'سفیه', 'شبیه'];

    // An older retry can contain the previous instructions. Never edit the lyric body.
    public static function singerPrompt(string $prompt): string
    {
        [$header, $body] = array_pad(explode("Lyrics:\n", $prompt, 2), 2, null);
        $lines = [];
        foreach (explode("\n", $header) as $line) {
            if ($line === 'Natural Kabuli Dari as sung in Kabul, not Iranian. Keep ē and ō long and open.') {
                $line = self::SINGER;
            }
            if (str_starts_with($line, 'Language: Dari Persian as spoken in Afghanistan,')
                || str_starts_with($line, 'Language: Natural Kabuli Dari as sung in Kabul,')) {
                $line = 'Language: '.self::SINGER;
            }
            if (str_starts_with($line, self::RULES)
                || str_starts_with($line, 'Use the distinct Afghan Kabuli q sound for ق')
                || str_starts_with($line, 'At word endings, pronounce ح as a clear h')) {
                continue;
            }
            $lines[] = $line;
        }
        if (!in_array(self::SINGER, $lines, true) && !in_array('Language: '.self::SINGER, $lines, true)) {
            array_unshift($lines, self::SINGER);
        }

        return implode("\n", $lines).($body === null ? '' : "Lyrics:\n".$body);
    }

    public static function missingWords(string $text): array
    {
        return array_values(array_unique(array_filter(WordDictionary::words($text), static fn ($word) =>
            preg_match('/\p{Arabic}/u', $word) && ! preg_match(Marks::MARKS, $word)
            && ! in_array($word, ['را', 'با', 'ما', 'تا', 'این', 'آن', 'او', 'از'], true)
        )));
    }

    public static function verbPrefixes(string $text): string
    {
        // A separated می may instead mean wine. Require an attested verb stem,
        // not merely a common nominal ending such as م or ی.
        return preg_replace_callback(
            '/(?<![\p{L}\p{M}])(?<negative>ن\p{M}*)?م\p{M}*[یيېے]\p{M}*(?<gap>[\x{200C}\x{200D}]+|\h*)(?<stem>(?=\p{Arabic})\p{L}[\p{L}\p{M}]*)/u',
            static function (array $match): string {
                $stem = WordDictionary::key($match['stem'], 'fa_af');
                $past = 'رفت|آمد|کرد|شد|گفت|داشت|داد|دید|خورد|خواست|گرفت|خواند|نوشت|نشست|ماند|رسید|آورد|برد|زد|ساخت|دانست|توانست|خندید|گریست|خوابید|شنید|بارید|پرسید|کشید|گذشت|دوید|افتاد|فهمید|سوخت|بود|نواخت|گشت|جست|گشود|بست|چید|رقصید|خرید|فروخت|ریخت|شکست|آموخت|فرستاد|کشاند|نشاند|رساند|گرداند|گذراند|خنداند|سوزاند|رقصاند|ایستاد|سپرد|گذاشت|پوشید|طلبید';
                $present = 'رو|آی|کن|شو|گو|دار|ده|بین|خور|خواه|گیر|خوان|نویس|نشین|مان|رس|آور|بر|زن|ساز|دان|توان|خند|گری|خواب|شنو|بار|پرس|کش|گذر|دو|افت|فهم|سوز|باش|نواز|گرد|جو|گشا|بند|چین|رقص|خر|فروش|ریز|شکن|آموز|فرست|کشان|نشان|رسان|گردان|گذران|خندان|سوزان|رقصان|ایست|سپار|گذار|پوش|طلب|پسند|ترس|بوس|تاب|لرز|نال|چرخ|درخش|پر|رنج|میر|زی|شناس|رود|نوش';
                if (!preg_match('/^(?:(?:'.$past.')(?:م|ی|یم|ید|ند)?|(?:'.$present.')(?:م|ی|د|یم|ید|ند)|روم|گویم|گویی|گوید|آیم|آیی|آید|رود|روی|رویم|روید|روند)$/uD', $stem)) {
                    return $match[0];
                }

                return ($match['negative'] !== '' ? 'نَ' : '').'مې'.$match['gap'].$match['stem'];
            }, $text
        ) ?? $text;
    }

    // Internal open vowels remain distinct until the last rendering step.
    private const OPEN = [
        'پیش'=>'پېش', 'دیر'=>'دېر', 'هیچ'=>'هېچ', 'بی'=>'بې', 'سیر'=>'سېر',
        'روز'=>'رۆز', 'امروز'=>'اِمرۆز', 'کوه'=>'کۆه', 'گوش'=>'گۆش',
        'دوست'=>'دۆست', 'روی'=>'رۆی', 'موی'=>'مۆی', 'بوی'=>'بۆی', 'زور'=>'زۆر',
    ];

    public static function spell(string $text, string $mode): string
    {
        $text = preg_replace('/[ُِ]+(?=[ېےۆ])/u', '', $text) ?? $text;

        return strtr($text, match ($mode) {
            'distinct' => ['ې'=>'ې', 'ۆ'=>'ۆ'],
            'yeh' => ['ې'=>'ے', 'ۆ'=>'و'],
            default => ['ې'=>'ی', 'ۆ'=>'و'],
        });
    }

    // Run after protected dictionary readings and previously sung lines are restored.
    public static function finish(string $text, array $controls, array $entries = [], bool $ownerTrial = false): string
    {
        $text = preg_replace('/(?<![\p{L}\p{M}])ع\p{M}*[اآ]/u', 'آ', $text) ?? $text;
        $text = preg_replace_callback(WordDictionary::WORD, static function ($match) {
            $word = $match[0];
            $key = WordDictionary::key($word, 'fa_af');
            if (!isset(self::OPEN[$key])) return $word;
            // A restored entry can still contain a short vowel before its long vowel.
            return str_contains(self::OPEN[$key], 'ۆ')
                ? preg_replace('/ُ?و/u', 'ۆ', $word, 1)
                : preg_replace('/ِ?[یي]/u', 'ې', $word, 1);
        }, $text) ?? $text;

        $text = self::spell($text, $controls['kabuli_vowels'] ?? 'plain');
        $audience = $controls['kabuli_small_words'] ?? 'admin';
        if ($audience === 'everyone' || ($audience === 'admin' && $ownerTrial)) {
            return KabuliSmallWords::render($text, $entries, $controls['kabuli_vowels'] ?? 'plain');
        }

        return $text;
    }

    public static function consistent(string $text, array $controls): string
    {
        $seen = [];
        $except = $controls['dari_meanings'] ?? [];
        $text = preg_replace_callback(WordDictionary::WORD, static function ($m) use (&$seen, $except) {
            $word = $m[0];
            if (!preg_match('/\p{Arabic}/u', $word)) return $word;
            $key = WordDictionary::key($word, 'fa_af');
            if (isset($except[$key]) || in_array($key, ['شیر','گل','ملک','کره','می','مې','نمې','نمی'], true)) return $word;
            $ending = str_ends_with($word, 'ِ') ? 'ِ' : '';
            if ($key === 'امید') return 'اُمّېد'.$ending;
            if ($key === 'چه') return 'چِه';
            if ($key === 'عطر') return 'عَطْر'.$ending;
            $word = preg_replace('/^ع\p{M}*[اآ]/u', 'آ', $word);
            if ($key === 'عاشق') return 'آشِق'.$ending;
            $base = preg_replace('/ِ$/u', '', $word);
            if (preg_match('/^(امروز|روز|گوش|پیش|دیر|هیچ|بی|سیر|کوه|دوست|روی|موی|بوی|زور)(ها(?:ی)?|ان|تر|ترین|م|ت|ش|ما|تان|مان|شان|هایشان|هایم|هایت|هایش|هایمان|هایتان)?$/uD', $key, $parts)) {
                $root = $parts[1];
                $suffix = $parts[2] ?? '';
                if ($root === 'بی' && $suffix !== '') return $word;
                $base = self::OPEN[$root].(str_contains($word, "‌") ? "‌" : '').$suffix;
            }

            return ($seen[$key] ??= $base).$ending;
        }, $text) ?? $text;

        return self::spell($text, $controls['kabuli_vowels'] ?? 'plain');
    }

    public static function markSilentHeh(string $text, string $source): string
    {
        $sourceWords = WordDictionary::words($source);
        $index = 0;

        return preg_replace_callback(WordDictionary::WORD, static function (array $match) use ($sourceWords, &$index): string {
            $word = $match[0];
            $original = $sourceWords[$index++] ?? $word;
            if (! preg_match('/\A(?<stem>.*)(?<letter>(?=\p{Arabic})\p{L})(?<marks>\p{M}*)ه(?<ending>\p{M}*)\z/u', $word, $parts)) {
                return $word;
            }

            $plain = preg_replace('/\p{M}/u', '', $original);
            if (in_array($parts['letter'], ['ا', 'آ', 'أ'], true) || in_array($plain, self::NON_A_ENDINGS, true)
                || preg_match('/ه\p{M}*\x{0652}\p{M}*\z/u', $original)) {
                return $word;
            }

            $marks = preg_replace('/[\x{064B}-\x{0650}\x{0652}\x{0670}]/u', '', $parts['marks']);
            $ending = str_replace("\u{0652}", '', $parts['ending']);

            return $parts['stem'].$parts['letter'].$marks."\u{064E}".'ه'.$ending;
        }, $text) ?? $text;
    }
}
