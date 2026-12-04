<?php

namespace App\Services\Pashto;

final class SingingLetters
{
    public static function apply(string $text): string
    {
        return strtr($text, ['ږ' => 'ګ', 'ښ' => 'خ', 'ځ' => 'ز', 'څ' => 'س']);
    }
}
