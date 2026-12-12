<?php

namespace App\Services\Pashto;

final class KabuliDari
{
    public const RULES = "Use natural Afghan Kabuli Dari, NOT Iranian Persian or a Tehran accent. Fatha (zabar) before final silent ه = 'a' (خندَه khanda, خانَه khāna, بچَه bacha). Kasra (zer) = 'i' and damma (pesh) = 'u' (دِل dil, گُل gul, کِتاب kitāb). Ezafe = '-i' (دلِ من dil-i man). Keep the majhul long vowels ē and ō (شیر shēr, روز rōz, کوه kōh, دیر dēr, پیش pēsh, گوش gōsh). Use the diphthongs 'aw', not 'ow', and 'ay' (نو naw, روشن rawshan). Pronounce the verb prefix می as mē (میروم mēravam). Keep ق and غ distinct. Use Kabuli accent and rhythm.";

    // Consonantal h after alif is visible in the spelling. These common
    // spellings also retain h, or use a different short vowel, in Kabuli.
    private const NON_A_ENDINGS = ['آه', 'الله', 'تنبیه', 'توجیه', 'تشبیه', 'چه', 'که', 'ده', 'ره',
        'شبه', 'شکوه', 'انبوه', 'گروه', 'کوه', 'وجه', 'منزه', 'فقیه', 'سفیه', 'شبیه'];

    public static function missingWords(string $text): array
    {
        return array_values(array_unique(array_filter(WordDictionary::words($text), static fn ($word) =>
            preg_match('/\p{Arabic}/u', $word) && ! preg_match(Marks::MARKS, $word)
            && ! in_array($word, ['را', 'با', 'ما', 'تا', 'این', 'آن', 'او', 'از'], true)
        )));
    }

    public static function verbPrefixes(string $text): string
    {
        // A joiner explicitly separates the prefix. For closed spellings,
        // guard common nouns and require a verb ending or a bare past stem.
        return preg_replace_callback(
            '/(?<![\p{L}\p{M}])(?<negative>ن\p{M}*)?م\p{M}*[یيې]\p{M}*(?<gap>[\x{200C}\x{200D}]+|\h*)(?<stem>(?=\p{Arabic})\p{L}[\p{L}\p{M}]*)/u',
            static function (array $match): string {
                $stem = preg_replace('/\p{M}/u', '', $match['stem']);
                if (! preg_match('/[\x{200C}\x{200D}]/u', $match['gap'])
                    && (preg_match('/^(?:وه|هن|ان|ز|همان|ل|عاد|لاد|راث|نا|زبان)(?:م|ی|ت|یم|ید|ند)?$/u', $stem)
                        || ! preg_match('/^.+(?:م|ی|د|ت|ند|یم|ید)$/u', $stem))) {
                    return $match[0];
                }

                return $match['negative'].'مې'.$match['gap'].$match['stem'];
            }, $text
        ) ?? $text;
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
