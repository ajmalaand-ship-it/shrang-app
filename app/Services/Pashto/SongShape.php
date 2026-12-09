<?php

namespace App\Services\Pashto;

final class SongShape
{
    public static function apply(string $marked, int $seconds): string
    {
        if ($seconds === 30) {
            return $marked;
        }

        if ($seconds === 60) {
            // Preserve authored line breaks and add only section labels.
            $lines = preg_split('/(\R)/u', $marked, -1, PREG_SPLIT_DELIM_CAPTURE);
            $nonempty = array_keys(array_filter($lines, fn ($line, $i) => $i % 2 === 0 && trim($line) !== '', ARRAY_FILTER_USE_BOTH));
            $starts = [0];
            if (count($nonempty) > 1) {
                $starts[] = $nonempty[max(1, count($nonempty) - 2)];
            }

            return self::insertShortSongTags($lines, $starts);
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
        $sections = $seconds === 180 ? [] : ['[Intro]'];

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
        if ($seconds !== 180) {
            $sections[] = '[Outro]';
        }

        return implode("\n\n", $sections);
    }

    public static function tagStanzas(string $lyrics): string
    {
        $lines = preg_split('/(\R)/u', $lyrics, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($lines === false) {
            return $lyrics;
        }

        $starts = $nonempty = [];
        $afterBreak = true;
        for ($i = 0, $count = count($lines); $i < $count; $i += 2) {
            if (preg_match('/\A\h*\z/u', $lines[$i])) {
                $afterBreak = true;
                continue;
            }

            $nonempty[] = $i;
            if ($afterBreak) {
                $starts[] = $i;
                $afterBreak = false;
            }
        }

        if (count($starts) === 1) {
            $starts = array_column(array_chunk($nonempty, 2), 0);
        }

        return self::insertShortSongTags($lines, $starts, $lines[1] ?? "\n");
    }

    private static function insertShortSongTags(array $lines, array $starts, string $lineBreak = "\n"): string
    {
        foreach ($starts as $index => $start) {
            $tag = $index % 2 === 0 ? '[Verse]' : '[Chorus]';
            $lines[$start] = $tag.$lineBreak.$lines[$start];
        }

        return implode('', $lines);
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
