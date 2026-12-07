<?php

namespace App\Console\Commands;

use App\Services\Pashto\PoemLearningLanguage;
use App\Services\Pashto\WordDictionary;
use App\Services\ShowcaseSearch;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class CleanPashtoWaitingWords extends Command
{
    protected $signature = 'pashto:clean-waiting-words {--apply : Remove only Waiting words sourced exclusively from rejected poems}';

    protected $description = 'Preview or remove Pashto Waiting words from poems that fail the language check';

    public function handle(WordDictionary $dictionary): int
    {
        $skipped = PoemLearningLanguage::skippedJobs();
        $badJobs = array_fill_keys(array_keys($skipped), true);
        $protected = DB::table('pashto_words')->pluck('word')->map(ShowcaseSearch::normalize(...))->flip();
        $sources = DB::table('pashto_word_songs')
            ->whereIn('word', $dictionary->waiting()->select('candidate.word'))
            ->whereNotNull('marked')->distinct()->orderBy('word')->orderBy('generation_job_id')
            ->cursor(['word', 'generation_job_id']);

        $waiting = [];
        foreach ($sources as $source) {
            if ($protected->has(ShowcaseSearch::normalize($source->word))) {
                continue;
            }
            $rejected = isset($badJobs[$source->generation_job_id]);
            $waiting[$source->word] = ($waiting[$source->word] ?? true) && $rejected;
        }
        $words = array_keys(array_filter($waiting));
        $observedPoems = $this->observedPoems($skipped);

        if ($this->option('apply')) {
            $words = DB::transaction(function () use ($words, $badJobs): array {
                $removed = [];
                foreach ($words as $word) {
                    if (DB::table('pashto_words')->whereIn('word', [$word, ShowcaseSearch::normalize($word)])
                        ->lockForUpdate()->get(['word'])->isNotEmpty()) {
                        continue;
                    }
                    $candidates = DB::table('pashto_word_candidates')->where('word', $word);
                    if ((clone $candidates)->lockForUpdate()->get(['word'])->isEmpty()) {
                        continue;
                    }

                    $observations = DB::table('pashto_word_songs')->where('word', $word)->whereNotNull('marked');
                    $jobs = (clone $observations)->lockForUpdate()->pluck('generation_job_id');
                    if ($jobs->isEmpty() || $jobs->contains(fn ($id) => ! isset($badJobs[$id]))) {
                        continue;
                    }

                    // Keep usage history. Delete only the votes and candidates that could return this word to Waiting.
                    (clone $observations)->where('used', false)->delete();
                    $observations->where('used', true)->update(['marked' => null]);
                    $candidates->delete();
                    $removed[] = $word;
                }

                return $removed;
            }, 3);
        }

        $this->line(json_encode([
            'mode' => $this->option('apply') ? 'apply' : 'dry-run',
            'skipped_poems' => count(array_unique($skipped)),
            'rejected_poems_with_learning_observations' => $observedPoems,
            'waiting_words' => count($words),
            'sample' => array_slice($words, 0, 10),
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    private function observedPoems(array $skipped): int
    {
        $fingerprints = [];
        foreach (array_chunk(array_keys($skipped), 500) as $ids) {
            foreach (DB::table('pashto_word_songs')->whereIn('generation_job_id', $ids)
                ->whereNotNull('marked')->distinct()->pluck('generation_job_id') as $id) {
                $fingerprints[$skipped[$id]] = true;
            }
        }

        return count($fingerprints);
    }
}
