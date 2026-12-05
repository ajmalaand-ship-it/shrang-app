<?php

namespace App\Services\Pashto;

final class Clean
{
    public static function apply(string $lyrics): string
    {
        $lyrics = Marks::normaliseZwarakai(strtr(self::withoutTatweel($lyrics), ['ك' => 'ک', 'ى' => 'ی']));

        return preg_replace_callback('/[^\r\n]+/u', static function (array $match): string {
            $line = preg_replace('/[~*•·…]+|[-–—]{2,}/u', ' ', $match[0]);
            $line = preg_replace('/([،؛؟,;:!.?])(?:\h*[،؛؟,;:!.?])+/u', '$1', $line);
            $line = preg_replace('/\h*([،؛؟,;:!.?])\h*/u', '$1 ', $line);

            return trim(preg_replace('/\h+/u', ' ', $line), ' ');
        }, $lyrics) ?? $lyrics;
    }

    public static function withoutTatweel(string $lyrics): string
    {
        return str_replace("\u{0640}", '', $lyrics);
    }
}
