<?php

namespace App\Services\Pashto;

final class SoloVoice
{
    // Preserve the indexes of saved performances, including two older profiles per gender.
    private const PROFILES = [
        'male' => [
            ['38, a bass-baritone with dark, resonant chest tone', 'Anchor the melody low with slow consonant attacks and a narrow vibrato on long notes, recorded at arm’s length with warm room reflections', 'deep bass-baritone'],
            ['21, a high tenor with a bright, ringing edge', 'Bounce lightly between syllables with quick upward scoops and a clean head register, recorded up close in crisp stereo pop production', 'bright young tenor'],
            ['35, a middle baritone with a dry, gravelly rasp', 'Lean into the beat with clipped attacks and short bluesy bends, recorded close through a warm saturated microphone', 'rough baritone'],
            ['27, a light tenor with an airy, almost whispered edge', 'Sing gently behind the beat with soft connected vowels and minimal ornament, recorded inches from a dry studio microphone', 'soft close tenor'],
            ['32, a full ringing high baritone', 'Project long open vowels with measured vibrato, recorded at medium distance in a live room', 'powerful baritone'],
            ['48, a rounded low baritone', 'Tell the story with conversational timing and small falling slides, recorded close in a quiet room', 'mature baritone'],
        ],
        'female' => [
            ['26, a soft mezzo-soprano with an airy, translucent tone', 'Float the phrases in a near whisper with tiny breath releases and straight sustained notes, recorded very close on a dry studio microphone', 'soft close mezzo'],
            ['23, a high soprano with a clear, glassy head tone', 'Lift each phrase with nimble upward turns and a fine shimmering vibrato, recorded at medium distance with a bright studio sheen', 'clear high soprano'],
            ['34, a low contralto with a warm, velvety chest tone', 'Settle into the lower register with unhurried legato and a small downward slide at phrase endings, recorded close on a mellow ribbon microphone', 'warm low contralto'],
            ['31, a powerful mezzo with a brassy, full-bodied belt', 'Drive the melody with firm attacks and broad vibrato on held notes, recorded a step back in a spacious live room', 'strong belting mezzo'],
            ['22, a bright light mezzo', 'Use agile syncopation with little flicks upwards, close and crisp in a modern studio mix', 'young pop mezzo'],
            ['45, a rich dark alto', 'Shape sustained emotional phrases with restrained vibrato, close and clear in a warm studio recording', 'mature alto'],
        ],
    ];

    public static function classical(string $lead, int $colour): string
    {
        $voices = [
            'male' => ['late thirties with a deep, warm voice', 'early twenties with a bright, clear voice',
                'mid-thirties with a warm, rough voice', 'late twenties with a soft, airy voice',
                'early thirties with a strong, ringing voice', 'late forties with a rich, mellow voice'],
            'female' => ['mid-twenties with a light, airy voice', 'early twenties with a high, clear voice',
                'mid-thirties with a warm, low voice', 'early thirties with a strong, full voice',
                'early twenties with a bright, youthful voice', 'mid-forties with a rich, dark voice'],
        ];
        $tone = $voices[$lead][$colour] ?? $voices[$lead][0] ?? '';
        return match ($lead) {
            'male' => "A man in his $tone.",
            'female' => "A woman in her $tone.",
            'duet' => 'A man and a woman sing together.',
            'choir' => 'A choir sings together.',
            default => 'One singer with a warm voice.',
        };
    }

    public static function frame(string $header, string $shape, string $lead, ?int $colour, bool $custom): string
    {
        $traditional = in_array($shape, ['slow_ghazal', 'fast_ghazal', 'modern_tappa', 'tappa', 'attan_wedding', 'rubab_tabla'], true);
        if (! $traditional) {
            [$generated, $request] = array_pad(explode('Creative direction:', $header, 2), 2, null);
            $header = str_replace([' in the musical tradition of the Pashto region', ' Use native Pashto singing with clear Pashto diction.', 'Pashto '], '', $generated);
            $header = str_replace('Raw natural village singing', 'The lead vocal', $header);
            if ($request !== null) {
                $header .= 'Creative direction:'.$request;
            }
        }
        if (! isset(self::PROFILES[$lead])) {
            return ($traditional ? '' : "Sung in Pashto.\n").$header;
        }
        [$voice,$delivery,$short] = self::PROFILES[$lead][$colour];
        if (!in_array($shape, ['slow_ghazal', 'fast_ghazal', 'modern_tappa', 'tappa'], true)) {
            $delivery = str_replace('stereo pop production', 'stereo production', $delivery);
            $short = str_replace('young pop mezzo', 'young light mezzo', $short);
        }
        if ($custom) {
            $voice = 'an adult with the requested range and tone';
            $delivery = 'Follow the sound direction for phrasing, ornament and microphone distance in a clean studio recording';
            $short = $lead.' lead';
        }

        return "Use one $lead singer, $voice. $delivery. Sung in Pashto.\n".rtrim($header)."\nKeep the same $short throughout.\n";
    }
}
