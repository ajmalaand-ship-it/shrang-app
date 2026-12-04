<?php

namespace App\Services;

final class PashtoSongText
{
    public static function clean(string $lyrics): string
    {
        return preg_replace_callback('/[^\r\n]+/u', static function (array $match): string {
            $line = preg_replace('/[~*•·…]+|[-–—]{2,}/u', ' ', $match[0]);
            $line = preg_replace('/([،؛؟,;:!.?])(?:\h*[،؛؟,;:!.?])+/u', '$1', $line);
            $line = preg_replace('/\h*([،؛؟,;:!.?])\h*/u', '$1 ', $line);

            return trim(preg_replace('/\h+/u', ' ', $line), ' ');
        }, $lyrics) ?? $lyrics;
    }

    public static function structure(string $marked, int $chorusStart = 0): string
    {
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
            foreach ($stanzas as $stanza) {
                $originalCount = count($stanza);
                $stanza = array_slice($stanza, $consumed);
                $consumed = max(0, $consumed - $originalCount);
                if ($stanza) {
                    $sections[] = '[Instrumental break]';
                    $sections[] = '[Verse '.++$verse."]\n".implode("\n", $stanza);
                }
            }
        } else {
            $couplet = array_slice($lines, $chorusStart, 2);
            if ($authoredChorus && self::coupletOccurrences($lines, $authoredChorus)) {
                $couplet = $authoredChorus;
            } elseif ($chorusStart === 0) {
                // The first repeated adjacent pair is a cue to an authored refrain.
                foreach (array_keys($lines) as $index) {
                    $candidate = array_slice($lines, $index, 2);
                    if (count($candidate) === 2 && self::coupletOccurrences($lines, $candidate) > 1) {
                        $couplet = $candidate;
                        break;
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
