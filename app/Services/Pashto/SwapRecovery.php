<?php

namespace App\Services\Pashto;

final class SwapRecovery
{
    public static function recover(string $original, string $sent, bool $reordered = false): array
    {
        $sourceLines = self::lines(Clean::apply($original));
        $sentLines = self::lines(Marks::normaliseZwarakai(Clean::withoutTatweel($sent)));
        // Historical custom replacements are directional. Never infer a swap from an arbitrary mismatch.
        $swaps = ['ږ' => ['گ'], 'ټ' => ['ٹ'], 'ګ' => ['گ']];
        foreach (SingingLetters::DEFAULTS as $row) {
            $swaps[$row['letter']] = [...($swaps[$row['letter']] ?? []), $row['eastern'], $row['kandahari']];
        }

        $recovered = [];
        $unaligned = $reordered && count($sourceLines) !== count($sentLines);
        foreach ($sentLines as $index => $sentWords) {
            if ($unaligned) {
                // Long songs can repeat or move the chorus. Accept only an unambiguous recovery.
                $matches = [];
                foreach ($sourceLines as $sourceWords) {
                    $line = self::recoverLine($sourceWords, $sentWords, $swaps);
                    if ($line !== null) {
                        $matches[$line] = true;
                    }
                }
                $line = count($matches) === 1 ? array_key_first($matches) : null;
            } else {
                $line = self::recoverLine($sourceLines[$index] ?? [], $sentWords, $swaps);
            }
            if ($line !== null) {
                $recovered[] = $line;
            }
        }

        return [
            'text' => implode("\n", $recovered),
            'lines_used' => count($recovered),
            'lines_skipped' => max(count($sourceLines), count($sentLines)) - count($recovered),
        ];
    }

    private static function lines(string $text): array
    {
        $text = preg_replace('/\[(?:intro|verse|chorus|bridge|instrumental(?:\h+break)?|outro)(?:\h+\d+)?\]/iu', ' ', $text);

        return array_values(array_filter(array_map(WordDictionary::words(...), preg_split('/\R/u', $text))));
    }

    private static function recoverLine(array $sourceWords, array $sentWords, array $swaps): ?string
    {
        if (count($sourceWords) !== count($sentWords)) {
            return null;
        }

        $words = [];
        foreach ($sourceWords as $index => $original) {
            $source = self::clusters($original);
            $sent = self::clusters($sentWords[$index]);
            if (count($source) !== count($sent)) {
                return null;
            }

            $word = '';
            foreach ($source as $position => $cluster) {
                $letter = mb_substr($cluster, 0, 1);
                $sentLetter = mb_substr($sent[$position], 0, 1);
                $zwarakai = $letter === 'ه' && $sentLetter === 'ۀ' && $position === array_key_last($source);
                if ($letter !== $sentLetter && ! $zwarakai && ! in_array($sentLetter, $swaps[$letter] ?? [], true)) {
                    return null;
                }

                $word .= ($zwarakai ? 'ۀ' : $letter).mb_substr($sent[$position], 1);
            }
            $words[] = $word;
        }

        return implode(' ', $words);
    }

    private static function clusters(string $word): array
    {
        preg_match_all('/\p{L}\p{M}*|[\x{200C}\x{200D}]/u', $word, $matches);

        return $matches[0];
    }
}
