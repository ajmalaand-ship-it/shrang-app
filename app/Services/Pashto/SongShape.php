<?php

namespace App\Services\Pashto;

final class SongShape
{
    public static function apply(string $marked, int $seconds): string
    {
        if ($seconds === 60) {
            // Preserve authored line breaks and add only section labels.
            $lines = preg_split('/(\R)/u', $marked, -1, PREG_SPLIT_DELIM_CAPTURE);
            $nonempty = array_keys(array_filter($lines, fn ($line, $i) => $i % 2 === 0 && trim($line) !== '', ARRAY_FILTER_USE_BOTH));
            if (count($nonempty) > 1) {
                $lines[$nonempty[max(1, count($nonempty) - 2)]] = "[Chorus]\n".$lines[$nonempty[max(1, count($nonempty) - 2)]];
            }

            return "[Verse]\n".implode('', $lines);
        }
        $authoredChorus = preg_match('/^\h*\[Chorus\]\h*\R([^\r\n]+)\R([^\r\n]+)$/imu', $marked, $chorusMatch)
            ? [$chorusMatch[1], $chorusMatch[2]] : null;
        $marked = preg_replace('/^\h*\[(?:Intro|Verse(?:\h+\d+)?|Chorus|Bridge|Instrumental(?:\h+break)?|Outro)\]\h*(?:\R|$)/imu', '', $marked) ?? $marked;
        $stanzas = preg_split('/\R(?:\h*\R)+/u', trim($marked));
        $stanzas = array_map(fn (string $stanza) => preg_split('/\R/u', $stanza, -1, PREG_SPLIT_NO_EMPTY), $stanzas);
        $lines = array_merge(...$stanzas);
        if (! $lines) {
            return '';
        }
        $sections = ['[Intro]'];

        if (count($lines) > 6) {
            $sections[] = "[Chorus]\n".implode("\n", array_slice($lines, 0, 2));
            $consumed = 2;
            $verse = 0;
            foreach ($stanzas as $index => $stanza) {
                $originalCount = count($stanza);
                $stanza = array_slice($stanza, $consumed);
                $consumed = max(0, $consumed - $originalCount);
                if ($stanza) {
                    if ($index > 0) {
                        $sections[] = '[Instrumental break]';
                    }
                    $sections[] = '[Verse '.++$verse."]\n".implode("\n", $stanza);
                }
            }
        } else {
            $couplet = array_slice($lines, 0, 2);
            if ($authoredChorus && self::coupletOccurrences($lines, $authoredChorus)) {
                $couplet = $authoredChorus;
            } else {
                $repeats = 1;
                foreach (array_keys($lines) as $index) {
                    $candidate = array_slice($lines, $index, 2);
                    if (count($candidate) === 2 && ($count = self::coupletOccurrences($lines, $candidate)) > $repeats) {
                        $couplet = $candidate;
                        $repeats = $count;
                    }
                }
            }
            $chorus = "[Chorus]\n".implode("\n", $couplet);
            foreach (array_chunk($lines, 2) as $index => $couplet) {
                if ($index > 0) {
                    $sections[] = '[Instrumental break]';
                }
                $sections[] = '[Verse '.($index + 1)."]\n".implode("\n", $couplet);
                $sections[] = $chorus;
            }
        }
        $sections[] = '[Outro]';

        return implode("\n\n", $sections);
    }

    private static function coupletOccurrences(array $lines, array $couplet): int
    {
        $count = 0;
        foreach ($lines as $index => $line) {
            if ($line === $couplet[0] && ($lines[$index + 1] ?? null) === $couplet[1]) {
                $count++;
            }
        }

        return $count;
    }
}
