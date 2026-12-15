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
            'spoken-s' => [
                'text' => 'Rule D. Mark initial س clusters normally. After Rule B the singing copy replaces jazm on س with zabar before a consonant. Keep dictionary readings.',
                'example' => 'سْتُونَ → سَتُونَ، سْتَرْګې → سَتَرْګې، سْپِین → سَپِین',
                'enabled' => true,
            ],
            'spoken-initial' => [
                'text' => 'Mark initial ع with its spoken Pashto vowel. Keep the original letters. Only the singing copy changes initial ع to ا and uses the configured ح to ه sound.',
                'example' => 'عِشق → اِشق، عُمر → اُمر',
                'enabled' => true,
            ],
        ];
    }
}
