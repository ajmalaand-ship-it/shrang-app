<?php

namespace App\Services\Pashto;

final class Marks
{
    private const PASHTO_LETTER = '/\A[اآأإءبپتټثجځچڅحخدډذرړزژږسښشصضطظعغفقکكګگلمنڼوهۀةیيېۍئى]\z/u';
    public const MARKS = '/[\x{064E}-\x{0652}]/u';

    public static function normaliseZwarakai(string $text): string
    {
        return preg_replace('/ه(\p{M}*?)\x{0654}/u', 'ۀ$1', $text) ?? $text;
    }

    public static function isWordEnding(array $characters, int $position): bool
    {
        while (preg_match('/\A[\p{M}\x{200C}\x{200D}]/u', $characters[++$position] ?? '')) {
            // Marks and joiners do not end a word before another letter.
        }

        return ! preg_match('/\A\p{L}/u', $characters[$position] ?? '');
    }

    public static function isLetter(string $character): bool
    {
        return preg_match(self::PASHTO_LETTER, $character) === 1;
    }

    public static function additions(string $original, string $marked, bool $strict = false): ?array
    {
        $source = mb_str_split($strict ? $original : self::normaliseZwarakai($original));
        $candidate = mb_str_split($strict ? $marked : self::normaliseZwarakai($marked));
        $index = 0;
        $added = [];
        $onLetter = false;
        foreach ($candidate as $position => $character) {
            if (($source[$index] ?? null) === $character) {
                $index++;
                if (! preg_match('/\p{M}/u', $character)) {
                    $onLetter = $strict ? preg_match('/\A(?=\p{Arabic})\p{L}\z/u', $character) === 1 : self::isLetter($character);
                }
            } elseif (! $strict && ($source[$index] ?? null) === 'ه' && $character === 'ۀ'
                && self::isWordEnding($source, $index) && self::isWordEnding($candidate, $position)) {
                $index++;
                $onLetter = true;
                $added[] = $position;
            } elseif ($onLetter && preg_match(self::MARKS, $character)) {
                $added[] = $position;
            } else {
                return null;
            }
        }

        return $index === count($source) ? $added : null;
    }

}
