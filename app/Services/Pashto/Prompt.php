<?php

namespace App\Services\Pashto;

use App\Services\PromptService;
use App\Services\SongVoices;

final class Prompt
{
    private const ARRANGEMENTS = [
        'slow_ghazal' => ['Harmonium, tabla and soft rubab; slow to medium. One expressive ornamented voice, a continuous melodic identity and a gentle rise and fall.', 'Gentle fade.'],
        'tappa' => ['Rubab and tabla or mangay; medium beat. High open village singing, short then long lines in pairs, gathering momentum.', 'Open freely with rubab and voice for about 8 seconds. Short rubab phrases between groups. Close on the first tappa.'],
        'charbeta' => ['Rhythmic rubab and tabla; fast strong pulse. Near-spoken rhythmic singing gains force.', 'Four-bar intro, short percussion breaks between stanzas. Close with the doubled refrain and a firm stop without fading.'],
        'badala' => ['Harmonium and light tabla; medium tempo. Clear storyteller singing builds a narrative arc.', 'Harmonium opening, brief interludes, return to the first stanza and fade.'],
        'attan_wedding' => ['Dhol and surnai; accelerating dance pulse. Chant in increasingly urgent phrases with group responses where the selected voice permits.', 'Build for about 10 seconds at the opening, a single central dhol solo, then a fast hard drum stop.'],
        'wedding_song' => ['Daira or dholak and handclaps; buoyant medium-fast Neemakai. Joyful lead calls and increasingly lively group replies within the selected voice setting.', 'Open with drums and claps and end on the group refrain.'],
        'pashto_folk' => ['Rubab, mangay and tabla; moderate lilting beat. Raw natural village singing lifts into the refrain.', 'Rubab opening and brief rubab interludes. End on the refrain.'],
        'rubab_tabla' => ['Rubab and tabla; medium tempo. Clear lyrical singing with growing instrumental interplay.', 'Open with rubab alone, bring in tabla, feature a central instrumental duet, then finish with refrain and brief rubab tail.'],
        'modern_emotional' => ['Beat, keyboard and rubab hook; upbeat modern Pashto pop. Clean catchy vocals build to a bright peak.', 'Open on beat and keys with the rubab hook. Instrumental bridge to final refrain.'],
        'sufi_kalam' => ['Harmonium; slow devotional singing. Build tempo and intensity gradually before settling back.', 'Open slowly on harmonium. Follow the written line pairs without extra repeats. End slowly and calmly.'],
        'lullaby' => ['Very light rubab, no drums. Very slow soft intimate singing, gently rocking and settling.', 'Return softly to the opening line and fade slowly.'],
        'sad_migration' => ['Sparse rubab and sarinda; slow plaintive singing with long held vowels. Swell slightly into the refrain then recede.', 'Finish quietly.'],
        'romantic' => ['Rubab, tabla and light strings; medium tempo. Warm lyrical singing blooms into the refrain.', 'Resolve tenderly.'],
        'patriotic' => ['Steady strong drum and rubab; measured marching tempo. Proud full singing expands to group refrains where the voice choice permits.', 'Finish firmly.'],
    ];

    public static function arrangement(string $style, int $seconds, bool $authored): string
    {
        [$sound, $shape] = self::ARRANGEMENTS[$style] ?? self::ARRANGEMENTS['pashto_folk'];
        $ending = match ($seconds) {
            30 => 'Intro at most 3 seconds. Sing from the start in sequence without breaks. Cut only from the end.',
            60 => 'Intro at most 5 seconds. Sing from the start in order. Cut only from the end. Outro at most 3 seconds. '
                .(in_array($style, ['attan_wedding', 'charbeta'], true) ? 'At most one brief drum break.' : 'No breaks.'),
            default => ($authored ? '' : $shape).' Outro at most 8 seconds, no long empty ending.',
        };

        $order = $style === 'slow_ghazal' && $seconds === 180 && ! $authored ? '' : ' Follow the supplied sections in order.';

        return $sound.' '.$ending.$order.' A refrain is repeated poetry, never new lyrics. Do not sing section labels.';
    }

    public static function build(string $lyrics, int $seconds, string $style, ?string $voice, ?string $intro = null, string $creativeDirection = '', bool $ghazal = false, ?string $styleKey = null, bool $authored = false): string
    {
        $style = preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+|\b(?:Hindi|Arabic|Urdu|Persian)\b/iu', ' ', $style);
        $style = trim($style ?? '');
        $direction = "Create a song of about {$seconds} seconds in the musical tradition of the Pashto region."
            .' Music style: '.($style !== '' ? $style : 'traditional Pashto folk, rubab, tabla').'.';
        if ($styleKey !== null) {
            $direction .= ' '.self::arrangement($styleKey, $seconds, $authored);
            if ($seconds !== 180 || ! $ghazal || $authored) {
                $intro = "Use the full {$seconds} seconds.".($seconds === 180 ? '' : ' Start singing the first line within the specified intro limit.');
            }
        }
        $voice = SongVoices::normalize($voice);
        $direction .= match ($voice) {
            'male' => ' Use one male singer only.',
            'female' => ' Use one female singer only.',
            default => isset(SongVoices::PROMPTS[$voice]) ? ' '.SongVoices::PROMPTS[$voice] : '',
        };
        $direction .= ' Use native Pashto singing with clear Pashto diction.';
        if ($styleKey !== null) {
            $direction .= ' Sing only the supplied words exactly as marked in the given order. Never invent lyrics or add unrequested repeats.';
            if ($ghazal && $seconds === 180 && ! $authored) {
                $direction .= ' The optional closing couplet below is the only exception.';
            }
        } elseif ($ghazal && $seconds === 180) {
            $direction .= ' Sing the supplied Pashto words exactly as marked. Leave section labels unsung.';
        } else {
            $direction .=' Sing the lyrics exactly as written, word for word, in the given order.'
                .' Follow the written sections. Use only instrumental playing for the intro, breaks and outro when present.'
                .' Only sing the supplied words.';
        }

        $introLine = $intro === null ? '' : $intro."\n";

        return $direction."\n\n".PromptService::creativeDirectionLine($creativeDirection).$introLine."Lyrics:\n".$lyrics;
    }
}
