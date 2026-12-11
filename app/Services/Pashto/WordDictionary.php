<?php

namespace App\Services\Pashto;

use App\Services\ShowcaseSearch;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WordDictionary
{
    public const WORD = '/\p{L}[\p{L}\p{M}]*(?:[\x{200C}\x{200D}]+\p{L}[\p{L}\p{M}]*)*/u';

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

    private function markedText(string $text): string
    {
        return $this->language === 'fa_af' ? $text : Marks::normaliseZwarakai($text);
    }

    public static function plain(string $word): string
    {
        return self::foldFinalZwarakai(preg_replace(Marks::MARKS, '', Marks::normaliseZwarakai($word)));
    }

    public static function normalise(string $word): string
    {
        $word = preg_replace('/[\s\p{Z}\x{200C}\x{0640}]+/u', '', strtr($word, ['ك' => 'ک', 'ى' => 'ی'])) ?? $word;

        return Marks::normaliseZwarakai($word);
    }

    public static function key(string $word, string $language = 'ps'): string
    {
        if ($language === 'fa_af') {
            return strtr(preg_replace('/[\p{M}\x{0640}]/u', '', $word) ?? $word, ['ك' => 'ک', 'ي' => 'ی', 'ى' => 'ی']);
        }

        return self::foldFinalZwarakai(preg_replace('/[\x{064B}-\x{0652}\x{0670}]/u', '', self::normalise($word)) ?? $word);
    }

    private static function foldFinalZwarakai(string $word): string
    {
        return str_ends_with($word, 'ۀ') ? mb_substr($word, 0, -1).'ه' : $word;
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

    public function lookup(string $text): array
    {
        $tokens = self::words($text);
        $words = array_map($this->wordKey(...), $tokens);
        if ($this->language === 'ps') {
            $words = [...array_map(self::plain(...), $tokens), ...$words];
        }
        foreach (array_unique($words) as $word) {
            if ($this->language === 'ps' && str_ends_with($word, 'ه')) {
                $stem = mb_substr($word, 0, -1);
                $words[] = $stem.'ۀ';
                $words[] = $stem."ه\u{0654}";
            }
        }

        return $this->withoutNotGuided(DB::table($this->table('words').' as reading')
            ->where('reading.source', '!=', self::NOT_GUIDED)->whereIn('reading.word', array_unique($words)), 'reading.word')
            ->get(['word', 'marked', 'source', 'sing_as'])
            ->sortBy(fn ($row) => [match ($row->source) {
                'admin' => 2, self::SUGGESTED => 1, default => 0,
            }, $row->word === $this->wordKey($row->word)])
            ->keyBy(fn ($row) => $this->wordKey($row->word))->map(function ($row) {
                $row->marked = $this->markedText($row->marked);
                if ($row->sing_as === null) {
                    unset($row->sing_as);
                }

                return (array) $row;
            })->all();
    }

    public function apply(string $text, array $dictionary): string
    {
        return preg_replace_callback(self::WORD, function (array $match) use ($dictionary): string {
            $entry = $dictionary[$this->wordKey($match[0])] ?? null;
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
        $plain = $this->wordKey($word);
        if ($this->language === 'fa_af' ? ! self::isDariWord($word)
            : ($plain === '' || array_filter(mb_str_split($plain), fn ($letter) => ! Marks::isLetter($letter)))) {
            throw ValidationException::withMessages(['word' => $this->language === 'fa_af' ? __('admin_pronunciation.one_word') : 'Enter one word using Pashto letters.']);
        }
        if ($singAs !== null && (self::words($singAs) !== [$singAs]
            || array_filter(mb_str_split($this->wordKey($singAs)), fn ($letter) => ! Marks::isLetter($letter)
                && ! ($this->language === 'fa_af' && $letter === 'ۆ')
                && ! ($this->language === 'fa_af' && in_array($letter, ["\u{200C}", "\u{200D}"], true)))
            || Clean::withoutTatweel($singAs) !== $singAs)) {
            throw ValidationException::withMessages(['sing_as' => $this->language === 'fa_af' ? __('admin_pronunciation.one_spelling') : 'Enter one Pashto spelling without spaces, punctuation or tatweel.']);
        }

        $marked = $marked === null || trim($marked) === '' ? trim($word) : $marked;
        $version = $this->wordKey($marked);
        if ($this->language === 'fa_af' && Marks::additions($word, $marked, strict: true) === null) {
            throw ValidationException::withMessages(['marked' => __('admin_pronunciation.same_letters')]);
        }
        if ($plain !== $version) {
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
        $key = $existingWord ?? $plain;
        DB::transaction(function () use ($word, $key, $marked, $singAs, $suggestion): void {
            $this->ensureGuided($key);
            $source = $suggestion && $this->language === 'fa_af' ? self::SUGGESTED : 'admin';
            $suggested = DB::table($this->table())->where(['word' => $key, 'source' => self::SUGGESTED]);
            if ($source === self::SUGGESTED && $suggested->lockForUpdate()->first() === null) {
                throw ValidationException::withMessages(['word' => __('admin_pronunciation.suggestion_changed')]);
            }
            DB::table($this->table('words'))->upsert(
                [[
                    'word' => $key, 'typed_word' => $word, 'marked' => $this->markedText($marked),
                    'sing_as' => $singAs, 'source' => $source, 'created_at' => now(), 'updated_at' => now(),
                ]],
                ['word', 'source'], ['typed_word', 'marked', 'sing_as', 'updated_at'],
            );
            if ($this->language === 'fa_af' && $source === 'admin') {
                $suggested->delete();
            }
        }, 3);

        return $key;
    }

    public function reviewSuggestion(string $word, bool $approve): void
    {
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
            }
        }, 3);
    }

    public function backToLearned(string $word, bool $expectLearned = true): void
    {
        DB::transaction(function () use ($word, $expectLearned): void {
            $rows = DB::table($this->table('words'))->where('word', $word);
            $sources = (clone $rows)->lockForUpdate()->pluck('source');
            if (! $sources->contains('admin')) {
                throw ValidationException::withMessages(['word' => 'This admin word is no longer in the dictionary.']);
            }
            if ($sources->contains('learned') !== $expectLearned) {
                throw ValidationException::withMessages(['word' => $expectLearned
                    ? 'This word has no learned version. Use Delete word to remove it.'
                    : 'A learned version exists. Use Back to learned to keep it.']);
            }
            $rows->where('source', 'admin')->delete();
        }, 3);
    }

    public function withoutNotGuided(Builder $query, string $column): Builder
    {
        if ($this->language === 'fa_af') {
            return $query->whereNotExists(fn (Builder $blocked) => $blocked->selectRaw('1')
                ->from($this->table().' as blocked')->where('blocked.source', self::NOT_GUIDED)
                ->whereColumn('blocked.word', $column));
        }

        [$expression, $bindings] = app(ShowcaseSearch::class)->expression($query->getConnection(), $column);

        return $query->whereNotExists(fn (Builder $blocked) => $blocked->selectRaw('1')
            ->from($this->table('words').' as blocked')
            ->where('blocked.source', self::NOT_GUIDED)
            ->whereRaw("blocked.word = $expression", $bindings));
    }

    private function isNotGuided(string $word): bool
    {
        return DB::table($this->table('words'))->where('word', ($this->language === 'fa_af' ? $this->wordKey($word) : ShowcaseSearch::normalize($word)))
            ->where('source', self::NOT_GUIDED)->lockForUpdate()->first(['word']) !== null;
    }

    private function ensureGuided(string $word): void
    {
        if ($this->isNotGuided($word)) {
            throw ValidationException::withMessages(['word' => 'Undo this word in Not guided before adding it again.']);
        }
    }

    public function removeGuidance(string $word): void
    {
        $key = ($this->language === 'fa_af' ? $this->wordKey($word) : ShowcaseSearch::normalize($word));
        if ($key === '' || self::words($word) !== [$word] || array_filter(mb_str_split($key), fn ($letter) =>
            ! Marks::isLetter($letter) && ! in_array($letter, ["\u{200C}", "\u{200D}"], true))) {
            throw ValidationException::withMessages(['word' => $this->language === 'fa_af' ? __('admin_pronunciation.one_word') : 'Choose a valid Pashto word.']);
        }

        DB::transaction(function () use ($key, $word): void {
            $rows = DB::table($this->table('words'));
            $rows->insertOrIgnore([
                'word' => $key, 'source' => self::NOT_GUIDED, 'marked' => '', 'typed_word' => $word,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            [$expression, $bindings] = app(ShowcaseSearch::class)->expression($rows->getConnection(), 'word');
            $readings = $rows->whereIn('source', ['admin', 'learned', ...($this->language === 'fa_af' ? [self::SUGGESTED] : [])]);
            $matches = $this->language === 'fa_af'
                ? [$key]
                : (clone $readings)->whereRaw("$expression = ?", [...$bindings, $key])->distinct()->pluck('word');
            $readings->whereIn('word', $matches)->delete();
        }, 3);
    }

    public function restoreGuidance(string $word): void
    {
        DB::table($this->table('words'))->where('word', ($this->language === 'fa_af' ? $this->wordKey($word) : ShowcaseSearch::normalize($word)))->where('source', self::NOT_GUIDED)->delete();
    }

    public function waiting(): Builder
    {
        return $this->withoutNotGuided(DB::table($this->table('word_candidates').' as candidate')->whereNotExists(fn ($query) => $query
            ->selectRaw('1')->from($this->table('words').' as entry')->whereColumn('entry.word', 'candidate.word')), 'candidate.word');
    }

    public function approve(string $word, string $marked): void
    {
        DB::transaction(function () use ($word, $marked): void {
            $this->ensureGuided($word);
            if (! $this->waiting()->where('candidate.word', $word)->where('candidate.marked', $marked)->exists()
                || ! DB::table($this->table('words'))->insertOrIgnore([
                    'word' => $word, 'marked' => $marked, 'source' => 'admin',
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

    public function recordSong(string $job, ?string $original, string $preSwapText, array $used = [], ?string $fullPoem = null): int
    {
        if ($this->language === 'ps' && ! PoemLearningLanguage::looksPashto($fullPoem ?? $original)) {
            return 0;
        }

        $fingerprint = self::poemFingerprint($this->language === 'fa_af' ? ($fullPoem ?? $original) : $original);
        $readings = [];
        foreach (self::words(Clean::apply($preSwapText)) as $marked) {
            if ($this->language === 'fa_af') {
                $word = preg_replace(Marks::MARKS, '', $marked);
                $key = $this->wordKey($word);
                if (mb_strlen($key) <= 80 && mb_strlen($marked) <= 300 && $marked !== $word
                    && self::isDariWord($word)
                    && Marks::additions($word, $marked, strict: true)) {
                    $readings[$key][strtr($marked, ['ك' => 'ک', 'ي' => 'ی', 'ى' => 'ی'])] = true;
                }
                continue;
            }
            $word = self::plain($marked);
            $score = Completeness::measure($word, $marked);
            if (self::valid($word, $marked) && $score['vocalized_letters'] === $score['eligible_letters']) {
                $readings[$word][$marked] = true;
            }
        }

        $usedWords = array_column($used, 'word', 'word');
        $words = array_unique([...array_keys($readings), ...array_keys($usedWords)]);
        sort($words, SORT_STRING);

        return DB::transaction(function () use ($job, $fingerprint, $words, $readings, $usedWords): int {
            $observations = 0;
            foreach ($words as $word) {
                $variants = $readings[$word] ?? [];
                // Conflicting readings within one song cannot cast a vote.
                $marked = count($variants) === 1 ? array_key_first($variants) : null;
                $used = isset($usedWords[$word]);
                if (($marked === null && ! $used) || $this->isNotGuided($word)) {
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

    public function recountWord(string $word): void
    {
        if ($this->isNotGuided($word)) {
            return;
        }
        $candidates = DB::table($this->table('word_candidates'))->where('word', $word);
        $candidates->lockForUpdate()->get();
        $observations = DB::table($this->table('word_songs'))->where('word', $word)
            ->whereNotNull('marked')->lockForUpdate()->get(['marked', 'poem_fingerprint']);
        $poems = [];
        foreach ($observations as $observation) {
            $poems[$observation->marked] ??= [];
            if ($observation->poem_fingerprint !== null) {
                $poems[$observation->marked][$observation->poem_fingerprint] = true;
            }
        }

        // The existing counter column now stores distinct poem totals.
        (clone $candidates)->update(['song_count' => 0]);
        foreach ($poems as $marked => $fingerprints) {
            DB::table($this->table('word_candidates'))->upsert(
                [['word' => $word, 'marked' => $marked, 'song_count' => count($fingerprints)]],
                ['word', 'marked'], ['song_count'],
            );
        }
        $top = $candidates->orderByDesc('song_count')->orderBy('marked')->limit(2)->lockForUpdate()->get();
        $winner = $top->first();
        $learned = ['word' => $word, 'source' => 'learned'];
        if ($winner === null || $winner->song_count < 3 || $winner->song_count <= ($top[1]->song_count ?? 0)) {
            DB::table($this->table('words'))->where($learned)->delete();

            return;
        }

        DB::table($this->table('words'))->upsert([[
            ...$learned, 'marked' => $winner->marked, 'seen_count' => $winner->song_count,
            'created_at' => now(), 'updated_at' => now(),
        ]], ['word', 'source'], ['marked', 'seen_count', 'updated_at']);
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
