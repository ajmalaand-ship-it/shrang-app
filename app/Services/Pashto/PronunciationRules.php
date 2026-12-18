<?php

namespace App\Services\Pashto;

final class PronunciationRules
{
    public const ZWARAKAI = 'final-zwarakai';

    public const ZWARAKAI_TEXT = "Words that end with the short ə sound (zwarakai) end with ۀ, with no zabar before it: پۀ، نۀ، بۀ، تۀ، څۀ، زۀ، کۀ. Words that end with a real 'a' sound keep ه, e.g. مینه.";

    public const DEFAULTS = [
        'final-vowel-jazm' => [
            'text' => 'No jazm on a word that ends with a vowel letter: ـه ې ي ی ۍ و ا.',
            'example' => 'سَه ✓ سَهْ ✗',
            'enabled' => true,
        ],
        'zer-before-e' => [
            'text' => 'No zer on the letter before ې.',
            'example' => 'چې ✓ چِې ✗',
            'enabled' => true,
        ],
        self::ZWARAKAI => [
            'text' => self::ZWARAKAI_TEXT,
            'example' => null,
            'enabled' => false,
        ],
    ];

    public const PRONOUNCED_HEH = ['آه'];

    // These guide marking only. The provider must never rewrite the source spelling.
    public static function spokenRules(array $exceptions): array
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

    public static function safety(string $lang): array
    {
        return ['tatweel' => 'Remove decorative stretching (ـ) during preparation.'] + ($lang === 'ps' ? [
            'zwarakai-form' => 'Join ه and its hamza as ۀ during Pashto preparation. Dictionary keys stay normalized.',
            'spelling' => 'Normalize ك and ى in the singing copy.',
            'punctuation' => 'Remove decorative punctuation and tidy spacing.',
            'final-vowel-jazm' => 'Remove final sukun on ه ۀ ې ي ی ۍ و ا.',
            'zer-before-e' => 'Clear zer immediately before ې.',
            self::ZWARAKAI => 'Clear zabar before final ۀ.',
            'clusters' => 'Repair known consonant clusters and misplaced onset vowels. Skip Admin readings.',
            'onset' => 'Clear initial sukun on two-letter words ending in ې ی ي ه و ا.',
            'alif' => 'Remove redundant zabar after a zabar and ا.',
            'deep' => 'Correct the reading of ژور without changing ژوند.',
            'aynMarks' => 'Supply missing marks on bare شعر، شمع، قلعه before ع changes.',
        ] : [
            'silent' => 'Mark silent final ه during Dari preparation.',
            'prefix' => 'Repair marks on verb prefixes during Dari preparation.',
            'annotations' => 'Remove tanwin, dagger alif and recitation marks.',
            'readings' => 'Use established readings for حضور، بغض، ظلم، صبر، طلوع.',
            'phrases' => 'Split dense Dari lines at natural pauses.',
        ]);
    }

    public static function extra(array $controls, string $language): array
    {
        $defaults = ['base' => ['text' => Harakat::base($language), 'enabled' => true, 'example' => null]];
        if ($language === 'ps') {
            $defaults += self::spokenRules($controls['spoken_heh'] ?? self::PRONOUNCED_HEH);
        } else {
            $defaults['fill'] = ['text' => Harakat::fillInstruction(), 'enabled' => true, 'example' => null];
        }

        return array_diff_key(array_replace_recursive($defaults, $controls['extra'] ?? []), $controls['deleted'] ?? []);
    }

    public static function switches(array $controls, string $language): array
    {
        $values = array_fill_keys(array_keys(self::safety($language)), true);
        foreach (self::DEFAULTS as $id => $rule) {
            if (isset($values[$id])) {
                $values[$id] = $controls['rules'][$id]['enabled'] ?? $rule['enabled'];
            }
        }

        return ($controls['safety'] ?? []) + $values;
    }
}
