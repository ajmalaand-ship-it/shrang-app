<?php

namespace App\Services\Pashto;

use Illuminate\Validation\ValidationException;

final class ArabicScript
{
    public const GROUPS = ['اآأإءئؤ', 'بپتټٹث', 'جځچڅحخ', 'دډڈذرړڑزژږ', 'سشښصضطظعغ', 'فقکكګگلمنڼں', 'وهھہةۀۂۃ', 'یيېۍىےۓ'];
    public const LETTER = '/\A(?=\p{scx:Arabic})\p{L}\z/u';

    public static function validate(string $value, string $field = 'word'): void
    {
        // Older entries can have padding around a half space. Validate a copy only.
        $word = preg_replace('/\h*\x{200C}\h*/u', "\u{200C}", trim($value));
        $error = match (true) {
            (bool) preg_match('/\s/u', $word) => 'single',
            (bool) preg_match('/\p{N}/u', $word) => 'numbers',
            (bool) preg_match('/\p{Latin}/u', $word) => 'latin',
            !preg_match('/\p{L}/u', Clean::withoutTatweel($word)) => 'missing',
            !preg_match('/\A(?:(?=\p{scx:Arabic})\p{L}|\p{M}|[\x{200C}\x{200D}])+\z/u', $word) => 'letters',
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages([$field => __('keyboard.'.$error)]);
        }
    }
}
