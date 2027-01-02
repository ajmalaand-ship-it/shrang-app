<?php

namespace App\Services\Pashto;

use App\Services\PromptService;
use App\Services\Reels\LyricTiming;

final class ManualMusic
{
    private const WEDDING_DIRECT = 'Loud, joyful Pashto wedding party song, sung in Pashto, made for dancing. Fast traditional Pashtun dance rhythm in 7/8, felt as 3+2+2, at about 205 BPM, steady from start to finish. Dense, driving drums lead: dhol, daira and tabla with hand claps, filling every beat. Harmonium, rubab, flute and keyboard play bright, playful melodies together over a warm bass. Between the verses the voices stop and the whole band plays an energetic dance break for the guests. Happy, full-voiced singing with a catchy tune that is easy to sing along with. {GUESTS} The last dance break, before the final verse, is the biggest.';
    private const WEDDING_STYLE = 'Loud, joyful Pashto wedding party song, sung in Pashto, made for dancing, in the style of this recording. Take its speed, drum groove, instruments and party energy, and make a new melody. Full energy and fast, driving drums from the first second to the last. Between the verses the singing stops and the whole band plays a lively dance break. Free, joyful, full-voiced singing from the heart, like a singer at a real wedding party, riding on the beat. {GUESTS}';

    public const TEXT = [
        'rubab_tabla' => 'Traditional Pashto folk song, sung in Pashto, with only Afghan rubab and tabla. The rubab is a short-necked wooden lute with a deep, warm, ringing tone and bright plucked strokes. It opens alone with a short folk melody, then the tabla joins in a rolling Pashtun folk groove. Voice and instruments are equal partners: the rubab answers the singer between lines, and in the middle rubab and tabla play one lively solo together. One simple, memorable folk melody, sung openly and from the heart. The poem decides how slow or lively it is.',
        'modern_chaharpareh' => 'Soft modern Pashto song, sung in Pashto. Rubab with piano or harmonium, light strings and very soft tabla, with plenty of space between them. It begins almost bare, with one instrument and the voice, and opens gently. Close, tender singing that follows the natural phrasing of the poem, with long, calm lines, few ornaments and every word clear. A quiet, touching melody, answered softly by the instruments between verses. The feeling comes from the poem.',
        'attan_wedding' => 'Traditional Pashtun attan, the circle dance, sung in Pashto. Only dhol, harmonium and hand claps. The dhol, a big two-headed drum played with sticks, leads with the attan rhythm, and the harmonium carries the melody. The song starts slow and proud and gets faster in clear stages, with the dancers clapping on the beat. Strong, open singing in short, catchy phrases locked to the dhol. One dhol solo leads into the last and fastest part, and the song ends with one strong final stop.',
        'wedding_song' => 'Loud, joyful Pashto wedding party song, sung in Pashto, made for dancing, with dhol, daira, tabla, harmonium, rubab, flute, keyboard, bass and hand claps, at about 130 BPM. Full energy and fast, driving drums from the first second to the last. Between the verses the singing stops and the whole band plays a lively dance break. Free, joyful, full-voiced singing from the heart, like a singer at a real wedding party, riding on the beat. {GUESTS}',
        'patriotic' => 'Pashto song for the homeland, sung in Pashto. Rubab, harmonium and dhol with a steady, dignified pulse. The poem decides the feeling, whether pride, hope, longing or love, and the music follows it: the dhol is strong where the poem is proud and soft where it is tender. Sincere, open singing with a broad, noble melody and long held notes. The song grows naturally with the poem and closes with dignity.',
        'tappa' => 'Old Pashto village tappas, sung in Pashto, with only mangay and rubab. The mangay is a clay pot played by hand. A short, free vocal call "aaay" opens the song, then mangay and rubab set a medium, earthy beat. Every two lines are one complete tappa: sing the short line, then the long line, each once, as one flowing phrase, and let the voice linger at the end of the long line. One simple, old folk melody carries all the tappas, in open, natural village singing. Rubab and mangay answer with a short phrase after each tappa. Apart from the opening call, sing only the written words, in their order. Finish the last tappa completely, then end with a short rubab phrase.',
        'modern_tappa' => 'Modern Pashto tappas, sung in Pashto, in a warm, polished studio sound. Rubab and mangay over soft keyboard, strings and light drums, in a calm, gentle groove. Every two lines are one complete tappa: sing the short line, then the long line, each once, as one flowing phrase. Close, emotional singing with a tender, contemporary melody that develops from tappa to tappa. Short instrumental phrases carry the song smoothly from one tappa to the next. Sing only the written words, in their order. Finish the last tappa completely and end softly.',
    ];

    public const PRONUNCIATION = 'Sing in natural, fluent Afghan Pashto. Follow the exact spelling and vowel marks supplied in the lyrics, and use your understanding of spoken Pashto wherever pronunciation is not explicitly marked. Preserve natural Pashto stress, phrasing and word clarity.';
    public const REFRAIN = 'The poem has its own refrain; sing it where it is written.';

    public static function hasRefrain(string $source): bool
    {
        if (preg_match('/\[(?:chorus|refrain|hook|تکرار|ترجیع بند|بېرته راتلونکې برخه)\b[^\]]*\]/iu', $source)) {
            return true;
        }
        $seen = [];
        foreach (LyricTiming::lines($source) as $i => $line) {
            $key = LyricTiming::lineKey($line['text']);
            if ($key === '') continue;
            if (isset($seen[$key]) && $i > $seen[$key] + 1) return true;
            $seen[$key] = $i;
        }

        return false;
    }

    /** Reuse the existing fit decision, without rendering its generated returns or tags. */
    public static function prefix(string $text, array $sections): string
    {
        $last = 0;
        foreach ($sections as $section) {
            if (preg_match('/^\[[^]]+\] ([0-9, ]+)$/', $section, $m)) {
                $last = max($last, ...array_map('intval', explode(',', $m[1])));
            }
        }
        if (!$last || $last >= count(LyricTiming::lines($text))) return $text;
        $kept = [];
        foreach (explode("\n", $text) as $line) {
            $kept[] = $line;
            if (LyricTiming::lines($line) && --$last === 0) break;
        }

        return implode("\n", $kept);
    }

    public static function parentheses(string $text): string
    {
        $previous = '';
        $lines = explode("\n", $text);
        foreach ($lines as &$line) {
            if (!LyricTiming::lines($line)) continue;
            $plain = LyricTiming::lineKey(preg_replace('/\([^()]*\)/u', '', $line));
            $line = preg_replace_callback('/\(([^()]*)\)(?=([^\r\n]*))/', static function ($m) use ($plain, $previous) {
                $key = LyricTiming::lineKey($m[1]);
                $repeat = $key !== '' && (str_contains(" $plain ", " $key ") || str_contains(" $previous ", " $key "));
                $call = LyricTiming::lineKey($m[2]) === ''
                    && preg_match('/^(?:(?:[اآ]+[هېیيى]*|ه[اآوېیي]+[یهېي]*|و[اآ]+[یيه]*|ا[وف]+|اوهو|واه+|وای|آخ|اې|اها|هاها|هوهو|ۍ+|ی[اآ]+|ل[اآ]+|[aoe]+[hy]*|hey|la|ha)\h*){1,3}$/iu', $key);

                return $repeat || $call ? $m[0] : $m[1];
            }, $line);
            $previous = LyricTiming::lineKey($line);
        }

        return implode("\n", $lines);
    }

    public static function singer(string $style, array $pick): string
    {
        $lead = $pick['lead'];
        if ($lead === 'duet' && SongShape::isTappa($style)) {
            return 'One male and one female singer alternate whole tappas. Odd tappas voice 1, even tappas voice 2. Never split a tappa between singers.';
        }
        $colour = $pick['colour'] ?? 0;
        $avoid = match ($style) {
            'modern_chaharpareh' => '/rough|strong/',
            'attan_wedding', 'wedding_song', 'patriotic', 'tappa' => '/airy/',
            default => null,
        };
        $singer = SoloVoice::classical($lead, $colour);
        if ($avoid && empty($pick['constraints']['vocalTone']) && preg_match($avoid, $singer)) {
            $singer = SoloVoice::classical($lead, ($colour + 1) % 6);
        }

        return $singer;
    }

    public static function request(string $style, int $seconds, array $pick, string $sound, string $lyrics, string $source, array $reading, ?string $recordingMode = null): string
    {
        $tappa = SongShape::isTappa($style);
        $refrain = !$tappa && self::hasRefrain($source);
        $music = match ([$style, $recordingMode]) {
            ['wedding_song', 'direct'] => self::WEDDING_DIRECT,
            ['wedding_song', 'style'] => self::WEDDING_STYLE,
            default => self::TEXT[$style],
        };
        $parts = [str_replace('{GUESTS}', $refrain
            ? "The guests clap and join in the poem's own refrain."
            : 'The guests clap along.', $music)];
        if (!$tappa) {
            $parts[] = $refrain ? self::REFRAIN : OpenMusic::HINTS[OpenMusic::arrange(
                $source, $source, $reading['form'] ?? null, $reading['stanzaLengths'] ?? []
            )['form']];
            $parts[] = $style === 'attan_wedding' ? 'Sing only the written lines.' : 'Sing only the written lines. End soon after the last line.';
        } elseif (str_contains($lyrics, '[Call]')) {
            $parts[] = 'Sing the [Call] once, freely, just before the next tappa.';
        }
        if (preg_match('/\[[^\]\r\n]+\]/u', $lyrics)) {
            $parts[] = 'Do not sing the labels in brackets.';
        }
        if (isset($pick['constraints']['artist'])) $sound = Performance::safeFeatures($sound);
        $request = trim(PromptService::creativeDirectionLine($sound));
        if ($request !== '') {
            $parts[] = 'Where the creative direction differs, follow it for instruments, tempo, mood and voice.';
            $parts[] = $request;
        }
        $parts[] = "About $seconds seconds.";
        $parts[] = self::singer($style, $pick);
        if ($style !== 'wedding_song' || $recordingMode === 'direct') {
            $parts[] = self::PRONUNCIATION;
        }

        return implode("\n", $parts)."\n\nLyrics:\n".$lyrics;
    }

    public static function sent(array $metadata): ?string
    {
        $attempts = $metadata['song_outbound_attempts'] ?? [];
        $last = is_array($attempts) ? end($attempts) : null;
        if (!isset($last['prompt']) || ($last['mode']['model'] ?? '') !== 'lyria-4' || isset($metadata['automatic'])
            || !isset(self::TEXT[$metadata['style'] ?? '']) || ($metadata['singing_language'] ?? '') !== 'ps') return null;

        return trim(explode("Lyrics:\n", $last['prompt'], 2)[0]);
    }
}
