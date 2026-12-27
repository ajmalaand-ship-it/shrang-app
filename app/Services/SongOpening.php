<?php

namespace App\Services;

final class SongOpening
{
    public static function direction(int $seconds): string
    {
        if ($seconds === 0) {
            return 'Start the voice at the first moment. No music or silence before the voice.';
        }

        $unit = $seconds === 1 ? 'second' : 'seconds';

        return "Play music alone for exactly $seconds $unit, then start the voice immediately. No opening silence.";
    }

    /** Edit generated directions and section labels only. Leave sung words and closing timings intact. */
    public static function apply(string $prompt, string $lyrics, ?int $seconds): array
    {
        if ($seconds === null || ! str_contains($prompt, "Lyrics:\n")) {
            return [$prompt, $lyrics];
        }

        [$music, $body] = explode("Lyrics:\n", $prompt, 2);
        $cleanLabels = static function (string $text) use ($seconds): string {
            $text = preg_replace('/^\h*\[Intro - short vocal alaap/mu', '[Vocal alaap - short vocal alaap', $text);
            $text = preg_replace('/^\h*\[Intro\]\h*(?:\R+|$)/mu', '', $text);

            return ($seconds ? "[Intro]\n\n" : '').$text;
        };
        // A content retry can carry a previous opening direction.
        $music = preg_replace('/^(?:Start the voice at the first moment\. No music or silence before the voice\.|Play music alone for exactly \d+ seconds?, then start the voice immediately\. No opening silence\.)\R?/m', '', $music);
        $music = strtr($music, [
            PromptService::GHAZAL_OPENING => 'The first voice is a short vocal alaap.',
            'Begin with a short, free vocal alaap:' => 'The first voice is a short, free vocal alaap:',
            'Brief vocal call, first tappa starts within the first 8 seconds.' => 'The first tappa follows the vocal call.',
            'Open [Intro] with a short vocal call' => 'The first voice is a short vocal call',
            'Start [Intro] with about 5 seconds of instrumental music.' => '',
            'Start singing the first line within the specified intro limit.' => '',
            'The lead singer starts the first line within the first 5 seconds.' => '',
            'Start singing the first line within the first 2–3 seconds.' => '',
            'No instrumental intro, breaks or outro.' => 'No instrumental breaks or outro.',
            'Sing from the start in sequence' => 'Sing in sequence',
            'Sing from the start in order' => 'Sing in order',
            'for the intro, breaks and outro' => 'for breaks and outro',
            'Four-bar intro, short percussion' => 'Short percussion',
            'Harmonium opening, brief interludes' => 'Brief harmonium interludes',
            'Rubab opening and brief rubab interludes.' => 'Brief rubab interludes.',
            'Open with drums and claps and end' => 'Use drums and claps and end',
            'Open with rubab alone, bring in tabla, feature' => 'Feature',
            'Open on beat and keys with the rubab hook.' => 'Use beat and keys with the rubab hook.',
            'with intro, verses' => 'with verses',
        ]);
        $music = preg_replace('/\bIntro at most \d+ seconds\.|\b(?:Start singing|Start the voice|Vocals start)[^.\n]*?within (?:the first )?(?:6|six) seconds\./iu', '', $music);
        $body = preg_replace('/^Target duration: (.*)with intro, verses/m', 'Target duration: $1with verses', $body);
        $prefix = rtrim($music)."\n".self::direction($seconds)."\nLyrics:\n";

        return [$prefix.$cleanLabels($body), $cleanLabels($lyrics)];
    }
}
