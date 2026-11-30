<?php

namespace App\Services;

final class LyricsCharacterCount
{
    // Single definition, also serialized into the browser detector configuration.
    public const IGNORED = "\u{064B}-\u{065F}\u{0670}\u{06D6}-\u{06ED}";

    public static function withoutMarks(string $text): string
    {
        return preg_replace('/['.self::IGNORED.']/u', '', $text);
    }

    public static function count(string $text): int
    {
        return mb_strlen(self::withoutMarks($text));
    }

    public static function limit(int $maximum): \Closure
    {
        return static function ($attribute, $value, $fail) use ($maximum) {
            if (is_string($value) && self::count($value) > $maximum) {
                $fail("The {$attribute} field must not exceed {$maximum} characters (pronunciation marks excluded).");
            }
        };
    }
}
