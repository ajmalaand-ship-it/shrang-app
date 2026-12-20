<?php

namespace App\Services\Pashto;

final class Clean
{
    public static function apply(string $lyrics, array $safety = []): string
    {
        $lyrics = ($safety['tatweel'] ?? true) ? self::withoutTatweel($lyrics) : $lyrics;
        $lyrics = ($safety['spelling'] ?? true) ? strtr($lyrics, ['ك' => 'ک', 'ى' => 'ی']) : $lyrics;
        if ($safety['spelling'] ?? true) {
            $lyrics = str_replace('ہ', 'ه', $lyrics);
            $lyrics = preg_replace('/(?<![بپتٹجدڈڑکگچ])ھ/u', 'ه', $lyrics);
            $lyrics = preg_replace('/ے(?=\p{M}*(?=\p{L})\p{Arabic})/u', 'ی', $lyrics);
            $lyrics = str_replace('ے', 'ې', $lyrics);
        }
        if ($safety['zwarakai-form'] ?? true) {
            $lyrics = Marks::normaliseZwarakai($lyrics);
        }
        if (! ($safety['punctuation'] ?? true)) {
            return $lyrics;
        }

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
