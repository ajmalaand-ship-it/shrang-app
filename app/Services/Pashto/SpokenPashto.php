<?php

namespace App\Services\Pashto;

final class SpokenPashto
{
    public const EXCEPTIONS = ['آه'];

    // These guide marking only. The provider must never rewrite the source spelling.
    public static function rules(array $exceptions): array
    {
        $keep = $exceptions ? ' Keep final ه in '.implode('، ', $exceptions).'.' : '';

        return [
            'spoken-ending' => [
                'text' => 'Keep short ə endings as ۀ. For a or aa mark the zabar before final ه or retain the preceding alif. Keep the letters for marking. The singing copy drops this final ه.'.$keep,
                'example' => 'تۀ، زْړۀ، پۀ، نۀ، بۀ، څۀ · مَیْکَدَه → مَیْکَدَ، سِیپَارَه → سِیپَارَ، شَپَه → شَپَ، شاه → شا، الله → اللا',
                'enabled' => true,
            ],
            'spoken-cluster' => [
                'text' => 'Use common spoken Pashto. For two initial consonants pronounced together, put jazm on the first and the vowel on the second. Never insert a vowel before or between them. Keep real intervening vowels.',
                'example' => 'زْمَکَه → زْمَکَ، خْیَال، خْیَالُونَه → خْیَالُونَ، سْتُونَه → سْتُونَ، سْتَرْګې، سْپِین، زْړۀ، دْرُوند، سْپَوږمۍ',
                'enabled' => true,
            ],
            'spoken-initial' => [
                'text' => 'Mark initial ع with its spoken Pashto vowel. Keep the original letters. Only the singing copy changes initial ع to ا and uses the configured ح to ه sound.',
                'example' => 'عِشق → اِشق، عُمر → اُمر',
                'enabled' => true,
            ],
        ];
    }

    // Two written consonants alone do not prove a cluster. Correct known readings
    // even on a learned or fallback take. Leave other readings to the marker.
    private const READINGS = [
        'زمکه' => 'زْمَکَه', 'ځمکه' => 'ځْمَکَه', 'خیال' => 'خْیَال',
        'خیالونه' => 'خْیَالُونَه', 'خیالات' => 'خْیَالَات',
        'ستونه' => 'سْتُونَه', 'سترګې' => 'سْتَرْګې', 'سترګو' => 'سْتَرْګو',
        'سپین' => 'سْپِین', 'سپینه' => 'سْپِینَه', 'سپینې' => 'سْپِینې',
        'زړه' => 'زْړۀ', 'دروند' => 'دْرُوند', 'سپوږمۍ' => 'سْپَوږمۍ',
    ];

    public static function cluster(string $word): string
    {
        $key = str_replace('ي', 'ی', WordDictionary::key($word));
        if (isset(self::READINGS[$key])) {
            $marked = self::READINGS[$key];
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

        // For other AI-identified clusters keep jazm alone on the first
        // consonant and move any misplaced short vowel onto the second.
        return preg_replace('/^(\p{L})(?:ْ([َُِ])|([َُِ])ْ)(\p{L})(?![َُِْ])/u', '$1ْ$4$2$3', $word);
    }

    public static function render(string $text, array $dictionary, array $exceptions): string
    {
        $keep = array_fill_keys(array_map(WordDictionary::key(...), $exceptions), true);

        return preg_replace_callback(WordDictionary::WORD, static function ($match) use ($dictionary, $keep): string {
            $word = $match[0];
            $key = WordDictionary::key($word);
            $entry = $dictionary[$key] ?? [];
            if (($entry['source'] ?? null) !== 'admin') {
                $word = self::cluster($word);
            }
            if (str_starts_with($word, 'ع')) {
                $word = preg_replace('/^ع(?!\p{M})/u', match ($key) {
                    'عشق' => 'اِ', 'عمر' => 'اُ', default => 'ا',
                }, $word);
                $word = preg_replace('/^ع/u', 'ا', $word);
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
