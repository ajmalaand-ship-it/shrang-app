<?php

namespace App\Services\Pashto;

final class Marks
{
    private const PASHTO_LETTER = '/\A[اآأإءبپتټثجځچڅحخدډذرړزژږسښشصضطظعغفقکكګگلمنڼوهۀةیيېۍئى]\z/u';
    public const MARKS = '/[\x{064E}-\x{0652}]/u';

    public static function isLetter(string $character): bool
    {
        return preg_match(self::PASHTO_LETTER, $character) === 1;
    }

    public static function additions(string $original, string $marked): ?array
    {
        $source = mb_str_split($original);
        $index = 0;
        $added = [];
        $onLetter = false;
        foreach (mb_str_split($marked) as $position => $character) {
            if (($source[$index] ?? null) === $character) {
                $index++;
                if (! preg_match('/\p{M}/u', $character)) {
                    $onLetter = self::isLetter($character);
                }
            } elseif ($onLetter && preg_match(self::MARKS, $character)) {
                $added[] = $position;
            } else {
                return null;
            }
        }

        return $index === count($source) ? $added : null;
    }

}
