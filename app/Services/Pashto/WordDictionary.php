<?php

namespace App\Services\Pashto;

use App\Models\GenerationJob;
use App\Services\GenerationOutcome;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WordDictionary
{
    public const WORD = '/\p{L}[\p{L}\p{M}]*(?:[\x{200C}\x{200D}]+\p{L}[\p{L}\p{M}]*)*/u';

    public const MIN_POEMS = 3;

    public const REVIEW = 'review';

    public const NOT_GUIDED = 'blocked';

    public const SUGGESTED = 'suggest';

    public function __construct(private readonly string $language = 'ps') {}

    public function table(string $suffix = 'words'): string
    {
        return ($this->language === 'fa_af' ? 'dari_' : 'pashto_').$suffix;
    }

    public function wordKey(string $word): string
    {
        return self::key($word, $this->language);
    }

    public function baseForm(string $word): string
    {
        return $this->wordKey($word);
    }

    // Preserve Pashto letter distinctions in both bare keys and marked votes.
    public function comparison(string $text): string
    {
        return self::spelling($text, $this->language);
    }

    private static function spelling(string $text, string $language): string
    {
        $letters = ['ك' => 'ک'];
        if ($language === 'fa_af') {
            $letters += ['ي' => 'ی', 'ى' => 'ی', 'ة' => 'ه'];
        }

        $text = strtr(preg_replace('/[\p{Cf}\x{0640}]/u', '', $text), $letters);

        return $language === 'ps' ? self::foldInternalYeh($text) : $text;
    }

    private static function foldInternalYeh(string $text): string
    {
        // A vowel mark after a final yeh does not make it medial.
        return preg_replace('/ي(?=[\p{M}\p{Cf}\x{0640}]*\p{L})/u', 'ی', $text);
    }

    private static function identity(string $word, string $language): string
    {
        $word = Marks::normaliseZwarakai(self::spelling($word, $language));

        return preg_replace('/[\p{M}\s\p{Z}]+/u', '', $word);
    }

    private function readings(string $word): Builder
    {
        return DB::table($this->table())->where('source', '!=', self::NOT_GUIDED)
            ->where(fn ($q) => $q->where('base_form', $this->baseForm($word))->orWhere('word', $word));
    }

    public function existing(string $word): ?object
    {
        return $this->readings($word)->orderByRaw("CASE source WHEN 'admin' THEN 0 WHEN 'suggest' THEN 1 ELSE 2 END")
            ->orderByRaw('CASE WHEN word = ? THEN 0 ELSE 1 END', [$this->wordKey($word)])
            ->lockForUpdate()->first();
    }

    private function duplicate(object $entry): never
    {
        throw ValidationException::withMessages([
            'word' => __('admin_pronunciation.already', [
                'saved' => $entry->typed_word ?? $entry->word, 'sung' => $entry->sing_as ?? $entry->marked,
            ]),
            'existing_word' => $entry->word,
            'existing_source' => $entry->source === self::SUGGESTED ? 'learned' : $entry->source,
        ]);
    }

    public function importWord(string $word, string $marked, string $sung): ?string
    {
        if ($this->isNotGuided($word)) {
            return $word;
        }
        try {
            $this->save($word, $marked, singAs: $sung);
        } catch (ValidationException $error) {
            if (isset($error->errors()['existing_word'])) {
                return $error->errors()['word'][0];
            }
            throw $error;
        }

        return null;
    }

    public function duplicateGroups(): \Illuminate\Support\Collection
    {
        $bases = DB::table($this->table())->select('base_form')->where('source', '!=', self::NOT_GUIDED)
            ->groupBy('base_form')->havingRaw('COUNT(*) > 1');

        $legacy = DB::table($this->table())->whereIn('base_form', $bases)->where('source', '!=', self::NOT_GUIDED)
            ->orderBy('base_form')->orderBy('word')->orderBy('source')->get()->groupBy('base_form');

        foreach (DB::table($this->table())->where('source', self::REVIEW)->orderByDesc('updated_at')->get() as $row) {
            $legacy->put($row->word, collect(json_decode($row->review_readings, false, flags: JSON_THROW_ON_ERROR)));
        }

        return $legacy;
    }

    public static function snapshot(\Illuminate\Support\Collection $rows): string
    {
        return hash('sha256', json_encode($rows->values(), JSON_THROW_ON_ERROR));
    }

    public function keep(string $word, string $source, string $snapshot): void
    {
        DB::transaction(function () use ($word, $source, $snapshot) {
            $query = $this->readings($word);
            $rows = (clone $query)->orderBy('word')->orderBy('source')->lockForUpdate()->get();
            if ($rows->count() === 1 && $rows->first()->source === self::REVIEW) {
                $versions = collect(json_decode($rows->first()->review_readings, false, flags: JSON_THROW_ON_ERROR));
                $chosen = $versions->first(fn ($row) => $row->word === $word && $row->source === $source);
                if (!$chosen || !hash_equals(self::snapshot($versions), $snapshot)) {
                    throw ValidationException::withMessages(['word' => __('admin_pronunciation.changed')]);
                }
                $query->update([
                    'source' => $source === self::NOT_GUIDED ? $source : 'admin',
                    'typed_word' => $chosen->typed_word ?? $chosen->word,
                    'marked' => $chosen->marked, 'sing_as' => $chosen->sing_as,
                    'learned_marked' => $source === 'learned' ? $chosen->marked : $chosen->learned_marked,
                    'seen_count' => $chosen->seen_count, 'review_readings' => null, 'updated_at' => now(),
                ]);

                return;
            }
            $keep = $rows->first(fn ($row) => $row->word === $word && $row->source === $source);
            if (!$keep || $rows->count() < 2 || !hash_equals(self::snapshot($rows), $snapshot)) {
                throw ValidationException::withMessages(['word' => __('admin_pronunciation.changed')]);
            }
            $query->where(fn ($q) => $q->where('word', '!=', $word)->orWhere('source', '!=', $source))->delete();
            DB::table($this->table())->where(compact('word', 'source'))->update(['source' => 'admin']);
        });
    }

    private function markedText(string $text): string
    {
        return $this->language === 'fa_af' ? $text : Marks::normaliseZwarakai($text);
    }

    public static function plain(string $word): string
    {
        return self::key($word);
    }

    public static function normalise(string $word): string
    {
        $word = preg_replace('/[\s\p{Z}\x{200C}\x{0640}]+/u', '', strtr($word, ['ك' => 'ک', 'ى' => 'ی'])) ?? $word;

        return Marks::normaliseZwarakai($word);
    }

    public static function key(string $word, string $language = 'ps'): string
    {
        return self::identity($word, $language);
    }

    public static function adminWarnings(string $marked): array
    {
        $marked = self::normalise($marked);
        $warnings = [];
        foreach ([
            'final-vowel-jazm' => 'rule 1 (jazm on a final vowel)',
            'zer-before-e' => 'rule 2 (zer before ې)',
            PronunciationRules::ZWARAKAI => 'rule 3 (zabar before final ۀ)',
        ] as $id => $label) {
            if (Harakat::withoutDisallowedMarks($marked, [$id => ['enabled' => true]]) !== $marked) {
                $warnings[] = $label;
            }
        }

        return $warnings;
    }

    public static function words(string $text): array
    {
        preg_match_all(self::WORD, $text, $matches);

        return $matches[0];
    }

    // Preserve an approved spelling only where ordinary cleanup would lose its key.
    public function preserveReadings(string $raw, string $clean, array $safety): string
    {
        if (!($safety['spelling'] ?? true) || !preg_match('/[ےھہى]/u', $raw)) {
            return $clean;
        }
        $tokens = self::words(($safety['tatweel'] ?? true) ? Clean::withoutTatweel($raw) : $raw);
        if (count($tokens) !== count(self::words($clean))) {
            return $clean;
        }
        $entries = $this->lookup($raw);
        $index = 0;

        return preg_replace_callback(self::WORD, function ($match) use ($entries, $tokens, &$index, $safety) {
            $token = $tokens[$index++];
            $key = $this->wordKey($token);

            return isset($entries[$key]) && $key !== $this->wordKey($match[0])
                && Clean::apply($token, $safety) === $match[0] ? $token : $match[0];
        }, $clean);
    }

    public function lookup(string $text): array
    {
        $tokens = self::words($text);
        $keys = array_unique(array_map($this->wordKey(...), $tokens));
        $bases = array_unique(array_map($this->baseForm(...), $keys));
        $rows = $this->withoutNotGuided(DB::table($this->table().' as reading')
            ->whereIn('reading.source', $this->language === 'fa_af' ? ['admin', self::SUGGESTED] : ['admin'])
            ->where(fn ($q) => $q->whereIn('reading.base_form', $bases)->orWhereIn('reading.word', $bases)), 'reading.word')
            ->get(['reading.*'])
            ->groupBy(fn ($row) => $row->base_form ?? $this->baseForm($row->word));
        $result = [];
        foreach ($keys as $key) {
            $group = $rows->get($this->baseForm($key));
            if (!$group) {
                continue;
            }
            // The review JSON on a suggestion records source agreement, never an Admin decision.
            $row = $group->firstWhere('source', 'admin') ?? $group->first(function ($candidate) {
                $proof = json_decode($candidate->review_readings ?? 'null', true)['kabuli'] ?? null;
                return ($proof['status'] ?? '') === 'verified' && ($proof['marked'] ?? null) === $candidate->marked
                    && $candidate->sing_as === null;
            });
            if ($row) {
                $result[$key] = array_filter([
                    'word' => $row->word,
                    'typed_word' => ($row->typed_word ?? $row->word) === $row->word ? null : $row->typed_word,
                    'marked' => $this->markedText($row->marked),
                    'source' => $row->source, 'sing_as' => $row->sing_as,
                    ...($row->source === self::SUGGESTED ? ['verified' => true] : []),
                    ...($row->source === self::SUGGESTED && substr_count($row->marked, 'ی') === 1
                        && str_contains(json_decode($row->review_readings, true)['kabuli']['latin'] ?? '', 'ē')
                        ? ['open_yeh' => true] : []),
                ], fn ($value) => $value !== null);
            }
        }

        return $result;
    }

    public function apply(string $text, array $dictionary, ?string $original = null): string
    {
        $source = self::words($original ?? $text);
        $index = 0;
        return preg_replace_callback(self::WORD, function (array $match) use ($dictionary, $source, &$index): string {
            $entry = $dictionary[$this->wordKey($source[$index++] ?? $match[0])] ?? null;
            if ($entry === null || (($entry['source'] ?? null) === self::SUGGESTED && $entry['marked'] === $entry['word'])) {
                return $match[0];
            }

            return $entry['marked'];
        }, $text);
    }

    private static function isDariWord(string $word): bool
    {
        return self::words($word) === [$word]
            && preg_match('/\A[آاأإؤئءبپتثجچحخدذرزژسشصضطظعغفقکكگلمنوهیيى\x{200C}\x{200D}]+\z/u', $word) === 1;
    }

    public function save(string $word, ?string $marked, ?string $existingWord = null, ?string $singAs = null, bool $suggestion = false): string
    {
        ArabicScript::validate($word);
        if ($singAs !== null) {
            ArabicScript::validate($singAs, 'sing_as');
        }
        if ($existingWord === null || $this->baseForm($existingWord) !== $this->baseForm($word)) {
            if ($row = $this->existing($word)) {
                $this->duplicate($row);
            }
            if ($existingWord !== null) {
                throw ValidationException::withMessages(['word' => 'Use Clear to add a different word.']);
            }
        }
        $plain = $this->baseForm($word);
        $marked = $marked === null || trim($marked) === '' ? trim($word) : $marked;
        $version = $this->baseForm($marked);
        if ($this->language === 'fa_af' && preg_replace('/\p{M}/u', '', $word) !== preg_replace('/\p{M}/u', '', $marked)) {
            throw ValidationException::withMessages(['marked' => __('admin_pronunciation.same_letters')]);
        }
        if ($plain !== $version && ! ($this->language === 'ps' && Marks::additions($plain, $version) !== null)) {
            $letters = mb_str_split($plain);
            $versionLetters = mb_str_split($version);
            $position = 0;
            while (isset($letters[$position], $versionLetters[$position]) && $letters[$position] === $versionLetters[$position]) {
                $position++;
            }
            $expected = $letters[$position] ?? null;
            $actual = $versionLetters[$position] ?? null;
            $reason = match (true) {
                $expected === null => "Your version has an extra letter {$actual}.",
                $actual === null => "Your version is missing the letter {$expected}.",
                default => "Word has {$expected}, your version has {$actual}.",
            };
            throw ValidationException::withMessages(['marked' => $reason]);
        }
        $key = $existingWord === null ? $plain : $this->baseForm($existingWord);
        try {
            DB::transaction(function () use ($word, $key, $marked, $singAs, $suggestion, $existingWord): void {
                if ($existingWord === null) {
                    $existing = DB::table($this->table())->where('word', $key)->lockForUpdate()->first();
                    if ($existing) {
                        $this->duplicate($existing);
                    }
                    if ($this->waiting()->where('candidate.word', $key)->exists()) {
                        $this->duplicate((object) ['word' => $key, 'marked' => '', 'source' => 'waiting']);
                    }
                }
                $this->ensureGuided($key);
                $rows = $this->readings($word)->lockForUpdate()->get();
                $target = $rows->whereStrict('word', $key);
                $current = $target->firstWhere('source', 'admin') ?? $target->firstWhere('source', self::SUGGESTED)
                    ?? $target->first();
                if ($rows->isNotEmpty() && (!$existingWord || !$current)) {
                    $this->duplicate($this->existing($word));
                }
                if ($suggestion && $current?->source !== self::SUGGESTED) {
                    throw ValidationException::withMessages(['word' => __('admin_pronunciation.suggestion_changed')]);
                }
                $values = [
                    'base_form' => $this->baseForm($word), 'typed_word' => $word, 'marked' => $this->markedText($marked),
                    'sing_as' => $singAs, 'source' => $suggestion ? self::SUGGESTED : 'admin', 'updated_at' => now(),
                ];
                if ($this->language === 'fa_af' && $current?->source === self::SUGGESTED && !empty($current->review_readings)) {
                    // Editing an imported reading invalidates its previous evidence.
                    $values['review_readings'] = null;
                }
                if ($current?->source === 'learned') {
                    // Back to learned remains available without adding a second reading.
                    $values['learned_marked'] = $current->marked;
                }
                if ($current) {
                    DB::table($this->table())->where(['word' => $key, 'source' => $current->source])->update($values);
                } else {
                    DB::table($this->table())->insert($values + ['word' => $key, 'created_at' => now()]);
                }
            }, 3);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            if ($row = $this->existing($word)) {
                $this->duplicate($row);
            }
            throw $e;
        }

        return $key;
    }

    public function reviewSuggestion(string $word, bool $approve): void
    {
        $word = $this->baseForm($word);
        DB::transaction(function () use ($word, $approve): void {
            $this->ensureGuided($word);
            $suggestion = DB::table($this->table())->where(['word' => $word, 'source' => self::SUGGESTED]);
            $row = $suggestion->lockForUpdate()->first();
            if ($row === null) {
                throw ValidationException::withMessages(['word' => __('admin_pronunciation.suggestion_changed')]);
            }
            if ($approve) {
                $this->save($row->typed_word ?? $word, $row->marked, $word, $row->sing_as);
            } else {
                $suggestion->delete();
                $this->recountWord($word);
            }
        }, 3);
    }

    public function backToLearned(string $word, bool $expectLearned = true): void
    {
        $word = $this->baseForm($word);
        DB::transaction(function () use ($word, $expectLearned): void {
            $rows = DB::table($this->table('words'))->where('word', $word);
            $sources = (clone $rows)->lockForUpdate()->pluck('source');
            if (! $sources->contains('admin')) {
                throw ValidationException::withMessages(['word' => 'This admin word is no longer in the dictionary.']);
            }
            $previous = (clone $rows)->where('source', 'admin')->value('learned_marked');
            if (($sources->contains('learned') || $previous !== null) !== $expectLearned) {
                throw ValidationException::withMessages(['word' => $expectLearned
                    ? 'This word has no learned version. Use Delete word to remove it.'
                    : 'A learned version exists. Use Back to learned to keep it.']);
            }
            if ($previous !== null && !$sources->contains('learned')) {
                $rows->where('source', 'admin')->update([
                    'source' => 'learned', 'marked' => $previous, 'learned_marked' => null,
                    'typed_word' => null, 'sing_as' => null, 'updated_at' => now(),
                ]);
                return;
            }
            $rows->where('source', 'admin')->delete();
            if (! $sources->contains('learned')) {
                $this->recountWord($word);
            }
        }, 3);
    }

    public function withoutNotGuided(Builder $query, string $column): Builder
    {
        return $query->whereNotExists(fn (Builder $blocked) => $blocked->selectRaw('1')
            ->from($this->table().' as blocked')->where('blocked.source', self::NOT_GUIDED)
            ->whereColumn('blocked.word', $column));
    }

    private function isNotGuided(string $word): bool
    {
        return DB::table($this->table())->where('word', $this->baseForm($word))
            ->where('source', self::NOT_GUIDED)->lockForUpdate()->first(['word']) !== null;
    }

    private function ensureGuided(string $word): void
    {
        if (DB::table($this->table())->where('word', $this->baseForm($word))->where('source', self::REVIEW)->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['word' => __('admin_pronunciation.duplicates')]);
        }
        if ($this->isNotGuided($word)) {
            throw ValidationException::withMessages(['word' => __('admin_pronunciation.already').' · '.__('admin_pronunciation.two')]);
        }
    }

    public function removeGuidance(string $word): void
    {
        $key = $this->baseForm($word);
        ArabicScript::validate($word);

        DB::transaction(function () use ($key, $word): void {
            $this->ensureGuided($key);
            DB::table($this->table())->where('word', $key)->lockForUpdate()->get();
            DB::table($this->table())->where('word', $key)->delete();
            DB::table($this->table())->insert([
                'word' => $key, 'base_form' => $key, 'source' => self::NOT_GUIDED, 'marked' => '', 'typed_word' => $word,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
    }

    public function restoreGuidance(string $word): void
    {
        $word = $this->baseForm($word);
        DB::transaction(function () use ($word) {
            if (DB::table($this->table())->where('word', $word)->where('source', self::NOT_GUIDED)->delete()) {
                $this->recountWord($word);
            }
        }, 3);
    }

    public function verifiedKabuli(): Builder
    {
        return DB::table($this->table())->select('word')->where('source', self::SUGGESTED)
            ->where('review_readings->kabuli->status', 'verified')
            ->whereColumn('review_readings->kabuli->marked', 'marked')->whereNull('sing_as');
    }

    public function waiting(): Builder
    {
        return $this->withoutNotGuided(DB::table($this->table('word_candidates').' as candidate')->where('candidate.song_count', '>', 0)->whereNotExists(fn ($query) => $query
            ->selectRaw('1')->from($this->table('words').' as entry')->whereColumn('entry.word', 'candidate.word')), 'candidate.word');
    }

    public function approve(string $word, string $marked): void
    {
        $word = $this->baseForm($word);
        DB::transaction(function () use ($word, $marked): void {
            $this->ensureGuided($word);
            if ($row = $this->existing($word)) {
                $this->duplicate($row);
            }
            if (! $this->waiting()->where('candidate.word', $word)->where('candidate.marked', $marked)->exists()
                || ! DB::table($this->table('words'))->insertOrIgnore([
                    'word' => $word, 'base_form' => $this->baseForm($word), 'marked' => $marked, 'source' => 'admin',
                    'created_at' => now(), 'updated_at' => now(),
                ])) {
                throw ValidationException::withMessages(['word' => 'This reading is no longer waiting for approval. Reload the list and try again.']);
            }
        }, 3);
    }

    public static function poemFingerprint(?string $original): ?string
    {
        if ($original === null) {
            return null;
        }

        $lines = preg_split('/\R/u', Clean::apply($original));
        $lines = array_map(fn ($line) => trim(preg_replace('/[\s\p{Z}]+/u', ' ', $line)), $lines);
        $poem = implode("\n", array_filter($lines, fn ($line) => $line !== ''));

        return $poem === '' ? null : hash('sha256', $poem);
    }

    /** Only accepted provider chunks are evidence. Unmarked jobs still count dictionary usage. */
    public function recordAI(string $job, ?string $original, array $chunks, array $used = [], ?string $fullPoem = null): int
    {
        $readings = $keys = [];
        foreach ($chunks as $chunk) {
            $input = self::words($chunk['input']);
            $output = self::words($chunk['output']);
            if (count($input) !== count($output)) {
                continue;
            }
            foreach ($output as $i => $marked) {
                // A provider may have changed a letter that was repaired for playback.
                // Never turn the repair (or an unrelated replacement) into a vote.
                $originalWord = $input[$i];
                if ($this->language === 'ps') {
                    $originalWord = self::foldInternalYeh($originalWord);
                    $marked = self::foldInternalYeh($marked);
                }
                if (!Marks::additions($originalWord, $marked, strict: $this->language === 'fa_af')) {
                    continue;
                }
                $readings[] = $marked;
                $keys[] = $this->baseForm($input[$i]);
            }
        }
        return $this->recordSong($job, $original, implode(' ', $readings), $used, $fullPoem, $keys);
    }

    public function recordSong(string $job, ?string $original, string $preSwapText, array $used = [], ?string $fullPoem = null, array $keys = []): int
    {
        if ($this->language === 'ps' && ! PoemLearningLanguage::looksPashto($fullPoem ?? $original)) {
            return 0;
        }

        $fingerprint = self::poemFingerprint($this->language === 'fa_af' ? ($fullPoem ?? $original) : $original);
        $readings = [];
        foreach (self::words(Clean::apply($preSwapText)) as $i => $marked) {
            if ($this->language === 'fa_af') {
                $word = preg_replace(Marks::MARKS, '', $marked);
                $key = $this->baseForm($word);
                if (mb_strlen($key) <= 80 && mb_strlen($marked) <= 300 && $marked !== $word
                    && self::isDariWord($word)
                    && Marks::additions($word, $marked, strict: true)) {
                    $readings[$key][$this->comparison($marked)] = true;
                }
                continue;
            }
            $marked = self::foldInternalYeh($marked);
            $word = self::plain($marked);
            $marked = str_replace(["\u{200C}", "\u{200D}"], '', $marked);
            $score = Completeness::measure($word, $marked);
            if (self::valid($word, $marked) && $score['vocalized_letters'] === $score['eligible_letters']) {
                $readings[$this->baseForm($keys[$i] ?? $word)][$this->comparison($marked)] = true;
            }
        }

        $usedWords = array_fill_keys(array_map($this->baseForm(...), array_column($used, 'word')), true);
        $words = array_unique([...array_keys($readings), ...array_keys($usedWords)]);
        sort($words, SORT_STRING);

        return DB::transaction(function () use ($job, $fingerprint, $words, $readings, $usedWords): int {
            $observations = 0;
            foreach ($words as $word) {
                $variants = $readings[$word] ?? [];
                // Conflicting readings within one song cannot cast a vote.
                $marked = count($variants) === 1 ? array_key_first($variants) : null;
                $used = isset($usedWords[$word]);
                $source = DB::table($this->table())->where('word', $word)->lockForUpdate()->value('source');
                if (in_array($source, ['admin', self::REVIEW], true)) {
                    $marked = null;
                }
                if (($marked === null && ! $used) || $source === self::NOT_GUIDED) {
                    continue;
                }

                if ($marked !== null) {
                    DB::table($this->table('word_candidates'))->insertOrIgnore(['word' => $word, 'marked' => $marked]);
                    DB::table($this->table('word_candidates'))->where('word', $word)->lockForUpdate()->get();
                }

                $key = ['generation_job_id' => $job, 'word' => $word];
                $added = DB::table($this->table('word_songs'))->insertOrIgnore([...$key, 'marked' => $marked, 'used' => $used, 'poem_fingerprint' => $fingerprint]);
                if (! $added) {
                    $row = DB::table($this->table('word_songs'))->where($key);
                    if ($used) {
                        $row->update(['used' => true]);
                    }
                    // Old incomplete jobs may have a usage row without an observation.
                    $added = $marked !== null && $row->whereNull('marked')->update(['marked' => $marked, 'poem_fingerprint' => $fingerprint]);
                }
                if ($added && $marked !== null) {
                    $this->recountWord($word);
                    $observations++;
                }
            }

            return $observations;
        }, 3);
    }

    /** Reconcile imported or re-keyed counters, including words with no surviving evidence. */
    public function recountWaiting(): array
    {
        $promoted = [];
        $hidden = 0;
        $words = $this->waiting()->distinct()->orderBy('candidate.word')->pluck('candidate.word');
        foreach ($words as $word) {
            $result = DB::transaction(function () use ($word) {
                if (DB::table($this->table())->where('word', $word)->lockForUpdate()->first()) {
                    return null;
                }
                $this->recountWord($word);
                $learned = DB::table($this->table())->where('word', $word)->where('source', 'learned')
                    ->first(['word', 'marked', 'seen_count']);

                return $learned ?? ($this->waiting()->where('candidate.word', $word)->exists() ? null : false);
            }, 3);
            if ($result === false) {
                $hidden++;
            } elseif ($result !== null) {
                $promoted[] = $result;
            }
        }
        $waiting = $this->waiting()->distinct()->count('candidate.word');

        return compact('promoted', 'hidden', 'waiting');
    }

    public function recountWord(string $word): void
    {
        $word = $this->baseForm($word);
        if (DB::table($this->table())->where('word', $word)->whereIn('source', ['admin', self::NOT_GUIDED, self::REVIEW])->lockForUpdate()->first()) {
            return;
        }
        $candidates = DB::table($this->table('word_candidates'))->where('word', $word);
        $counts = $candidates->lockForUpdate()->pluck('song_count', 'marked');
        $observations = DB::table($this->table('word_songs'))->where('word', $word)
            ->whereIn('generation_job_id', GenerationOutcome::live(GenerationJob::query())->select('id'))
            ->whereNotNull('marked')->lockForUpdate()->get();
        $poems = [];
        foreach ($observations as $observation) {
            if ($observation->vote_excluded ?? false) {
                continue;
            }
            $poems[$observation->marked] ??= [];
            if ($observation->poem_fingerprint !== null) {
                $poems[$observation->marked][$observation->poem_fingerprint] = true;
            }
        }

        // Keep candidates as history at zero, without rewriting unchanged votes.
        foreach ($counts as $marked => $count) {
            if ($count && ! isset($poems[$marked])) {
                (clone $candidates)->where('marked', $marked)->update(['song_count' => 0]);
            }
        }
        foreach ($poems as $marked => $fingerprints) {
            if ($counts->get($marked) !== count($fingerprints)) {
                DB::table($this->table('word_candidates'))->upsert(
                    [['word' => $word, 'marked' => $marked, 'song_count' => count($fingerprints)]],
                    ['word', 'marked'], ['song_count'],
                );
            }
        }
        $top = $candidates->orderByDesc('song_count')->orderBy('marked')->limit(2)->lockForUpdate()->get();
        $winner = $top->first();
        // Continue counting observations, but never add a competing reading
        // or change an unresolved group behind the owner's back.
        $rows = $this->readings($word)->lockForUpdate()->get();
        if ($rows->count() > 1 || ($rows->isNotEmpty() && ($rows->first()->source !== 'learned' || $rows->first()->word !== $word))) {
            return;
        }
        $learned = ['word' => $word, 'source' => 'learned'];
        if ($winner === null || $winner->song_count < self::MIN_POEMS || $winner->song_count <= ($top[1]->song_count ?? 0)) {
            if ($rows->isNotEmpty()) {
                DB::table($this->table('words'))->where($learned)->delete();
            }

            return;
        }

        $values = ['marked' => $winner->marked, 'seen_count' => $winner->song_count, 'updated_at' => now()];
        if ($rows->isEmpty()) {
            DB::table($this->table())->insertOrIgnore($learned + $values + [
                'base_form' => $this->baseForm($word), 'created_at' => now(),
            ]);
        } elseif ($rows->first()->marked !== $winner->marked || $rows->first()->seen_count !== $winner->song_count) {
            DB::table($this->table())->where($learned)->update($values);
        }
    }

    private static function valid(string $word, string $marked): bool
    {
        return mb_strlen($word) <= 80 && mb_strlen($marked) <= 300
            && self::words($word) === [$word] && Clean::apply($word) === $word
            && self::plain($marked) === $word && self::plain($word) === $word
            && ! preg_match('/\p{M}/u', $word)
            && (str_ends_with($marked, 'ۀ') || (bool) preg_match(Marks::MARKS, $marked))
            && Marks::additions($word, $marked) !== null
            && ! array_filter(mb_str_split($word), fn ($char) => ! Marks::isLetter($char)
                && ! in_array($char, ["ـ", "\u{200C}", "\u{200D}"], true));
    }
}
