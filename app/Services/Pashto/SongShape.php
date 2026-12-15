<?php

namespace App\Services\Pashto;

use App\Services\SongContentRetry;

final class SongShape
{
    private const SECTION = '/^\h*(\[(?:Intro|Verse|Chorus|Bridge|Instrumental(?: break)?|Outro)(?:\h+\d+)?\])\h*\r?$/imu';

    private const GHAZAL_STYLES = [
        'ps' => 'slow_ghazal', 'fa_af' => 'dari_ghazal', 'fa' => 'dari_ghazal',
        'fa_ir' => 'persian_ghazal', 'ur' => 'ghazal',
    ];

    /** Detect on the authored poem, before pronunciation changes its spelling. */
    public static function ghazalStyle(string $language, string $style, int $seconds, string $poem): ?string
    {
        $choice = self::GHAZAL_STYLES[$language] ?? null;
        if (! $choice || ! in_array($seconds, [30, 60, 180], true) || ($style !== '' && $style !== $choice)) {
            return null;
        }

        $lines = self::poemLines($poem);
        if ($style === $choice) {
            return count($lines) >= 2 ? $choice : null;
        }
        if (count($lines) < 4 || count($lines) % 2 !== 0) {
            return null;
        }

        // Matching the final whole word also covers a multi-word radif.
        foreach ($lines as $i => $line) {
            if ($i > 0 && $i % 2 === 0) {
                continue;
            }
            $plain = strtr(mb_strtolower($line), ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک']);
            $plain = preg_replace('/[\p{M}\p{Cf}ـ]/u', '', $plain);
            if (! preg_match('/([\p{L}\p{N}]+)[^\p{L}\p{N}]*$/u', $plain, $match)) {
                return null;
            }
            $radif ??= $match[1];
            if ($match[1] !== $radif) {
                return null;
            }
        }

        return $choice;
    }

    private static function poemLines(string $text): array
    {
        $lines = preg_split('/\R/u', $text);

        return array_values(array_filter($lines, static fn ($line) => trim($line) !== ''
            && ! preg_match(self::SECTION, $line)));
    }

    /** Reuse the exact marked lines. The word guide only shortens the refrain. */
    public static function ghazal(string $marked, string $language, int $guide): string
    {
        $lines = self::poemLines($marked);
        if (count($lines) < 2) {
            return $marked;
        }

        $matla = $lines[0]."\n".$lines[1];
        $couplets = array_chunk(array_slice($lines, 2), 2);
        $repeats = max(1, count($couplets));
        $words = SongContentRetry::words(implode("\n", $lines), $language);
        $refrain = $words + $repeats * SongContentRetry::words($matla, $language) > $guide ? $lines[1] : $matla;
        $sections = ['[Intro]', "[Chorus]\n".$matla];
        foreach ($couplets as $couplet) {
            $sections[] = '[Instrumental break]';
            $sections[] = "[Verse]\n".implode("\n", $couplet);
            $sections[] = "[Chorus]\n".$refrain;
        }
        if (! $couplets) {
            $sections[] = '[Instrumental break]';
            $sections[] = "[Chorus]\n".$refrain;
        }
        $sections[] = '[Outro]';

        return implode("\n\n", $sections);
    }

    public static function sections(string $lyrics): array
    {
        preg_match_all(self::SECTION, $lyrics, $matches);

        return $matches[1];
    }

    /** Choose on authored words, then copy whole prepared lines without re-marking them. */
    public static function social(string $source, string $marked, string $language, int $seconds, int $guide, bool $ghazal): array
    {
        [$original, $chorus] = self::socialLines($source);
        [$lines] = self::socialLines($marked);
        if (! $lines) {
            return ['lyrics' => $marked, 'sections' => []];
        }

        $keys = array_map(static fn ($line) => mb_strtolower(trim(preg_replace('/[\p{P}\s]+/u', ' ', $line))),
            count($original) === count($lines) ? $original : $lines);
        $opening = array_slice(array_keys($lines), 0, 2);
        $chorus = array_values(array_intersect($chorus, array_keys($lines)));
        $matla = $ghazal && ! $chorus;
        $hook = $chorus ?: ($matla ? $opening : self::repeatedHook($keys, $opening));
        $words = static fn ($ids) => SongContentRetry::words(implode("\n", array_map(static fn ($id) => $lines[$id], $ids)), $language);
        // Reserve three hooks. For a matla, allow room for the next couplet.
        $verse = $matla ? array_slice(array_keys($lines), 2, 2) : [];
        while (count($hook) > 1 && $words(array_merge($hook, $hook, $hook, $verse)) > $guide) {
            if ($matla) {
                $hook = [$hook[1]];
            } else {
                array_pop($hook);
            }
        }

        $body = [];
        $pattern = array_map(static fn ($id) => $keys[$id], $hook);
        // When only the second matla line fits, do not orphan the first in a verse.
        $start = $matla ? count($opening) : 0;
        for ($i = $start; $i < count($lines) && count($body) < ($seconds === 30 ? 4 : 8);) {
            if (array_slice($keys, $i, count($hook)) === $pattern) {
                $i += count($hook);
                continue;
            }
            if ($words(array_merge($hook, $hook, $hook, $body, [$i])) > $guide) {
                break;
            }
            $body[] = $i++;
        }

        $middle = (int) ceil(count($body) / 2);
        if ($matla && $middle > 1 && $middle % 2 === 1) {
            $middle--;
        }
        $sections = $blocks = [];
        foreach ([$hook, array_slice($body, 0, $middle), $hook, array_slice($body, $middle), $hook] as $i => $ids) {
            if (! $ids) {
                continue;
            }
            $tag = $i % 2 ? '[Verse]' : '[Chorus]';
            $sections[] = $tag.' '.implode(', ', array_map(static fn ($id) => $id + 1, $ids));
            $blocks[] = $tag."\n".implode("\n", array_map(static fn ($id) => $lines[$id], $ids));
        }

        return ['lyrics' => implode("\n\n", $blocks), 'sections' => $sections];
    }

    private static function socialLines(string $text): array
    {
        $lines = $chorus = [];
        $inside = false;
        foreach (preg_split('/\R/u', $text) as $line) {
            if (trim($line) === '' || preg_match('/^\h*\[[^\]]+\]\h*$/u', $line)) {
                $inside = ! $chorus && preg_match('/^\h*\[(?:chorus|hook|refrain)(?:\h+\d+)?\]\h*$/iu', $line);
                continue;
            }
            if ($inside) {
                $chorus[] = count($lines);
            }
            $lines[] = $line;
        }

        return [$lines, $chorus];
    }

    private static function repeatedHook(array $keys, array $fallback): array
    {
        $best = 1;
        // Prefer a complete couplet when it recurs as often as a single line.
        foreach ([2, 1] as $size) {
            $seen = [];
            for ($i = 0; $i <= count($keys) - $size; $i++) {
                $key = implode("\n", array_slice($keys, $i, $size));
                $seen[$key][] = $i;
            }
            foreach ($seen as $positions) {
                if (count($positions) > $best) {
                    $best = count($positions);
                    $fallback = range($positions[0], $positions[0] + $size - 1);
                }
            }
        }

        return $fallback;
    }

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
