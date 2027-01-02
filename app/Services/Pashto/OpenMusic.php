<?php

namespace App\Services\Pashto;

use App\Services\Reels\LyricTiming;
use Illuminate\Support\Facades\Crypt;

final class OpenMusic
{
    public const STYLE = 'modern_emotional';
    public const QAWWALI = 'qawwali';
    public const MANGAY = 'sitar_mangay';
    public const REFERENCE_STYLES = ['modern_ghazal', self::STYLE, self::QAWWALI, self::MANGAY];
    public const HINTS = [
        'ghazal' => 'Every two lines belong together; the opening couplet may return.',
        'stanza' => 'Every stanza belongs together; a strong part may return between stanzas.',
        'tappa' => 'Each tappa stands alone, with music between them.',
        'free' => 'Follow the meaning of the words.',
    ];

    public static function applies(bool $admin, string $model, string $language, string $style): bool
    {
        return $admin && $model === 'lyria-4' && $language === 'ps' && in_array($style, [self::STYLE, self::QAWWALI, self::MANGAY], true);
    }

    public static function mangayLengths(?\App\Models\User $user): array
    {
        if (!$user?->isAdmin()) return [];
        $controls = app(\App\Services\SongControls::class);
        $legacy = \App\Services\OwnerSongs::enabled($user) || app(\App\Services\AdminSettingsService::class)->pashtoFourAudience() !== 'off';

        return array_values(array_filter([60,180,240,300], fn ($seconds) =>
            $controls->useFour('ps', $seconds, true, $legacy) && $controls->available('ps', $seconds, true)));
    }

    private static function lines(string $text): array
    {
        return array_column(LyricTiming::lines($text), 'text');
    }

    // A single estimate for the whole poem, independent of arrangement.
    public static function seconds(string $source, int $maximum): int
    {
        $lines = self::lines($source);
        $words = preg_match_all('/[\p{L}\p{N}][\p{L}\p{M}\p{N}\x{200c}]*/u', implode(' ', $lines));

        return min($maximum, max(30, 5 * (int) ceil((10 + 1.5 * $words + 2 * count($lines)) / 5)));
    }

    public static function arrange(string $source, string $marked, ?string $reading, array $lengths = [], bool $keepOrder = false): array
    {
        $lines = self::lines($source);
        $sung = self::lines($marked);
        $n = count($lines);
        if (!$n || $n !== count($sung)) {
            throw new \LogicException('Incomplete pronunciation lines.');
        }
        foreach ($lines as $i => $line) {
            if (count(WordDictionary::words($line)) !== count(WordDictionary::words($sung[$i]))) {
                throw new \LogicException('Incomplete pronunciation words.');
            }
        }
        if ($keepOrder) return ['lyrics'=>$marked, 'form'=>'free'];
        $sizes = array_values(array_filter(array_map(fn ($part) => count(self::lines($part)),
            preg_split('/\R\h*\R/u', $source))));
        $pairs = $n % 2 === 0 && !array_filter($sizes, fn ($size) => $size % 2);
        $form = 'free';
        if ($pairs && SongShape::ghazalStyle('ps', '', 180, $source)) {
            $form = 'ghazal';
        } elseif ($pairs && count(SongShape::tappaPairs($source)) * 2 === $n) {
            $form = 'tappa';
        } elseif ($pairs && in_array($reading, ['ghazal', 'tappa'], true)) {
            $form = $reading;
        } elseif ($reading === 'stanza' || (!$reading && count($sizes) > 1 && min($sizes) >= 3)) {
            $form = 'stanza';
        }
        if ($form === 'ghazal' || $form === 'tappa') {
            $sizes = array_fill(0, intdiv($n, 2), 2);
        } elseif ($form === 'stanza' && count($sizes) === 1) {
            if ($lengths && array_is_list($lengths) && !array_filter($lengths, fn ($size) => !is_int($size) || $size < 2)
                && array_sum($lengths) === $n) {
                $sizes = $lengths;
            } elseif ($n % 4 === 0) {
                $sizes = array_fill(0, intdiv($n, 4), 4);
            }
        }
        $groups = [];
        foreach ($sizes as $size) {
            $groups[] = implode("\n", array_splice($sung, 0, $size));
        }
        $lyrics = implode("\n\n", $groups);
        if (self::lines($lyrics) !== self::lines($marked)) {
            throw new \LogicException('Poem order changed.');
        }

        return compact('form', 'lyrics');
    }

    public static function instrumentOrder(?string $previous): array
    {
        $groups = [['harmonium', 'rubab', 'tabla', 'flute'], ['guitar', 'keyboard', 'piano', 'strings']];
        shuffle($groups);
        [$first, $second] = $groups;
        shuffle($first);
        shuffle($second);
        if ($first[0] === $previous) {
            $swap = random_int(1, 3);
            [$first[0], $first[$swap]] = [$first[$swap], $first[0]];
        }

        $order = [];
        foreach ($first as $i => $instrument) {
            $order[] = $instrument;
            $order[] = $second[$i];
        }

        return $order;
    }

    // Keep the marked readings out of the poem and the pronunciation pipeline.
    public const CALLS = ['اَو کَنَه!', 'مَه خوارېږې!', 'شاباس، مَنْګي تَه دَرْز وَرْکړَه!'];
    private const CALL_TURNS = [[0], [1,2], [0], [1], [0,2], [1], [2], [0,1], [2]];

    public static function mangayPrompt(array $plan, array $pick, string $voice, string $sound, int $seconds, bool $direct): string
    {
        $colour = $pick['mangay_colour'];
        $man = isset($pick['singing']) ? 'A man' : rtrim(SoloVoice::classical('male', $colour), '.');
        $woman = isset($pick['singing']) ? 'A woman' : rtrim(SoloVoice::classical('female', $colour), '.');
        $lead = $pick['lead'] ?? $voice;
        $singer = match ($lead) {
            'female' => $woman.' sings',
            'duet' => $man.' and '.lcfirst($woman).' take turns singing',
            default => $man.' sings',
        };
        $turn = $pick['mangay_turn'] ?? 0;
        $calls = array_map(fn ($id) => self::CALLS[$id], self::CALL_TURNS[$turn % count(self::CALL_TURNS)]);
        $claps = $turn % 3 === 1;
        $music = 'Live amateur Pashto folk gathering in an Afghan hujra. Friends sit close together, natural room sound, '
            .($pick['feel'] ?? 'lively and playful').' groove, not a studio production. '
            .'Only two instruments, exactly as heard in this recording: the Pashtun folk sitar, a thin long-necked lute with a dry bright strum, and the mangay, a clay pot played by hand. ';
        $music .= $direct
            ? 'Keep this recording unchanged on its own timeline. Add only the singing and room sounds described here. '
            : 'Use the whole recording as a guide. Make new music using only those two instruments. ';
        if ($lead === 'choir') $music .= 'One man leads and his friends answer. ';
        if (isset($pick['singing'])) $music .= 'Singing: '.$pick['singing'].'. ';
        if (trim($sound) !== '' && ($tempo = $pick['bpm'] ?? $pick['tempo'] ?? null)) {
            $music .= ($direct ? 'Vocal pace: ' : 'Tempo: ').$tempo.(is_numeric($tempo) ? ' BPM' : '').'. ';
        }
        $music .= 'In the whole song a man in the room speaks '.(count($calls) === 1 ? 'this call once' : 'each of these two calls once')
            .', only in breaks between verses, never over singing: '.implode(' ', $calls).' ';
        if ($claps) $music .= 'Friends clap softly for a few bars. ';

        return $singer." for about $seconds seconds.\n".$music
            ."Sing only the poem. The only other words allowed are the chosen calls. End soon after the last line.\nLyrics:\n".$plan['lyrics'];
    }

    public static function prompt(array $plan, array $pick, string $voice, string $sound, int $seconds, bool $sample, bool $newDirections = false): string
    {
        $singer = SoloVoice::classical($pick['lead'] ?? $voice, $pick['colour'] ?? 0);
        $singer = rtrim($singer, '.').(str_ends_with($singer, 'together.') ? '' : ' sings')." for about $seconds seconds.";
        if (!empty($pick['constraints']['artist'])) {
            $sound = Performance::safeFeatures($sound);
        }
        // The shared reader flags drums as instruments even for a volume request.
        $drumWords = '(?:\b(?:drums?|drumming|percussion|dhol|kick|snare)\b|ډول|ډرمونه|ډرم|ډرام|درام|ډهول|دهل|ضرب ساز)';
        $emphasis = '(?:\b(?:strong(?:er)?|loud(?:er)?|heavy|powerful)\b|قوي|لوړ|زورور|پیاوړ|په زور)';
        $drums = preg_match("/$drumWords/iu", $sound);
        $strongDrums = $drums && preg_match("/$emphasis\s+(?:modern\s+)?$drumWords|$drumWords\s+(?:(?:are|stay|very|really|دې)\s+)*$emphasis/iu", $sound);
        $instruments = (!$drums && !empty($pick['constraints']['instruments']))
            || preg_match('/\b(?:rubab|rabab|harmonium|tabla|flute|guitar|keyboard|bass|piano|violin|synth|cello|saxophone|strings|horn|oud|a cappella)\b|رباب|هارمونیه|هارمونیم|هرمونیه|طبله|شپېلۍ|ګیتار|کیبورډ|پیانو/iu', $sound);
        $sound = \App\Services\PromptService::creativeDirectionLine($sound);
        $music = 'Modern Pashto studio song'.($sample ? ' in the style of this music' : '').', sung in Pashto. '
            .($instruments ? '' : 'Choose what suits the poem from '.implode(', ', $pick['instrument_order']).', and let them take turns. ')
            .($strongDrums ? '' : 'Drums and bass stay soft under the voice and rise only when needed. ')
            .'Singer and music together. Find the melody, repeats and breaks yourself.';
        $ending = 'Sing only the written words. End soon after the last line.';
        if ($newDirections) {
            return $music."\n".ManualMusic::COMPOSE."\n".self::HINTS[$plan['form']]."\n".$ending."\n"
                .$sound.$singer."\nLyrics:\n".$plan['lyrics'];
        }
        $music .= ' '.$ending;

        return $sound.$singer."\n"
            .$music."\n".self::HINTS[$plan['form']]."\nLyrics:\n".$plan['lyrics'];
    }

    public static function guard(string $lyrics, array $params): void
    {
        if ($params['lyrics'] !== $lyrics || $params['song_retry_request']['prompt'] !== $params['prompt']
            || (explode("Lyrics:\n", $params['prompt'], 2)[1] ?? null) !== $lyrics) {
            throw new \LogicException('Unverified open song request.');
        }
    }

    // Accept only complete line occurrences, never model prose or guessed repeats.
    public static function captions(string $source, string $sung, ?string $edit, bool $mangay = false): ?string
    {
        try {
            $plan = $edit ? Crypt::decrypt($edit)['plan'] ?? null : null;
        } catch (\Throwable) {
            return null;
        }
        if (!is_string($plan) || trim($plan) === '') return null;
        $display = self::lines($source);
        $words = self::lines($sung);
        if (!$words || count($display) !== count($words)) return null;
        $map = [];
        foreach ($words as $i => $word) {
            foreach ([$word, $display[$i]] as $key) {
                $key = LyricTiming::lineKey($key);
                if ($key === '') return null;
                $identity = LyricTiming::lineKey($display[$i]);
                if (isset($map[$key]) && $map[$key] !== $identity) return null;
                $map[$key] = $identity;
            }
        }
        $out = [];
        $next = 0;
        $calls = $mangay ? array_map(LyricTiming::lineKey(...), self::CALLS) : [];
        // Stored plans put section titles in Markdown headings and notes in blockquotes.
        foreach (preg_split('/\R/u', $plan) as $line) {
            $line = trim($line);
            if ($line === '' || preg_match('/^(?:#{1,6}\h|>)/u', $line)) continue;
            if ($mangay) {
                $line = preg_replace('/^\[?\d+:[0-5]\d(?:\.\d+)?\s*(?:-|–|-->)\s*\d+:[0-5]\d(?:\.\d+)?\]?\s+/u', '', $line);
                if (in_array(LyricTiming::lineKey($line), $calls, true)) continue;
            }
            $line = LyricTiming::lineKey($line);
            if (!isset($map[$line])) return null;
            $identity = $map[$line];
            // Advance by occurrence, keeping punctuation and marks from that original line.
            if (isset($display[$next]) && LyricTiming::lineKey($display[$next]) === $identity) {
                $seen[$identity] = $display[$next++];
            }
            if (!isset($seen[$identity])) return null;
            $out[] = $seen[$identity];
        }

        return $next === count($words) ? implode("\n", $out) : null;
    }
}
