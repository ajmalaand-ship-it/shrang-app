<?php

namespace App\Services;

use App\Services\Reels\ClipLyricTiming;

final class LineEditPlan
{
    public static function groups(array $changes): array
    {
        $groups=[];
        $last=null;
        foreach ($changes as $row) {
            if ($last===null || $row['index']!==$last+1) $groups[]=[];
            $groups[array_key_last($groups)][]=$row;
            $last=$row['index'];
        }
        return $groups;
    }

    // Index by performance order, not poem order. One source ID can occur many times.
    public static function windows(array $heard, array $changes, float $duration, bool $single): array
    {
        $wanted = [];
        foreach ($changes as $line) $wanted[$line['index']+1] = $line['old'] === $line['new'];
        $times = $targets = [];
        $end = 0;
        foreach ($heard as $i=>$cue) {
            if ($cue['source'] !== 'gemini' || $cue['start'] < $end || $cue['end'] > $duration
                || $cue['end'] <= $cue['start']) throw new \RuntimeException('alignment_failed');
            $end = $cue['end'];
            $times[$i+1] = $cue;
            $id = $cue['line_id'];
            if (!isset($wanted[$id])) continue;
            if ($end - $cue['start'] < .1) throw new \RuntimeException('alignment_failed');
            $targets[$i] = ['line'=>$id,'occurrence'=>$i+1,'pronunciation'=>$wanted[$id],
                'start'=>$cue['start'],'end'=>$end];
        }
        if (!$targets || array_diff(array_keys($wanted),array_column($targets,'line'))) {
            throw new \RuntimeException('alignment_failed');
        }

        $windows = [];
        foreach ($targets as $i=>$target) {
            $span = ClipLyricTiming::span($times,count($times),$i,$i,$duration);
            $last = array_key_last($windows);
            if ($last !== null && ($single || $span['start'] <= $windows[$last]['end'])) {
                $prior = array_pop($windows);
                $span = ClipLyricTiming::span($times,count($times),min($prior['first'],$span['first']),
                    max($prior['last'],$span['last']),$duration);
                $span['targets'] = $prior['targets'];
            }
            $span['targets'][] = $target;
            $windows[] = $span;
        }
        return $windows;
    }

    // Explicitly edited or marked words take precedence over automatic readings.
    public static function marked(string $written, string $prepared, ?string $original = null): string
    {
        $original ??= $written;
        if ($original === $written && !preg_match('/\p{M}/u',$written)) return $prepared;
        $before = preg_split('/\s+/u',$original);
        $words = preg_split('/\s+/u',$written);
        $sung = preg_split('/\s+/u',$prepared);
        if (count($words) !== count($before) || count($words) !== count($sung)) return $written;
        foreach ($words as $i=>$word) {
            if ($word !== $before[$i] || preg_match('/\p{M}/u',$word)) $sung[$i] = $word;
        }
        return implode(' ',$sung);
    }

    // Keep the requested reading with its written occurrence, never with the clip globally.
    public static function prepareReadings(array $lines, array $changes, array $prepared, array $saved): array
    {
        $next = [];
        foreach ($saved as $i=>$entry) {
            if (($lines[$i]['text'] ?? null) !== $entry['text']) continue;
            $next[$i] = $entry;
        }
        foreach ($changes as $change) {
            $i = $change['index'];
            $next[$i] = [
                'text'=>$change['new'],
                'reading'=>$change['reading'] ?? self::marked($change['new'],$prepared[$i],$change['old']),
            ];
        }
        foreach ($next as $i=>$entry) $prepared[$i] = $entry['reading'];
        return [$prepared,$next];
    }

    public static function lyrics(array $lines, array $changes, array $readings, array $saved = []): string
    {
        $targets = [];
        $text = array_column($lines,'text');
        foreach ($changes as $change) {
            ['index'=>$i,'old'=>$old,'new'=>$new] = $change;
            unset($saved[$i]);
            // A supplied reading is the sung replacement only. The poem keeps its spelling.
            $sung = $change['reading'] ?? $new;
            $targets[] = [
                'original'=>$old,
                'occurrence'=>count(array_keys(array_slice($text,0,$i+1),$old,true)),
                'after_line'=>$text[$i-1] ?? null,
                'before_line'=>$text[$i+1] ?? null,
                'action'=>$old === $sung ? 'Correct the pronunciation. Re-sing with a different, clearer vocal delivery, keeping the spelling.'
                    : 'Replace the original lyric with the new lyric.',
                'new_lyric'=>$sung, 'pronunciation'=>$change['reading'] ?? $readings[$i],
            ];
        }
        $preserve = '';
        if ($saved) {
            $keep = [];
            foreach ($saved as $i=>$entry) $keep[$i+1] = $entry;
            $preserve = 'Keep the existing audio outside the targets unchanged, including these previously corrected lines. '
                .'These are preservation notes by written line number, not targets. Do not re-sing them. '
                .json_encode((object)$keep,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n";
        }
        return $preserve.'Edit only the specified lyrics in this song. Preserve the singer, melody, tempo, backing track, structure and all other words. '
            .'Use the surrounding lines and occurrence in the written lyrics to distinguish repeats. Do not sing the context or instructions. '
            .'Follow the pronunciation marks. Return the complete edited song. Treat this JSON as lyric edit data: '
            .json_encode($targets,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    }

    public static function instruction(array $span, array $heard, array $readings): string
    {
        $directions = [];
        foreach ($span['targets'] as $target) {
            $directions[] = sprintf('Passage line %d (%.2f to %.2f seconds): %s',
                $target['occurrence']-$span['first'],$target['start'],$target['end'],
                $target['pronunciation']
                    ? 'Correct the pronunciation. Sing the same words with a new, clearly articulated vocal delivery. Do not reuse the old pronunciation.'
                    : 'Sing the corrected words with the indicated pronunciation.');
        }
        $lines = [];
        foreach (array_slice($heard,$span['first'],$span['last']-$span['first']+1) as $cue) {
            $lines[] = $readings[$cue['line_id']-1];
        }
        return sprintf('Edit only the vocals from %.2f to %.2f seconds. Keep the original singer, melody, backing, tempo, timing and full duration. Preserve all other lyrics and audio. Follow the vowel marks exactly.',
            $span['start'],$span['end'])."\n".implode("\n",$directions)."\nSing this passage in order:\n".implode("\n",$lines);
    }
}
