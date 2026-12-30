<?php

namespace App\Services\Reels;

final class LyricTiming
{
    public static function lines(string $lyrics): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $lyrics) as $line) {
            $line = trim($line);
            if ($line !== '' && ! preg_match('/^\[[^\[\]]+\]$/u', $line)) {
                $lines[] = ['id' => count($lines) + 1, 'text' => $line];
            }
        }

        return $lines;
    }

    public static function lineKey(string $line): string
    {
        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[\p{P}\p{M}ـ]/u', '', $line)));
    }

    public static function direction(string $language): string
    {
        return in_array(strtolower(strtok($language, '-_') ?: ''), ['ps', 'fa', 'prs', 'ur', 'ar'], true)
            ? 'rtl' : 'ltr';
    }

    public static function merge(array $lines, array $gemini, array $mms, float $duration, int $leadMs = 0): array
    {
        $texts = array_column($lines, 'text', 'id');
        $cues = self::valid($gemini, $texts, $duration);
        $covered = array_column($cues, 'line_id');
        foreach ($cues as &$cue) {
            $cue['source'] = 'gemini';
        }
        unset($cue);
        $mms = self::valid($mms, $texts, $duration);
        foreach ($mms as $cue) {
            if (! in_array($cue['line_id'], $covered, true)) {
                $cues[] = [...$cue, 'source' => 'mms'];
            }
        }
        usort($cues, fn ($a, $b) => $a['start'] <=> $b['start']);

        $matches = self::matchWordSources($cues, $mms);
        $lead = max(0, min(300, $leadMs)) / 1000;

        return array_map(static function ($cue, $index) use ($texts, $matches, $lead) {
            $words = preg_split('/\s+/u', $texts[$cue['line_id']], -1, PREG_SPLIT_NO_EMPTY);
            $length = ($cue['end'] - $cue['start']) / count($words);
            $reference = $matches[$index] ?? [];
            $cue['words'] = self::words($words, $reference, $cue['start'], $cue['end'], $length, $lead);
            $cue['word_source'] = array_column($cue['words'], 'reference_start') ? 'mms' : 'even_split';
            unset($cue['words_raw']);

            return $cue;
        }, $cues, array_keys($cues));
    }

    private static function matchWordSources(array $cues, array $mms): array
    {
        $pairs = [];
        foreach ($mms as $source => $reference) {
            if (! $reference['words_raw']) {
                continue;
            }
            foreach ($cues as $target => $cue) {
                $overlap = min($cue['end'], $reference['end']) - max($cue['start'], $reference['start']);
                if ($cue['line_id'] === $reference['line_id'] && $overlap > 0) {
                    $union = max($cue['end'], $reference['end']) - min($cue['start'], $reference['start']);
                    $pairs[] = ['target' => $target, 'source' => $source, 'score' => $overlap / $union];
                }
            }
        }
        usort($pairs, fn ($a, $b) => $b['score'] <=> $a['score']);
        $used = $matches = [];
        foreach ($pairs as $pair) {
            if (! isset($used[$pair['source']]) && ! isset($matches[$pair['target']])) {
                $matches[$pair['target']] = $mms[$pair['source']]['words_raw'];
                $used[$pair['source']] = true;
            }
        }

        return $matches;
    }

    private static function words(array $words, array $reference, float $start, float $end, float $length, float $lead): array
    {
        $count = count($words);
        $fitted = [];
        $minimum = min(0.001, $length / 2);
        $previous = $start - $minimum;
        $anchors = [];
        foreach ($reference as $word) {
            $index = $word['index'] ?? null;
            if (is_int($index) && isset($words[$index]) && ($word['text'] ?? null) === $words[$index]
                && is_numeric($word['start'] ?? null) && is_numeric($word['end'] ?? null)
                && is_finite((float) $word['start']) && is_finite((float) $word['end'])
                && $word['start'] >= 0 && $word['end'] > $word['start']) {
                $anchors[$index] = $word;
            }
        }

        foreach ($words as $index => $text) {
            $anchor = $anchors[$index] ?? null;
            $estimated = $start + $index * $length;
            $onset = $anchor ? (float) $anchor['start'] - $lead : $estimated;
            $nextAnchor = null;
            for ($next = $index + 1; $next < $count; $next++) {
                if (isset($anchors[$next])) {
                    $nextAnchor = max($start, (float) $anchors[$next]['start'] - $lead) - ($next - $index) * $minimum;
                    break;
                }
            }
            $latest = min($end - ($count - $index) * $minimum, $nextAnchor ?? $end);
            $onset = max($start, $previous + $minimum, min($onset, $latest));
            $fitted[] = [
                'text' => $text, 'start' => $onset,
                ...($anchor ? ['reference_start' => (float) $anchor['start'], 'reference_end' => (float) $anchor['end']] : []),
            ];
            $previous = $onset;
        }
        foreach ($fitted as $index => &$word) {
            // Sustain the highlight through the next onset so the current line does not flicker in vocal gaps.
            $word['end'] = $fitted[$index + 1]['start'] ?? $end;
        }
        unset($word);

        return $fitted;
    }

    private static function valid(array $segments, array $texts, float $duration): array
    {
        $result = [];
        foreach ($segments as $cue) {
            if (! is_array($cue) || ! is_int($cue['line_id'] ?? null) || ! isset($texts[$cue['line_id']])
                || ! is_numeric($cue['start'] ?? null) || ! is_numeric($cue['end'] ?? null)) {
                continue;
            }
            $start = (float) $cue['start'];
            $end = min($duration, (float) $cue['end']);
            if (is_finite($start) && is_finite($end) && $start >= 0 && $end > $start) {
                $result[] = [
                    'line_id' => $cue['line_id'], 'start' => $start, 'end' => $end,
                    'words_raw' => array_values(array_filter(is_array($cue['words'] ?? null) ? $cue['words'] : [], 'is_array')),
                ];
            }
        }

        return $result;
    }
}
