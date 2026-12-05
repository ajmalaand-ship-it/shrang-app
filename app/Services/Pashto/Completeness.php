<?php

namespace App\Services\Pashto;

final class Completeness
{
    /** Compare validated candidates against the same eligible positions in the source. */
    public static function measure(string $source, string $candidate): array
    {
        preg_match_all('/\p{L}\p{M}*|[^\p{L}]/u', Marks::normaliseZwarakai($source), $original);
        preg_match_all('/\p{L}\p{M}*|[^\p{L}]/u', Marks::normaliseZwarakai($candidate), $marked);
        $eligible = $vocalized = 0;
        $letters = $original[0];
        foreach ($letters as $index => $cluster) {
            $letter = mb_substr($cluster, 0, 1);
            if (! Marks::isLetter($letter)) {
                continue;
            }

            $hasAuthorMark = self::hasVowelOrJazm($cluster);
            $initial = ! Marks::isLetter(mb_substr($letters[$index - 1] ?? '', 0, 1));
            $final = ! Marks::isLetter(mb_substr($letters[$index + 1] ?? '', 0, 1));
            // Count initial w/y as consonants. Medial unmarked w/y may be
            // long vowels; an author's short vowel or jazm makes them eligible.
            if (in_array($letter, ['ا', 'ې', 'ۍ', 'ۀ'], true)
                || (! $initial && ! $hasAuthorMark && in_array($letter, ['و', 'ی'], true))
                || ($final && ! $initial && ! $hasAuthorMark)) {
                continue;
            }

            $eligible++;
            $next = $index + 1;
            while (in_array($marked[0][$next] ?? '', ["\u{200C}", "\u{200D}"], true)) {
                $next++;
            }
            $hasZwarakai = str_starts_with($marked[0][$next] ?? '', 'ۀ') && Marks::isWordEnding($marked[0], $next);
            if ($hasZwarakai || self::hasVowelOrJazm($marked[0][$index] ?? '')) {
                $vocalized++;
            }
        }

        return self::summarize($vocalized, $eligible);
    }

    public static function withDictionary(string $source, string $candidate, array $dictionary): array
    {
        $score = self::measure($source, $candidate);
        if ($dictionary === []) {
            return $score;
        }

        $originalWords = WordDictionary::words($source);
        foreach (WordDictionary::words($candidate) as $index => $word) {
            if (isset($dictionary[WordDictionary::key($word)], $originalWords[$index])) {
                $wordScore = self::measure($originalWords[$index], $word);
                $score['vocalized_letters'] += $wordScore['eligible_letters'] - $wordScore['vocalized_letters'];
            }
        }

        return self::summarize($score['vocalized_letters'], $score['eligible_letters']);
    }

    public static function summarize(int $vocalized, int $eligible): array
    {
        return [
            'vocalized_letters' => $vocalized,
            'eligible_letters' => $eligible,
            'completeness' => $eligible ? round($vocalized * 100 / $eligible, 1) : null,
        ];
    }

    private static function hasVowelOrJazm(string $cluster): bool
    {
        // Shadda indicates doubling. It does not by itself choose a vowel.
        return preg_match('/[\x{064E}-\x{0650}\x{0652}]/u', $cluster) === 1;
    }
}
