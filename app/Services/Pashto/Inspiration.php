<?php

namespace App\Services\Pashto;

use App\Models\GenerationJob;

final class Inspiration
{
    // Each row has a set of readings, the suggestion and an optional recording-safe variant.
    private const IDEAS = [
        'rubab_tabla' => [
            [['calm', 'longing', 'peace', 'separation'], 'a swaying pace around 84 BPM, with the rubab gently echoing the voice.', 'the rubab gently echoing the voice.'],
            [['warm', 'story'], 'a rolling pace around 104 BPM, with a melody that opens up as the couplet ends.', 'a melody that opens up as the couplet ends.'],
            [['joy', 'playful', 'humour'], 'a lively pace around 126 BPM, with light, playful lines and bright rubab answers.', 'light, playful lines and bright rubab answers.'],
        ],
        'modern_chaharpareh' => [
            [['grief', 'loneliness', 'sadness', 'loss'], 'a slow pace around 62 BPM, with long notes and much silence around the voice.', 'long notes and much silence around the voice.'],
            [['longing', 'memory', 'separation'], 'a pace around 72 BPM, with a melody that settles softly at the end of a thought.', 'a melody that settles softly at the end of a thought.'],
            [['tenderness', 'hope'], 'a gently swaying pace around 84 BPM that grows warmer towards the end.', 'a melody that grows warmer towards the end.'],
        ],
        'attan_wedding' => [
            [['pride', 'strong'], 'short, call-like lines answered by the clapping dancers.'],
            [['joy'], 'a light melody that lifts each time the speed rises.', 'a light melody that lifts with the dancers.'],
        ],
        'patriotic' => [
            [['longing', 'migration'], 'a broad pace around 76 BPM, with one long, open note on the strongest thought.', 'one long, open note on the strongest thought.'],
            [['dignity', 'resolve'], 'a steady pace around 92 BPM, with the instruments answering the voice.', 'the instruments answering the voice.'],
            [['pride', 'hope'], 'a lifted pace around 108 BPM, with a melody that rises with the poem.', 'a melody that rises with the poem.'],
        ],
        'tappa' => [
            [['longing', 'sadness', 'grief', 'loss', 'separation'], 'the short line hangs freely in the air and the long line falls slowly from it.'],
            [['love', 'playful', 'humour'], 'the mangay swings lightly and the voice moves freely around the beat.'],
        ],
        'modern_tappa' => [
            [['longing', 'sadness', 'grief', 'loss', 'separation'], 'a close, quiet short line and a long line that opens wide.'],
            [['love', 'hope'], 'a small rubab melody that returns between the tappas.'],
        ],
        'logari' => [
            [['joy', 'playful', 'humour'], 'singer and rubab take turns.'],
            [['pride', 'story'], 'the first lines are free, then the drum breaks in.'],
        ],
    ];

    public static function choose(string $style, array $reading, ?int $previous): ?int
    {
        $signals = $reading['moods'] ?? [];
        $energy = $reading['energy'] ?? null;
        $signals[] = $reading['theme'] ?? null;
        $signals[] = $reading['subject'] ?? null;
        if (!empty($reading['grief'])) $signals[] = 'grief';
        $scores = [];
        foreach (self::IDEAS[$style] ?? [] as $id => [$matches]) {
            $score = count(array_intersect($matches, $signals));
            $scores[$id] = $score;
        }
        // Energy alone is weaker evidence than the poem's subject or mood.
        if ($scores && !max($scores) && empty($reading['moods']) && empty($reading['grief'])) {
            foreach (self::IDEAS[$style] as $id => [$matches]) {
                $scores[$id] = (int) match ($energy) {
                    'low' => in_array('calm', $matches, true),
                    'high' => in_array('strong', $matches, true),
                    default => false,
                };
            }
        }
        if (!$scores || !max($scores)) return null;

        $best = array_keys($scores, max($scores));
        return $previous === $best[0] ? ($best[1] ?? $best[0]) : $best[0];
    }

    public static function forJob(GenerationJob $job, string $style, array $reading): ?int
    {
        $meta = $job->request_metadata;
        if (isset($meta['inspiration'])) return $meta['inspiration'];
        $previous = GenerationJob::whereUserId($job->user_id)->whereStatus('done')
            ->where('request_metadata->style', $style)->latest()->latest('id')->first(['request_metadata']);
        $choice = self::choose($style, $reading, $previous?->request_metadata['inspiration'] ?? null);
        if ($choice !== null) $job->update(['request_metadata' => [...$meta, 'inspiration' => $choice]]);

        return $choice;
    }

    public static function line(string $style, int $id, bool $recorded): string
    {
        $row = self::IDEAS[$style][$id];

        return 'Possible inspiration, if it suits the poem: '.($recorded ? ($row[2] ?? $row[1]) : $row[1]);
    }
}
