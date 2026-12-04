<?php

namespace App\Services;

final class PashtoMarkCompleteness
{
    /** Compare validated candidates against the same eligible positions in the source. */
    public static function measure(string $source, string $candidate): array
    {
        preg_match_all('/\p{L}\p{M}*|[^\p{L}]/u', $source, $original);
        preg_match_all('/\p{L}\p{M}*|[^\p{L}]/u', $candidate, $marked);
        $eligible = $vocalized = 0;
        $letters = $original[0];
        foreach ($letters as $index => $cluster) {
            $letter = mb_substr($cluster, 0, 1);
            if (! PashtoLongSong::isLetter($letter)) {
                continue;
            }

            $hasAuthorMark = self::hasVowelOrJazm($cluster);
            $initial = ! PashtoLongSong::isLetter(mb_substr($letters[$index - 1] ?? '', 0, 1));
            $final = ! PashtoLongSong::isLetter(mb_substr($letters[$index + 1] ?? '', 0, 1));
            // Count initial w/y as consonants. Medial unmarked w/y may be
            // long vowels; an author's short vowel or jazm makes them eligible.
            if (in_array($letter, ['ا', 'ې', 'ۍ'], true)
                || (! $initial && ! $hasAuthorMark && in_array($letter, ['و', 'ی'], true))
                || ($final && ! $initial && ! $hasAuthorMark)) {
                continue;
            }

            $eligible++;
            if (self::hasVowelOrJazm($marked[0][$index] ?? '')) {
                $vocalized++;
            }
        }

        return self::summarize($vocalized, $eligible);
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
