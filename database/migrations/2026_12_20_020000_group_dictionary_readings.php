<?php

use App\Services\Pashto\WordDictionary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public array $counts = [];

    public function up(): void
    {
        foreach (['ps', 'fa_af'] as $language) {
            $d = new WordDictionary($language);
            if (!Schema::hasTable($d->table())) {
                continue;
            }
            if (!Schema::hasColumn($d->table(), 'review_readings')) {
                Schema::table($d->table(), fn ($t) => $t->json('review_readings')->nullable());
            }
            if (!Schema::hasColumn($d->table('word_songs'), 'merged_uses')) {
                Schema::table($d->table('word_songs'), fn ($t) => $t->unsignedInteger('merged_uses')->default(0));
            }
        }
        DB::transaction(function () {
            foreach (['ps', 'fa_af'] as $language) {
                $d = new WordDictionary($language);
                if (!Schema::hasTable($d->table())) {
                    continue;
                }
                $this->counts[$language] = $this->regroup($d);
            }
        }, 3);
    }

    public function regroup(WordDictionary $d): array
    {
        return DB::transaction(function () use ($d) {
            $counts = $this->merge($d);
            $this->history($d);

            return $counts;
        });
    }

    private function merge(WordDictionary $d): array
    {
        $groups = DB::table($d->table())->orderByDesc('updated_at')->orderBy('word')->lockForUpdate()->get()
            ->groupBy(fn ($row) => $d->baseForm($row->word));
        $merged = $review = 0;
        foreach ($groups as $key => $rows) {
            if ($rows->count() === 1 && $rows->first()->word === $key) {
                continue;
            }
            $versions = $rows->sortBy(fn ($r) => match ($r->source) {
                'admin' => empty($r->sing_as) ? 1 : 0, 'blocked' => 2, default => 3,
            })->uniqueStrict(fn ($r) => $d->comparison($r->marked))->values();
            $merged += $rows->count() - $versions->count();
            $row = (array) $versions->first();
            $row['typed_word'] ??= $row['word'];
            $row['word'] = $row['base_form'] = $key;
            if ($versions->count() > 1) {
                $review++;
                $row['source'] = WordDictionary::REVIEW;
                $row['review_readings'] = $versions->toJson(JSON_THROW_ON_ERROR);
            }
            DB::table($d->table())->whereIn('word', $rows->pluck('word'))->delete();
            DB::table($d->table())->insert($row);
        }

        return compact('merged', 'review');
    }

    private function history(WordDictionary $d): void
    {
        foreach (['word_songs', 'word_candidates'] as $kind) {
            $table = $d->table($kind);
            $songs = $kind === 'word_songs';
            $groups = DB::table($table)->lockForUpdate()->get()->groupBy(fn ($r) => $d->baseForm($r->word));
            foreach ($groups as $key => $rows) {
                if (!$rows->contains(fn ($r) => $r->word !== $key || ($r->marked !== null && $d->comparison($r->marked) !== $r->marked))) {
                    continue;
                }
                $kept = [];
                foreach ($rows->groupBy(fn ($r) => $songs ? $r->generation_job_id : $d->comparison($r->marked)) as $group) {
                    $row = (array) $group->first();
                    $row['word'] = $key;
                    $marks = $group->pluck('marked')->filter()->map($d->comparison(...))->uniqueStrict();
                    $row['marked'] = $marks->first();
                    if ($songs) {
                        // Preserve cumulative use but never create two votes from one song.
                        $uses = $group->sum('used') + $group->sum('merged_uses');
                        $row['used'] = (int) ($uses > 0);
                        $row['merged_uses'] = max(0, $uses - 1);
                        $row['vote_excluded'] = $marks->count() > 1 || $group->contains('vote_excluded', true);
                        $row['poem_fingerprint'] = $group->pluck('poem_fingerprint')->filter()->first();
                    } else {
                        $row['song_count'] = $group->sum('song_count');
                    }
                    $kept[] = $row;
                }
                DB::table($table)->whereIn('word', $rows->pluck('word')->unique())->delete();
                foreach (array_chunk($kept, 100) as $chunk) {
                    DB::table($table)->insert($chunk);
                }
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Restore all six dictionary tables together from the pre-merge backup.');
    }
};
