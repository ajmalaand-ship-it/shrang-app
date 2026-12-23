<?php

namespace App\Services;

final class LyricsFormatting
{
    // Keep these token classes in sync with stripSocial in the Create editor.
    private const SOCIAL = <<<'REGEX'
~(?:https?://|www\.)[^\s<>"“”]+
|(?:[\p{L}\p{N}-]+\.)+(?:com|org|net|io|me|co|app|edu|gov|info|de|fr|uk|pk|af)(?![\p{L}\p{N}])(?:/[^\s<>"“”]*)?
|[\#＃][\p{L}\p{M}\p{N}_\x{200c}]+
|[@＠][\p{L}\p{M}\p{N}_\x{200c}]+(?:[.-][\p{L}\p{M}\p{N}_]+)*
|[\#*0-9]\x{fe0f}?\x{20e3}
|[\p{Extended_Pictographic}\p{Regional_Indicator}\p{Emoji_Modifier}\x{fe0e}\x{fe0f}]+~iux
REGEX;

    public static function withoutSocial(string $text): string
    {
        $result = preg_replace_callback(self::SOCIAL, static function ($match) use ($text) {
            [$token, $offset] = $match[0];
            if (preg_match('/[.,!?;:،؛؟۔。！？，)）》]+$/u', $token, $tail)) {
                return $tail[0];
            }

            return preg_match('/[\p{L}\p{M}\p{N}]$/uD', substr($text, 0, $offset))
                && preg_match('/^[\p{L}\p{N}]/u', substr($text, $offset + strlen($token))) ? ' ' : '';
        }, $text, flags: PREG_OFFSET_CAPTURE);

        return $result ?? throw new \RuntimeException('Unable to filter lyric formatting.');
    }

    /** Never persist this copy over the author's lyrics, even on regeneration. */
    public static function forSinging(string $text): string
    {
        $lines = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $plain = preg_replace('/(?![\x{200c}\t])[\p{Cf}\p{Cc}\x{034f}]/u', '', $line);
            $plain = self::withoutSocial($plain);
            if (trim($line) !== '' && !preg_match('/[\p{L}\p{N}]/u', $plain)) {
                continue;
            }
            $lines[] = rtrim($plain);
        }

        return implode("\n", $lines);
    }
}
