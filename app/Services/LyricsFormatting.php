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

    public const ACTION = '^(?:(?:please|pls|مهرباني وکړئ|لطفا|براہ کرم|من فضلك|कृपया|por favor|bitte|merci)\s+)?(?:repost(?:ing|ed|s)?|shar(?:es?|ed|ing)|follow(?:s|ed|ing)?|lik(?:es?|ed|ing)|cop(?:y|ies|ied|ying)|بیا خپور کړئ|بیا خپرول|شریک یې کړئ|شریک کړئ|شریکول|فالو کړئ|لایک کړئ|کاپي کړئ|کاپي|شېر کړئ|شېر|شیر|لایک|فالو|ریپوست|بازنشر(?: کنید)?|اشتراک گذاری|به اشتراک بگذارید|دنبال کنید|لایک کنید|کپی(?: کنید)?|ری پوسٹ(?: کریں)?|ریپوسٹ(?: کریں)?|شیئر(?: کریں)?|فالو کریں|لائک(?: کریں)?|کاپی(?: کریں)?|إعادة نشر|أعد النشر|مشاركة|شارك|شاركوا|متابعة|تابع|إعجاب|أعجبني|نسخ|انسخ|रीपोस्ट(?: करें)?|शेयर(?: करें)?|फ[़]?ॉलो(?: करें)?|लाइक(?: करें)?|कॉपी(?: करें)?|republica(?:r)?|comparte|compartir|sigue|seguir|me gusta|copia(?:r)?|compartilhe|compartilhar|siga|curtir|curta|copie|repostez|partage(?:r|z)?|suivez|suivre|aimez|copie(?:r|z)|reposten|teilen|folge mir|folgen|liken|kopieren|リポスト|シェア|フォロー|いいね|コピー|리포스트|공유|팔로우|좋아요|복사)(?:\s+(?:please|pls|لطفا|por favor|bitte)|してください|해 주세요)?$';

    private static function extraLine(string $line): bool
    {
        $line = trim($line);
        if (str_starts_with($line, '[')) {
            return false;
        }
        $words = preg_replace('/^[\p{P}\s]+|[\p{P}\s]+$/u', '', $line);
        $words = mb_strtolower(preg_replace('/[\h\x{200c}]+/u', ' ', $words));
        $parts = preg_split('/\s*[,،|&+]\s*|\s+(?:and|و|او)\s+/u', $words);
        $action = static fn ($part) => preg_match('~'.self::ACTION.'~iu', $part);

        return ($action($words) || ! array_filter($parts, fn ($part) => ! $action($part)))
            || preg_match('/^(?:[\p{L}\p{N}]+_[\p{L}\p{N}_]+|[a-zA-Z]{2,}\d{3,})$/u', $line);
    }

    /** Never persist this copy over the author's lyrics, even on regeneration. */
    public static function forSinging(string $text, string $style = ''): string
    {
        $locked = in_array($style, ['slow_ghazal', 'fast_ghazal', 'tappa', 'modern_tappa'], true);
        $lines = [];
        foreach (preg_split('/\R/u', $text) as $line) {
            $plain = preg_replace('/(?![\x{200c}\t])[\p{Cf}\p{Cc}\x{034f}]/u', '', $line);
            $plain = self::withoutSocial($locked ? $plain : preg_replace('/^\s*[@＠][^:：\s]{1,64}[:：]\s*/u', '', $plain));
            if (! $locked && self::extraLine($plain)) {
                continue;
            }
            if (trim($line) !== '' && ! preg_match('/[\p{L}\p{N}]/u', $plain)) {
                continue;
            }
            $lines[] = rtrim($plain);
        }

        // A lone letter is only debris in a longer poem, never in a run of short lines.
        $body = array_filter($lines, fn ($line) => trim($line) !== '');
        if (! $locked && count($body) >= 5 && ! Pashto\SongShape::authored($text)) {
            $letters = array_filter($body, fn ($line) => preg_match('/^\p{L}\p{M}*$/u', trim($line)));
            if (count($body) % 2 && count($letters) === 1 && ! preg_match('/^[AIa]$/', trim(reset($letters)))) {
                unset($lines[array_key_first($letters)]);
            }
        }

        $copy = implode("\n", $lines);
        if (! $locked && preg_match('/\A\s*([^\r\n]+)\n\h*\n+(.+)\z/us', $copy, $top)) {
            $heading = trim($top[1]);
            $size = count(preg_split('/\s+/u', $heading));
            $groups = preg_split('/\n(?:\h*\n)+/u', trim($top[2]));
            $repeated = str_contains($top[2], $heading);
            if (count($groups) > 2 && preg_match('/^\(.*\)$/u', end($groups)) && $repeated) {
                array_pop($groups); // Compare stanza sizes only. Keep the closing line in the singing copy.
            }
            $sizes = array_unique(array_map(fn ($group) => count(explode("\n", $group)), $groups));
            // A line with the same length as the verse may be its opening, even after a blank.
            $first = mb_strlen(trim(explode("\n", $groups[0])[0]));
            $similar = abs(mb_strlen($heading) - $first) <= $first / 4;
            if (($repeated || !$similar) && $size > 3 && $size <= 6 && count($groups) >= 2 && count($sizes) === 1 && min($sizes) >= 2
                && ! Pashto\SongShape::authored($copy) && ! preg_match('/[.!?؟۔]$/u', $heading)) {
                return $top[2];
            }
        }

        return $copy;
    }
}
