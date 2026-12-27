<?php

namespace App\Services\Pashto;

use App\Services\PromptService;
use App\Services\SongVoices;

final class Prompt
{
    private const ARRANGEMENTS = [
        'slow_ghazal' => ['Harmonium, tabla and soft rubab; slow to medium. One expressive ornamented voice, a continuous melodic identity and a gentle rise and fall.', 'Gentle fade.'],
        'tappa' => ['Rubab and mangay with light tabla and a medium beat. Sing each line exactly once. Never repeat the first line or any line.', ''],
        'charbeta' => ['Rhythmic rubab and tabla; fast strong pulse. Near-spoken rhythmic singing gains force.', 'Four-bar intro, short percussion breaks between stanzas. Close with the doubled refrain and a firm stop without fading.'],
        'badala' => ['Harmonium and light tabla; medium tempo. Clear storyteller singing builds a narrative arc.', 'Harmonium opening, brief interludes, return to the first stanza and fade.'],
        'attan_wedding' => ['Traditional Pashtun attan: dhol plays the attan rhythm, harmonium plays the melody, clapping; starts at a slow dance pace and speeds up in clear stages; circle-dance energy. No surnai, no shehnai, no wind instruments.', 'Build for about 10 seconds at the opening, a single central dhol solo, then a fast hard drum stop.'],
        'wedding_song' => ['Daira or dholak and handclaps; buoyant medium-fast Neemakai. Joyful lead calls and increasingly lively group replies within the selected voice setting.', 'Open with drums and claps and end on the group refrain.'],
        'pashto_folk' => ['Rubab, mangay and tabla; moderate lilting beat. Raw natural village singing lifts into the refrain.', 'Rubab opening and brief rubab interludes. End on the refrain.'],
        'rubab_tabla' => ['Rubab and tabla; medium tempo. Clear lyrical singing with growing instrumental interplay.', 'Open with rubab alone, bring in tabla, feature a central instrumental duet, then finish with refrain and brief rubab tail.'],
        'modern_emotional' => [SongShape::CHORUS['modern_emotional'], 'Instrumental bridge to final refrain.'],
        'sufi_kalam' => ['Begin with a short, free vocal alaap: the lead voice sings a soft "aaa" for a few seconds, without words, before the first line.', ''],
        'lullaby' => ['Very light rubab, no drums. Very slow soft intimate singing, gently rocking and settling.', 'Return softly to the opening line and fade slowly.'],
        'sad_migration' => ['Sparse rubab and sarinda; slow plaintive singing with long held vowels. Swell slightly into the refrain then recede.', 'Finish quietly.'],
        'romantic' => ['Rubab, tabla and light strings; medium tempo. Warm lyrical singing blooms into the refrain.', 'Resolve tenderly.'],
        'patriotic' => ['Steady strong drum and rubab; measured marching tempo. Proud full singing expands to group refrains where the voice choice permits.', 'Finish firmly.'],
    ];

    public static function backing(string $style): string
    {
        return $style === 'sufi_kalam' ? '' : (self::ARRANGEMENTS[$style][0] ?? '');
    }

    public const POP_FOUR = 'Polished modern Pashto pop song, about 100 BPM, in A minor. Warm, expressive lead vocal, close and clear at the front of the mix, with soft harmonies in the chorus. Tight kick and snare, round bass guitar, clean electric guitar and soft pads. Short rubab phrases only between sung lines. Sparse, intimate verses and a wide, full chorus. Modern studio production, clean and balanced radio-ready mix, crisp highs.';

    public static function modernDirection(string $form): string
    {
        return "Modern Pashto {$form} — a contemporary, polished production that keeps the poetry at the centre. Emotional and melodic, with a calm groove, warm instruments (piano, acoustic guitar, soft strings, light percussion) and a gentle Pashto melodic touch. Not a dance or party song. Arrange the music freely.";
    }

    public static function arrangement(string $style, int $seconds, bool $authored, string $lyrics = ''): string
    {
        if ($seconds === 180 && in_array($style, ['slow_ghazal', 'fast_ghazal'], true)) {
            $sound = self::ARRANGEMENTS['slow_ghazal'][0];

            return $style === 'fast_ghazal' ? str_replace('; slow to medium', '', $sound) : $sound;
        }
        if ($style === 'modern_ghazal') {
            return self::modernDirection('ghazal').' Keep each couplet together. Leave the labels unsung.';
        }
        if ($style === 'modern_tappa') {
            return self::modernDirection('tappa').' Sing the short line then the long line exactly once. Never mix lines between tappas. '
                .'Sing each line as one connected phrase, smooth and flowing, not word by word; let the melody carry the whole line. Leave the labels unsung.';
        }
        [$sound, $shape] = self::ARRANGEMENTS[$style] ?? self::ARRANGEMENTS['pashto_folk'];
        if ($style === 'tappa') {
            return $sound.' Each tappa is a separate complete poem; never repeat or mix lines between tappas. '
                .'Sing the short line then the long line exactly once. No refrain. Follow the labels in order without singing them. '
                .'Sing each line as one connected phrase, smooth and flowing, not word by word; let the melody carry the whole line. '
                .'Brief vocal call, first tappa starts within the first 8 seconds. '
                .'Open [Intro] with a short vocal call "aaay" of about 3 seconds. '
                .'At each [Instrumental] play a short rubab and mangay phrase for about 4 seconds. '
                .'Finish the last tappa completely before the outro; never stop mid-tappa. '
                .'End [Outro] with a short rubab phrase of at most 5 seconds.';
        }
        if ($style === 'sufi_kalam' && $seconds === 180 && SongShape::hasDoubledLines($lyrics)) {
            $sound .= ' Each line is sung twice, as written.';
        }
        $ending = match ($seconds) {
            30 => 'Intro at most 3 seconds. Sing from the start in sequence without breaks. Cut only from the end.',
            60 => 'Intro at most 5 seconds. Sing from the start in order. Cut only from the end. Outro at most 3 seconds. '
                .(in_array($style, ['attan_wedding', 'charbeta'], true) ? 'At most one brief drum break.' : 'No breaks.'),
            default => ($authored ? '' : $shape).' Outro at most 8 seconds, no long empty ending.',
        };

        return $sound.' '.$ending.' Follow the supplied sections in order. A refrain is repeated poetry, never new lyrics. Do not sing section labels.';
    }

    public static function build(string $lyrics, int $seconds, string $style, ?string $voice, ?string $intro = null, string $creativeDirection = '', bool $ghazal = false, ?string $styleKey = null, bool $authored = false): string
    {
        if ($styleKey === 'recitation') {
            return self::withLyrics($style, $lyrics, $creativeDirection);
        }
        $style = preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+|\b(?:Hindi|Arabic|Urdu|Persian)\b/iu', ' ', $style);
        $style = trim($style ?? '');
        if ($styleKey === 'sufi_kalam') {
            $style = 'Sufi Kalam — spiritual, devotional Sufi music with a soulful, uplifting feel. Arrange the music freely';
        }
        $direction = "Create a song of about {$seconds} seconds in the musical tradition of the Pashto region."
            .' Music style: '.($style !== '' ? $style : 'traditional Pashto folk, rubab, tabla').'.';
        if (isset(SongShape::CHORUS[$styleKey])) {
            $direction = "Create a song of about {$seconds} seconds. ".SongShape::CHORUS[$styleKey].' Follow every supplied section in order. Repeat the same melody for each chorus. Leave labels unsung.';
            if ($styleKey !== 'modern_ghazal' && trim($creativeDirection) !== '') {
                $direction .= ' Where the creative direction differs, follow it for instruments, tempo, mood and voice.';
            }
            $intro = "Use the full {$seconds} seconds, with no long empty ending.";
        } elseif ($styleKey !== null) {
            $direction .= ' '.(SongShape::isChaharpareh($styleKey)
                ? PromptService::chaharparehDirection($styleKey, $seconds, $voice)
                : self::arrangement($styleKey, $seconds, $authored, $lyrics));
            if (in_array($styleKey, ['modern_ghazal', 'modern_tappa', 'modern_chaharpareh'], true)) {
                $intro = "Use the full {$seconds} seconds, with no long empty ending.";
            } elseif (SongShape::isChaharpareh($styleKey)) {
                $intro = null;
            } elseif (SongShape::isTappa($styleKey)) {
                $intro = "Use the full {$seconds} seconds.";
            } elseif ($seconds !== 180 || ! $ghazal) {
                $intro = "Use the full {$seconds} seconds.".($seconds === 180 ? '' : ' Start singing the first line within the specified intro limit.');
            }
            if ($styleKey === 'modern_ghazal') {
                $intro .= ' '.PromptService::GHAZAL_OPENING;
            }
            if (SongShape::isTappa($styleKey) && str_contains($lyrics, '[Call]')) {
                $intro .= ' Sing the supplied middle [Call] once, just before the next tappa.';
            }
        }
        $voice = SongVoices::normalize($voice);
        $direction .= match (true) {
            SongShape::isChaharpareh($styleKey) && in_array($voice, ['duet', 'choir'], true) => '',
            $styleKey === 'tappa' && in_array($voice, ['duet', 'choir'], true) => ' One male and one female singer alternate whole tappas. Odd tappas voice 1, even tappas voice 2. Never split a tappa between singers.',
            $voice === 'male' => ' Use one male singer only.',
            $voice === 'female' => ' Use one female singer only.',
            default => isset(SongVoices::PROMPTS[$voice]) ? ' '.SongVoices::PROMPTS[$voice] : '',
        };
        $direction .= ' Use native Pashto singing with clear Pashto diction.';
        if ($styleKey !== null) {
            $direction .= ' Sing only the supplied words exactly as marked in the given order. Never invent lyrics or add unrequested repeats.';
        } elseif ($ghazal && $seconds === 180) {
            $direction .= ' Sing the supplied Pashto words exactly as marked. Leave section labels unsung.';
        } else {
            $direction .=' Sing the lyrics exactly as written, word for word, in the given order.'
                .' Follow the written sections. Use only instrumental playing for the intro, breaks and outro when present.'
                .' Only sing the supplied words.';
        }

        return self::withLyrics($direction, $lyrics, $creativeDirection, $intro);
    }

    public static function withLyrics(string $direction, string $lyrics, string $creativeDirection, ?string $intro = null): string
    {
        $introLine = $intro === null ? '' : $intro."\n";

        return $direction."\n\n".PromptService::creativeDirectionLine($creativeDirection).$introLine."Lyrics:\n".$lyrics;
    }
}
