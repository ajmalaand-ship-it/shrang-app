<?php

namespace App\Http\Controllers\Admin;

use App\Services\Pashto\WordDictionary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

trait PronunciationWordActions
{
    private function wordRevision(object $entry): string
    {
        $values = $entry instanceof Collection
            ? $entry->map(fn ($row) => [$row->word, $row->marked, $row->song_count])
            : collect([$entry->word, $entry->source, $entry->typed_word, $entry->marked, $entry->sing_as, $entry->updated_at]);

        return WordDictionary::snapshot($values);
    }

    private function undoKey(Request $request, string $token): string
    {
        return 'pronunciation:'.$this->language().':'.$request->user()->id.':'.$token;
    }

    private function checkWord(bool $valid): void
    {
        if (! $valid) {
            throw ValidationException::withMessages(['word' => __('admin_pronunciation.stale_word')]);
        }
    }

    public function wordActions(Request $request): JsonResponse
    {
        $data = $request->validate([
            'operation' => ['required', Rule::in(['approve', 'remove', 'block', 'correct'])],
            'items' => ['required', 'array', 'min:1', $request->input('operation') === 'correct' ? 'max:1' : 'max:50'],
            'items.*' => ['required', 'array'],
            'items.*.word' => ['required', 'string', 'max:80', 'distinct:strict'],
            'items.*.revision' => ['required', 'string', 'size:64'],
            'items.*.marked' => ['nullable', 'string', 'max:300'],
            'items.*.sing_as' => ['nullable', 'string', 'max:300'],
        ]);
        $dictionary = $this->dictionary();
        $items = collect($data['items'])->sortBy('word', SORT_STRING);
        $this->checkWord($items->uniqueStrict(fn ($item) => $dictionary->baseForm($item['word']))->count() === $items->count());
        $operation = $data['operation'];
        $token = $operation === 'remove' ? Str::uuid()->toString() : null;

        return DB::transaction(function () use ($request, $dictionary, $items, $operation, $token) {
            $undo = $updates = [];
            foreach ($items as $item) {
                $word = $item['word'];
                $rows = DB::table($dictionary->table())->where('word', $word);
                $entries = (clone $rows)->lockForUpdate()->get();
                $entry = $entries->firstWhere('source', 'admin') ?? $entries->firstWhere('source', WordDictionary::SUGGESTED) ?? $entries->first();
                $votes = DB::table($dictionary->table('word_candidates'))->where('word', $word)->where('song_count', '>', 0);
                $choices = $entry ? null : (clone $votes)->orderByDesc('song_count')->orderBy('marked')->lockForUpdate()->get();
                $this->checkWord(($entry ? $entry->source !== WordDictionary::NOT_GUIDED : $choices->isNotEmpty())
                    && $this->wordRevision($entry ?? $choices) === $item['revision']);
                // Legacy spellings may not be canonical. Do not apply an action to a different key.
                $this->checkWord($word === $dictionary->baseForm($word));
                $this->checkWord($entry ? $dictionary->existing($word)?->word === $word : ! $dictionary->existing($word));
                $before = $entry ? (array) $entry : ['word' => $word, 'source' => 'waiting', 'readings' => $choices->toArray()];
                $typed = $entry->typed_word ?? $word;

                switch ($operation) {
                    case 'approve':
                        if ($entry?->source === 'admin') {
                            continue 2;
                        }
                        if (! $entry) {
                            $marked = $item['marked'] ?? null;
                            if (! $marked) {
                                throw ValidationException::withMessages(['word' => __('admin_pronunciation.choose_vote')]);
                            }
                            $dictionary->approve($word, $marked);
                        } elseif ($entry->source === WordDictionary::SUGGESTED) {
                            $dictionary->reviewSuggestion($word, true);
                        } else {
                            $dictionary->save($typed, $entry->marked, $word, $entry->sing_as);
                        }
                        $verb = 'approved';
                        break;
                    case 'correct':
                        $dictionary->save($typed, $item['marked'] ?? null, $word, $item['sing_as'] ?? null,
                            $entry?->source === WordDictionary::SUGGESTED);
                        $verb = 'corrected';
                        break;
                    case 'block':
                        $dictionary->removeGuidance($word);
                        $verb = 'not_guided';
                        break;
                    case 'remove':
                        // Retain song observations. A future recount can learn the word again.
                        $counts = (clone $votes)->lockForUpdate()->pluck('song_count', 'marked')->all();
                        $undo[] = ['word' => $word, 'rows' => $entries->map(fn ($row) => (array) $row)->all(), 'counts' => $counts];
                        $rows->delete();
                        $votes->update(['song_count' => 0]);
                        $verb = 'removed';
                        break;
                }

                $after = $operation === 'remove' ? null : $rows->orderBy('source')->first();
                $this->auditChange($request, 'word.'.$verb, "{$verb} {$word}", $before, $after ? (array) $after : null);
                if ($after && $operation !== 'block') {
                    $updates[] = [
                        'word' => $word, 'source' => $after->source, 'marked' => $after->marked,
                        'sing_as' => $after->sing_as, 'revision' => $this->wordRevision($after),
                    ];
                }
            }
            if ($undo) {
                // A later removal supersedes any older Undo, even if the word is absent again.
                $keys = [$this->undoKey($request, $token) => $undo];
                foreach ($undo as $item) {
                    $keys[$dictionary->table().':removed:'.$item['word']] = $token;
                }
                if (! Cache::putMany($keys, 10)) {
                    throw new \RuntimeException('Could not prepare undo.');
                }
            }
            $warnings = $operation === 'correct' && $this->language() === 'ps'
                ? WordDictionary::adminWarnings($updates[0]['marked']) : [];

            return response()->json(['card' => 'dictionary', 'updates' => $updates, 'undo' => $token,
                'message' => $warnings ? 'Saved. Note: this breaks '.implode(' and ', $warnings).'.' : __('admin_pronunciation.row_saved')]);
        }, 3);
    }

    public function undoRemoval(Request $request): JsonResponse
    {
        $token = $request->validate(['token' => ['required', 'uuid']])['token'];
        $key = $this->undoKey($request, $token);
        $dictionary = $this->dictionary();

        return Cache::lock($key.':lock', 10)->block(2, function () use ($request, $key, $dictionary, $token) {
            $undo = Cache::get($key);
            if (! $undo) {
                throw ValidationException::withMessages(['token' => __('admin_pronunciation.expired')]);
            }
            DB::transaction(function () use ($request, $dictionary, $undo, $token) {
                foreach ($undo as $item) {
                    $word = $item['word'];
                    $rows = DB::table($dictionary->table())->where('word', $word);
                    $this->checkWord(! (clone $rows)->lockForUpdate()->first() && ! $dictionary->existing($word));
                    $this->checkWord(Cache::get($dictionary->table().':removed:'.$word) === $token);
                    $votes = DB::table($dictionary->table('word_candidates'))->where('word', $word);
                    $this->checkWord(! (clone $votes)->where('song_count', '>', 0)->lockForUpdate()->first());
                    if ($item['rows']) {
                        DB::table($dictionary->table())->insert($item['rows']);
                    }
                    foreach ($item['counts'] as $marked => $count) {
                        $this->checkWord((clone $votes)->where('marked', $marked)->update(['song_count' => $count]) === 1);
                    }
                    $after = $item['rows'][0] ?? ['word' => $word, 'source' => 'waiting', 'readings' => $item['counts']];
                    $this->auditChange($request, 'word.undo_removal', "restored {$word}", null, $after);
                }
            }, 3);
            Cache::forget($key);

            return response()->json(['card' => 'dictionary', 'message' => __('admin_pronunciation.row_restored')]);
        });
    }
}
