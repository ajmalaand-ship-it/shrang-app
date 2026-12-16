<?php

namespace App\Console\Commands;

use App\Models\GenerationJob;
use App\Services\Pashto\WordDictionary;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RecheckPashtoWordLearning extends Command
{
    protected $signature = 'pashto:recheck-word-learning';

    protected $description = 'Recount Pashto dictionary readings using distinct original poems';

    public function handle(WordDictionary $dictionary): int
    {
        $stats = DB::transaction(function () use ($dictionary): array {
            $learned = DB::table('pashto_words')->where('source', 'learned');
            $before = (clone $learned)->pluck('marked', 'word');
            $observations = DB::table('pashto_word_songs');
            if (\Illuminate\Support\Facades\Schema::hasColumn('pashto_word_songs', 'vote_excluded')) {
                $observations->where('vote_excluded', false);
            }
            $words = DB::table('pashto_word_candidates')->select('word')
                ->union((clone $observations)->select('word'))
                ->union((clone $learned)->select('word'))->orderBy('word')->pluck('word');
            // Acquire locks in the same order as song recording before updating observations.
            foreach ($words as $word) {
                DB::table('pashto_word_candidates')->where('word', $word)->lockForUpdate()->get();
            }

            $missing = 0;
            $jobs = GenerationJob::select(['id', 'request_metadata'])
                ->whereIn('id', (clone $observations)->whereNull('poem_fingerprint')->select('generation_job_id'));
            foreach ($jobs->lazyById(100) as $job) {
                $original = $job->request_metadata['pashto_singing']['original'] ?? null;
                $fingerprint = WordDictionary::poemFingerprint(is_string($original) ? $original : null);
                $rows = (clone $observations)->where('generation_job_id', $job->id)->whereNull('poem_fingerprint');
                if ($fingerprint === null) {
                    $missing += $rows->whereNotNull('marked')->count();

                    continue;
                }
                $rows->update(['poem_fingerprint' => $fingerprint]);
            }

            foreach ($words as $word) {
                if ($before->has($word)) {
                    DB::table('pashto_word_candidates')->insertOrIgnore(['word' => $word, 'marked' => $before[$word]]);
                }
                $dictionary->recountWord($word);
            }

            return [
                'learned_before' => $before->count(),
                'learned_after' => $learned->count(),
                'moved_to_waiting' => $dictionary->waiting()->whereIn('candidate.word', $before->keys())->distinct()->count('candidate.word'),
                'observations_without_original' => $missing,
            ];
        }, 3);
        $this->line(json_encode($stats, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
