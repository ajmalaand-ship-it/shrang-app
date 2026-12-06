<?php

namespace App\Services;

final class SongContentRetry
{
    private const TAG = '\[\s*(?:intro|verse|(?:pre[- ]|post[- ])?chorus|bridge|instrumental(?:\s+break)?|interlude|refrain|hook|solo|outro)(?:\s+[\p{Nd}]+)?\s*\]';

    public static function words(string $lyrics): int
    {
        return array_sum(array_map(self::lineWords(...), preg_split('/\R/u', $lyrics)));
    }

    private static function lineWords(string $line): int
    {
        if (preg_match('/^[\p{Zs}\t]*\[[^\]]+\][\p{Zs}\t]*$/uD', $line)) {
            return 0;
        }
        $line = preg_replace('/'.self::TAG.'/iu', ' ', $line) ?? $line;

        return preg_match_all("/[\p{L}\p{N}][\p{L}\p{N}\p{M}\x{200c}\x{200d}]*(?:['’][\p{L}\p{N}][\p{L}\p{N}\p{M}\x{200c}\x{200d}]*)*/u", $line);
    }

    public static function shorten(string $lyrics, int $limit): array
    {
        $parts = preg_split('/(\R[\p{Zs}\t]*\R)/u', $lyrics, -1, PREG_SPLIT_DELIM_CAPTURE);
        $prefix = $kept = '';
        $words = $lines = 0;
        for ($i = 0; $i < count($parts); $i += 2) {
            $stanza = $parts[$i];
            $counts = array_filter(array_map(self::lineWords(...), preg_split('/\R/u', $stanza)));
            $count = array_sum($counts);
            if ($words + $count > $limit) {
                if ($lines === 0) {
                    $selection = self::shortenLines($stanza, $limit);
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

    private static function shortenLines(string $lyrics, int $limit): array
    {
        $parts = preg_split('/(\R)/u', $lyrics, -1, PREG_SPLIT_DELIM_CAPTURE);
        $prefix = $kept = '';
        $words = $lines = 0;
        for ($i = 0; $i < count($parts); $i += 2) {
            $line = $parts[$i];
            $count = self::lineWords($line);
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
