<?php

namespace App\Services\Pashto;

use App\Services\Reels\LyricTiming;
use Illuminate\Support\Facades\Crypt;

final class OpenMusic
{
    public const STYLE = 'modern_emotional';
    public const HINTS = [
        'ghazal' => 'Every two lines belong together; the opening couplet may return.',
        'stanza' => 'Every stanza belongs together; a strong part may return between stanzas.',
        'tappa' => 'Each tappa stands alone, with music between them.',
        'free' => 'Follow the meaning of the words.',
    ];

    public static function applies(bool $admin, string $model, string $language, string $style): bool
    {
        return $admin && $model === 'lyria-4' && $language === 'ps' && $style === self::STYLE;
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

    public static function arrange(string $source, string $marked, ?string $reading, array $lengths = []): array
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

    public static function prompt(array $plan, array $pick, string $voice, string $sound, int $seconds, bool $sample): string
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
            .'Singer and music together. Find the melody, repeats and breaks yourself. '
            .'Sing only the written words. End soon after the last line.';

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

    private static function key(string $line): string
    {
        return trim(preg_replace('/[\p{P}\s]+/u', ' ', preg_replace('/[\p{M}ـ]/u', '', $line)));
    }

    // Accept only complete line occurrences, never model prose or guessed repeats.
    public static function captions(string $source, string $sung, ?string $edit): ?string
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
                $key = self::key($key);
                if ($key === '') return null;
                if (isset($map[$key]) && $map[$key] !== $display[$i]) return null;
                $map[$key] = $display[$i];
            }
        }
        $out = [];
        $next = 0;
        // Stored plans put section titles in Markdown headings and notes in blockquotes.
        foreach (preg_split('/\R/u', $plan) as $line) {
            $line = trim($line);
            if ($line === '' || preg_match('/^(?:#{1,6}\h|>)/u', $line)) continue;
            $line = self::key($line);
            if (!isset($map[$line])) return null;
            $value = $map[$line];
            if (($display[$next] ?? null) === $value) {
                ++$next;
            } elseif (!in_array($value, $out, true)) {
                return null;
            }
            $out[] = $value;
        }

        return $next === count($words) ? implode("\n", $out) : null;
    }
}
