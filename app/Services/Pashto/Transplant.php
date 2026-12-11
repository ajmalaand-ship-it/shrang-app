<?php

namespace App\Services\Pashto;

final class Transplant
{
    public static function recover(string $original, string $candidate, bool $strict = false): ?string
    {
        if (! $strict) {
            $original = Marks::normaliseZwarakai($original);
            $candidate = Marks::normaliseZwarakai($candidate);
        }
        if (Marks::additions($original, $candidate, strict: $strict) !== null) {
            return $candidate;
        }

        $source = self::letters($original, $strict);
        $marked = self::letters($candidate, $strict);
        $largest = max(count($source), count($marked));
        // Bound the diff and decline gross edits before allocating its rows.
        if (! $largest || $largest > 1200 || min(count($source), count($marked)) * 10 < $largest * 9) {
            return null;
        }

        $matches = self::align(array_column($source, 'alignment_letter'), array_column($marked, 'alignment_letter'));
        if (count($matches) * 10 < $largest * 9) {
            return null;
        }

        $output = mb_str_split($original);
        foreach ($matches as [$left, $right]) {
            $originalLetter = $source[$left];
            if (! $strict && $originalLetter['letter'] === 'ه' && $originalLetter['final']
                && $marked[$right]['letter'] === 'ۀ' && $marked[$right]['final']) {
                $output[$originalLetter['offset']] = 'ۀ';
            }
            // Keep the author's pronunciation choices for any already marked letter.
            if (! $originalLetter['has_marks'] && Marks::isLetter($originalLetter['letter'])) {
                $output[$originalLetter['offset']] .= implode('', array_unique($marked[$right]['marks']));
            }
        }
        $text = implode('', $output);

        return Marks::additions($original, $text, strict: $strict) !== null ? $text : null;
    }

    private static function letters(string $text, bool $strict): array
    {
        $letters = [];
        $index = null;
        $characters = mb_str_split($text);
        foreach ($characters as $offset => $character) {
            if (preg_match('/\p{L}/u', $character)) {
                $index = count($letters);
                $final = in_array($character, ['ه', 'ۀ'], true) && Marks::isWordEnding($characters, $offset);
                $letters[] = [
                    'letter' => $character, 'alignment_letter' => ! $strict && $final ? 'ه' : $character,
                    'final' => $final, 'offset' => $offset, 'has_marks' => false, 'marks' => [],
                ];
            } elseif (preg_match('/\\p{M}/u', $character)) {
                if ($index !== null) {
                    $letters[$index]['has_marks'] = true;
                    if (preg_match(Marks::MARKS, $character)) {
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
