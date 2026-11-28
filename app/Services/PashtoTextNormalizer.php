<?php

namespace App\Services;

use Normalizer;

final class PashtoTextNormalizer
{
    public function removeInvisibleCharacters(string $text): string
    {
        return preg_replace('/[\x{200B}\x{200C}\x{200D}\x{2060}\x{FEFF}]/u', '', $text) ?? $text;
    }

    public function normalize(string $text): string
    {
        if (class_exists(Normalizer::class)) {
            $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
        }
        $text = str_replace(["\r\n", "\r", "\u{2028}", "\u{2029}"], "\n", $text);
        $text = str_replace(["\u{00A0}", "\u{202F}"], ' ', $text);
        $text = $this->removeInvisibleCharacters($text);
        $lines = array_map(function (string $line): string {
            $line = preg_replace('/[\t\x{000B}\x{000C} ]+/u', ' ', $line) ?? $line;

            return trim($line, ' ');
        }, explode("\n", $text));
        $text = preg_replace('/\n{3,}/u', "\n\n", implode("\n", $lines)) ?? implode("\n", $lines);

        return trim($text, "\n");
    }
}
