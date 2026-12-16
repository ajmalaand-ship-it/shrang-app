<?php

namespace App\Console\Commands;

use App\Jobs\GenerateSongJob;
use App\Models\GenerationJob;
use App\Services\GenerationOutcome;
use App\Services\Pashto\PoemLearningLanguage;
use App\Services\Pashto\SwapRecovery;
use App\Services\Pashto\WordDictionary;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class BackfillPashtoWordLearning extends Command
{
    protected $signature = 'pashto:backfill-word-learning
        {--apply : Record observations from eligible completed songs}
        {--recover-swaps : Inspect historical swaps without casting votes}';

    protected $description = 'Inspect or replay Pashto word learning from accepted AI markings only';

    public function handle(WordDictionary $dictionary): int
    {
        $apply = $this->option('apply');
        $recover = $this->option('recover-swaps');
        $waiting = fn () => $dictionary->waiting()->distinct()->pluck('candidate.word')->all();
        $waitingBefore = $recover ? $waiting() : [];
        $learned = fn () => DB::table('pashto_words')->where('source', 'learned')->count();
        $before = $learned();
        $stats = ['used' => 0, 'only_swapped' => 0, 'swap_count_unknown' => 0, 'missing_text' => 0, 'new_observations' => 0];
        if ($recover) {
            $stats += ['jobs_recovered' => 0, 'jobs_skipped' => 0, 'lines_used' => 0, 'lines_skipped' => 0];
        }

        $jobs = GenerationOutcome::live(GenerationJob::query())
            ->select(['id', 'request_metadata'])
            ->where('job_class', GenerateSongJob::class)
            ->where('status', 'done')
            ->where(function ($query) {
                $query->where('request_metadata->language', 'ps')
                    ->orWhere(fn ($query) => $query->whereNull('request_metadata->language')
                        ->whereHas('clip', fn ($clip) => $clip->where('language', 'ps')));
            });

        foreach ($jobs->lazyById(100) as $job) {
            $metadata = $job->request_metadata ?? [];
            $prepared = $metadata['pashto_singing'] ?? [];
            $text = $this->firstText($prepared['after_dictionary'] ?? null, $prepared['after_harakat'] ?? null);
            if ($recover) {
                $swaps = $prepared['letters_swapped'] ?? null;
                $sent = $this->firstText($metadata['lyrics_sent_to_lyria'] ?? null, $prepared['lyrics'] ?? null);
                if ($text !== null || ! $prepared || $swaps === 0 || $sent === null) {
                    continue;
                }

                $original = $this->firstText($prepared['original'] ?? null);
                $recovered = SwapRecovery::recover($original ?? '', $sent, (int) ($metadata['requested_duration'] ?? 0) === 180);
                $stats['lines_used'] += $recovered['lines_used'];
                $stats['lines_skipped'] += $recovered['lines_skipped'];
                if ($recovered['lines_used'] === 0) {
                    $stats['jobs_skipped']++;
                    continue;
                }

                $stats['jobs_recovered']++;
                // Historical swap diagnostics are never AI evidence.
                continue;
            }
            $chunks = $prepared['ai_harakat'] ?? [];
            if (!$chunks) {
                $stats['missing_text']++;
                continue;
            }

            $original = $this->firstText($prepared['original'] ?? null);
            if (! PoemLearningLanguage::looksPashto($original)) {
                continue;
            }
            $stats['used']++;
            if ($apply) {
                $stats['new_observations'] += $dictionary->recordAI($job->id, $prepared['preparation_input'] ?? $original, $chunks, $prepared['dictionary_words'] ?? [], $original);
            }
        }

        if ($recover) {
            $stats['waiting_added'] = count(array_diff($waiting(), $waitingBefore));
            $stats['learned_added'] = $learned() - $before;
        }
        $stats['mode'] = $apply ? 'apply' : 'inspect';
        $stats['learned_before'] = $before;
        $stats['learned_after'] = $learned();
        $stats['waiting'] = $dictionary->waiting()->distinct()->count('candidate.word');
        $this->line(json_encode($stats, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    private function firstText(mixed ...$values): ?string
    {
        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                return $value;
            }
        }

        return null;
    }
}
