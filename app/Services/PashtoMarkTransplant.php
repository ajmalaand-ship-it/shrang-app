<?php

namespace App\Services;

final class PashtoMarkTransplant
{
    public static function recover(string $original, string $candidate): ?string
    {
        if (PashtoLongSong::additions($original, $candidate) !== null) {
            return $candidate;
        }

        $source = self::letters($original);
        $marked = self::letters($candidate);
        $largest = max(count($source), count($marked));
        // Bound the diff and decline gross edits before allocating its rows.
        if (! $largest || $largest > 1200 || min(count($source), count($marked)) * 10 < $largest * 9) {
            return null;
        }

        $matches = self::align(array_column($source, 'letter'), array_column($marked, 'letter'));
        if (count($matches) * 10 < $largest * 9) {
            return null;
        }

        $output = mb_str_split($original);
        foreach ($matches as [$left, $right]) {
            $originalLetter = $source[$left];
            // Keep the author's pronunciation choices for any already marked letter.
            if (! $originalLetter['has_marks'] && PashtoLongSong::isLetter($originalLetter['letter'])) {
                $output[$originalLetter['offset']] .= implode('', array_unique($marked[$right]['marks']));
            }
        }
        $text = implode('', $output);

        return PashtoLongSong::additions($original, $text) !== null ? $text : null;
    }

    private static function letters(string $text): array
    {
        $letters = [];
        $index = null;
        foreach (mb_str_split($text) as $offset => $character) {
            if (preg_match('/\p{L}/u', $character)) {
                $index = count($letters);
                $letters[] = ['letter' => $character, 'offset' => $offset, 'has_marks' => false, 'marks' => []];
            } elseif (preg_match('/\\p{M}/u', $character)) {
                if ($index !== null) {
                    $letters[$index]['has_marks'] = true;
                    if (preg_match(PashtoLongSong::MARKS, $character)) {
                        $letters[$index]['marks'][] = $character;
                    }
                }
            } else {
                $index = null;
            }
        }

        return $letters;
    }

    /** Longest common subsequence of exactly equal letters, with one byte per backtrack cell. */
    private static function align(array $source, array $marked): array
    {
        $columns = count($marked);
        $previous = array_fill(0, $columns + 1, 0);
        $directions = [];
        foreach ($source as $letter) {
            $current = [0];
            $path = '';
            foreach ($marked as $j => $other) {
                if ($letter === $other) {
                    $current[] = $previous[$j] + 1;
                    $path .= 'M';
                } elseif ($previous[$j + 1] >= $current[$j]) {
                    $current[] = $previous[$j + 1];
                    $path .= 'U';
                } else {
                    $current[] = $current[$j];
                    $path .= 'L';
                }
            }
            $directions[] = $path;
            $previous = $current;
        }
        $matches = [];
        $i = count($source) - 1;
        $j = $columns - 1;
        while ($i >= 0 && $j >= 0) {
            switch ($directions[$i][$j]) {
                case 'M':
                    $matches[] = [$i--, $j--];
                    break;
                case 'U':
                    $i--;
                    break;
                case 'L':
                    $j--;
                    break;
            }
        }

        return $matches;
    }
}
