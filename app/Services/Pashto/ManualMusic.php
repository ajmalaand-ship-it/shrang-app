<?php

namespace App\Services\Pashto;

use App\Services\PromptService;

final class ManualMusic
{
    public const TEXT = [
        'rubab_tabla' => 'Traditional Pashto folk song with only rubab and tabla. The rubab opens alone, then the tabla joins in a warm Pashtun folk groove. The rubab answers the singer, with one rubab and tabla solo in the middle. The poem decides how slow or lively it is. Sing only the written lines. End soon after the last line.',
        'modern_chaharpareh' => 'Soft modern Pashto song. Rubab with piano or harmonium, light strings and very soft tabla, warm and calm. Close, gentle singing with few ornaments. The feeling comes from the poem. Sing only the written lines. End soon after the last line.',
        'attan_wedding' => 'Traditional Pashtun attan, the circle dance. Dhol plays the attan rhythm and harmonium plays the melody, with hand claps. It starts steady and proud, gets faster in clear stages, has one dhol solo, and ends with a strong final stop. Only dhol, harmonium and hand claps, no surnai and no other wind instruments. Sing only the written lines.',
        'wedding_song' => 'Joyful Pashto wedding song. Daira, dhol, harmonium and rubab with hand claps, in a bouncing wedding dance rhythm. Happy, open singing, and the guests clap along. Sing only the written lines. End soon after the last line.',
        'patriotic' => 'Proud Pashto song for the homeland. Dhol and rubab with harmonium, in a firm, steady beat. Open, strong singing from the heart. It begins calm and grows to a powerful last verse. Sing only the written lines. End soon after the last line.',
    ];

    public static function request(string $style, int $seconds, array $pick, string $sound, string $lyrics): string
    {
        $lead = $pick['lead'];
        $singer = SoloVoice::classical($lead, $pick['colour'] ?? 0);
        $music = self::TEXT[$style] ?? self::backing(
            self::tappas($style, $seconds, $lyrics, $lead),
            isset($pick['constraints']['instruments']) ? '' : Performance::BANDS[$pick['band']][3]
        );
        if (!SongShape::isTappa($style)) {
            $music .= ' Follow the section labels without singing them.';
        }
        if (isset($pick['constraints']['artist'])) {
            $sound = Performance::safeFeatures($sound);
        }
        $request = PromptService::creativeDirectionLine($sound);
        if ($request !== '') {
            $music .= ' Where the creative direction differs, follow it for instruments, tempo, mood and voice.';
        }

        return "$singer\n$music About $seconds seconds.\n".$request."Lyrics:\n".$lyrics;
    }

    private static function backing(string $music, string $instruments): string
    {
        // Keep the Folk and Modern instrument rotation selected by Performance.
        return strtr($music, [
            'Rubab and mangay with light tabla and a medium beat.' => ($instruments
                ? 'Under the singing, feature '.$instruments.'.'
                : 'Use the requested accompaniment under the singing.').' Keep a medium beat.',
            'warm instruments (piano, acoustic guitar, soft strings, light percussion)' => 'warm '.($instruments ?: 'requested instruments'),
        ]);
    }

    private static function tappas(string $style, int $seconds, string $lyrics, string $lead): string
    {
        $music = Prompt::arrangement($style, $seconds, false);
        // The existing short/long and complete-poem rules already say this.
        $music = str_replace(' Sing each line exactly once. Never repeat the first line or any line.', '', $music);
        if ($style === 'modern_tappa') {
            $music .= ' No refrain.';
        }
        if ($lead === 'duet') {
            $music .= ' One male and one female singer alternate whole tappas. Odd tappas voice 1, even tappas voice 2. Never split a tappa between singers.';
        }
        if (str_contains($lyrics, '[Call]')) {
            $music .= ' Sing the supplied middle [Call] once, just before the next tappa.';
        }

        return $music.' Sing only the supplied words exactly as marked in the given order. Never invent lyrics or add unrequested repeats.';
    }
}
