<?php

namespace App\Services;

final class SongContentRetry
{
    private const TAG = '\[\s*(?:intro|verse|(?:pre[- ]|post[- ])?chorus|bridge|instrumental(?:\s+break)?|interlude|refrain|hook|solo|outro)(?:\s+[\p{Nd}]+)?\s*\]';

    private const LATIN_WORD = "[\p{sc=Latin}][\p{sc=Latin}\p{M}\p{Nd}]*(?:['’][\p{sc=Latin}][\p{sc=Latin}\p{M}\p{Nd}]*)*";

    private const LENGTH_RULES = [
        'ja' => ['unit' => '[\p{L}\p{N}\p{S}]\p{M}*', 'unit_weight' => 5, 'word_weight' => 11],
        'ko' => ['unit' => '[가-힣]|[ᄀ-ᄒ][ᅡ-ᅵ][ᆨ-ᇂ]?', 'unit_weight' => 1, 'word_weight' => 2],
    ];

    public static function lengthRules(): array
    {
        return array_map(fn (array $rule) => [
            ...$rule,
            'pattern' => '('.self::LATIN_WORD.')|(?:'.$rule['unit'].')',
        ], self::LENGTH_RULES);
    }

    public static function words(string $lyrics, ?string $language = null): int
    {
        $rule = self::lengthRules()[$language ?? ''] ?? null;
        $weight = array_sum(array_map(fn (string $line) => self::lineWords($line, $rule), preg_split('/\R/u', $lyrics)));

        return (int) ceil($weight / ($rule['word_weight'] ?? 1));
    }

    private static function lineWords(string $line, ?array $rule): int
    {
        if (preg_match('/^[\p{Zs}\t]*\[[^\]]+\][\p{Zs}\t]*$/uD', $line)) {
            return 0;
        }
        $line = preg_replace('/'.self::TAG.'/iu', ' ', $line) ?? $line;

        if ($rule !== null) {
            preg_match_all('/'.$rule['pattern'].'/u', $line, $matches);
            $latin = count(array_filter($matches[1], fn (string $token) => $token !== ''));

            return $latin * $rule['word_weight'] + (count($matches[0]) - $latin) * $rule['unit_weight'];
        }

        return preg_match_all("/[\p{L}\p{N}][\p{L}\p{N}\p{M}\x{200c}\x{200d}]*(?:['’][\p{L}\p{N}][\p{L}\p{N}\p{M}\x{200c}\x{200d}]*)*/u", $line);
    }

    public static function shorten(string $lyrics, int $limit, ?string $language = null): array
    {
        $rule = self::lengthRules()[$language ?? ''] ?? null;
        $limit *= $rule['word_weight'] ?? 1;
        $parts = preg_split('/(\R[\p{Zs}\t]*\R)/u', $lyrics, -1, PREG_SPLIT_DELIM_CAPTURE);
        $prefix = $kept = '';
        $words = $lines = 0;
        for ($i = 0; $i < count($parts); $i += 2) {
            $stanza = $parts[$i];
            $counts = array_filter(array_map(fn (string $line) => self::lineWords($line, $rule), preg_split('/\R/u', $stanza)));
            $count = array_sum($counts);
            if ($words + $count > $limit) {
                if ($lines === 0) {
                    $selection = self::shortenLines($stanza, $limit, $rule);
                    $selection['lyrics'] = $prefix.$selection['lyrics'];

                    return $selection;
                }

                break;
            }
            $prefix .= $stanza;
            if ($count > 0) {
                $words += $count;
                $lines += count($counts);
                $kept = $prefix;
            }
            $prefix .= $parts[$i + 1] ?? '';
        }

        return ['lyrics' => $kept, 'lines' => $lines];
    }

    private static function shortenLines(string $lyrics, int $limit, ?array $rule): array
    {
        $parts = preg_split('/(\R)/u', $lyrics, -1, PREG_SPLIT_DELIM_CAPTURE);
        $prefix = $kept = '';
        $words = $lines = 0;
        for ($i = 0; $i < count($parts); $i += 2) {
            $line = $parts[$i];
            $count = self::lineWords($line, $rule);
            if ($rule !== null && $lines === 0 && $count > $limit) {
                $measuredLine = preg_replace_callback('/'.self::TAG.'/iu', fn (array $tag) => str_repeat(' ', strlen($tag[0])), $line);
                preg_match_all('/'.$rule['pattern'].'/u', $measuredLine, $tokens, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
                $end = 0;
                foreach ($tokens as $token) {
                    $words += isset($token[1]) ? $rule['word_weight'] : $rule['unit_weight'];
                    if ($words > $limit) break;
                    $end = $token[0][1] + strlen($token[0][0]);
                }

                return ['lyrics' => $prefix.substr($line, 0, $end), 'lines' => $end > 0 ? 1 : 0];
            }
            if ($count > 0 && $lines > 0 && $words + $count > $limit) {
                break;
            }
            $prefix .= $line;
            if ($count > 0) {
                $words += $count;
                $lines++;
                $kept = $prefix;
            }
            $prefix .= $parts[$i + 1] ?? '';
        }

        return ['lyrics' => $kept, 'lines' => $lines];
    }

    public static function eligible(array $diagnostics): bool
    {
        $finish = $diagnostics['finish_reason'];
        $block = $diagnostics['block_reason'];

        return ($finish === 'RECITATION' && in_array($block, [null, 'RECITATION'], true))
            || ($block === 'RECITATION' && $finish === null);
    }
}
