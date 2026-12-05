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
}
