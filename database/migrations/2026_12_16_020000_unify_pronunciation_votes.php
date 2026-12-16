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
            $songs = $d->table('word_songs');
            if (! Schema::hasTable($d->table()) || Schema::hasIndex($d->table(), ['base_form'], 'unique')) {
                continue;
            }
            if (! Schema::hasColumn($songs, 'vote_excluded')) {
                Schema::table($songs, fn ($t) => $t->boolean('vote_excluded')->default(false));
            }
            DB::transaction(function () use ($d, $language) {
                $this->readings($d, $language);
                $this->votes($d, $language);
                $d->recountWaiting();
            });
            Schema::table($d->table(), fn ($t) => $t->unique('base_form'));
        }
    }

    private function readings(WordDictionary $d, string $language): void
    {
        $rows = DB::table($d->table())->lockForUpdate()->get()->groupBy('base_form');
        $kept = [];
        $copies = $conflicts = 0;
        foreach ($rows as $base => $group) {
            $winner = $group->sortBy('created_at')->first();
            if ($group->count() > 1) {
                $winner = $group->firstWhere('source', 'admin') ?? $winner;
                if ($group->map(fn ($r) => $r->sing_as ?? $r->marked)->uniqueStrict()->count() === 1) {
                    $copies++;
                } else {
                    $conflicts++;
                    $winner = match ($base) {
                        'بیچاره', 'میروم', 'نیمروز' => $group->first(fn ($r) => str_contains($r->word, "\u{200C}")),
                        'روی' => $group->firstWhere('sing_as', 'رۆی'),
                        'کوچه' => $group->firstWhere('sing_as', 'کۆچَه'),
                        'بیا','تصادفي','خوشحالي','د','ده','دوعاګانو','دوه','دې','زړه','نازکې','ناست','کې','کېږدي' => $group->firstWhere('source', 'admin'),
                        default => null,
                    };
                    if (! $winner) {
                        throw new RuntimeException('Unapproved pronunciation conflict.');
                    }
                }
            }
            if ($winner->word !== $base) {
                $winner->typed_word ??= $winner->word;
            }
            $winner->word = $base;
            $winner->legacy_slot = 0;
            $kept[] = (array) $winner;
        }
        $this->counts[$language] = ['copies' => $copies, 'conflicts' => $conflicts, 'kept' => count($kept)];
        $this->replace($d->table(), $kept);
    }

    private function votes(WordDictionary $d, string $language): void
    {
        // The existing binary word column is the base key in both evidence tables.
        $songs = $d->table('word_songs');
        $candidates = $d->table('word_candidates');
        $observations = DB::table($songs)->lockForUpdate()->get();
        $originals = [];
        $ids = $observations->filter(fn ($s) => $s->marked !== null && $d->baseForm($s->word) !== $d->baseForm($s->marked))
            ->pluck('generation_job_id')->unique();
        foreach ($ids->chunk(100) as $chunk) {
            $query = DB::table('generation_jobs as j')->whereIn('j.id', $chunk)->select('j.id', 'j.request_metadata');
            if (Schema::hasColumn('generation_jobs', 'clip_id') && Schema::hasColumn('clips', 'lyrics_input')) {
                $query->leftJoin('clips as c', 'c.id', '=', 'j.clip_id')->addSelect('c.lyrics_input');
            }
            foreach ($query->get() as $job) {
                $original = json_decode($job->request_metadata, true)['pashto_singing']['original'] ?? $job->lyrics_input ?? '';
                $originals[$job->id] = array_unique(array_map($d->baseForm(...), WordDictionary::words($original)));
            }
        }
        $history = $targets = $poems = $totals = [];
        $original = $fallback = $excluded = 0;
        foreach ($observations as $row) {
            $base = $d->baseForm($row->word);
            if ($row->marked !== null) {
                $markedBase = $d->baseForm($row->marked);
                $id = $row->word."\0".$row->marked;
                if ($base !== $markedBase) {
                    $tokens = $originals[$row->generation_job_id] ?? [];
                    $matches = array_intersect([$base, $markedBase], $tokens);
                    if (! $tokens) {
                        $base = $markedBase;
                        $fallback++;
                    } elseif (count($matches) === 1) {
                        $base = reset($matches);
                        $original++;
                    } else {
                        $row->vote_excluded = true;
                        $excluded++;
                    }
                }
                $targets[$id][$base] = true;
                if (! $row->vote_excluded && $row->poem_fingerprint !== null) {
                    $poems[$base][$row->marked][$row->poem_fingerprint] = true;
                }
            }
            $row->word = $base;
            $history[] = (array) $row;
        }
        $split = $orphan = $resolved = 0;
        foreach (DB::table($candidates)->lockForUpdate()->get() as $row) {
            $base = $d->baseForm($row->word);
            $marked = $d->baseForm($row->marked);
            if ($base !== $marked) {
                $keys = $targets[$row->word."\0".$row->marked] ?? [];
                if (! $keys) {
                    $orphan++;
                    $totals[$marked][$row->marked] = ($totals[$marked][$row->marked] ?? 0) + $row->song_count;
                } else {
                    count($keys) > 1 ? $split++ : $resolved++;
                    foreach ($keys as $key => $_) {
                        $totals[$key][$row->marked] = count($poems[$key][$row->marked] ?? []);
                    }
                }
            } else {
                $totals[$base][$row->marked] = ($totals[$base][$row->marked] ?? 0) + $row->song_count;
            }
        }
        $votes = [];
        foreach ($totals as $word => $readings) {
            foreach ($readings as $marked => $count) {
                $votes[] = ['word' => $word, 'marked' => $marked, 'song_count' => $count];
            }
        }
        $this->counts[$language] += compact('original', 'fallback', 'excluded', 'split', 'orphan', 'resolved');
        $this->replace($songs, $history);
        $this->replace($candidates, $votes);
    }

    private function replace(string $table, array $rows): void
    {
        DB::table($table)->delete();
        foreach (array_chunk($rows, 70) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Use shrang:restore-pronunciation with the verified snapshot.');
    }
};
