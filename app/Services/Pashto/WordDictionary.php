<?php

namespace App\Services\Pashto;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WordDictionary
{
    public const WORD = '/\p{L}[\p{L}\p{M}]*(?:[\x{200C}\x{200D}]+\p{L}[\p{L}\p{M}]*)*/u';

    public static function plain(string $word): string
    {
        return self::foldFinalZwarakai(preg_replace(Marks::MARKS, '', Marks::normaliseZwarakai($word)));
    }

    public static function normalise(string $word): string
    {
        $word = preg_replace('/[\s\p{Z}\x{200C}\x{0640}]+/u', '', strtr($word, ['ك' => 'ک', 'ى' => 'ی'])) ?? $word;

        return Marks::normaliseZwarakai($word);
    }

    public static function key(string $word): string
    {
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
        foreach (['final-vowel-jazm' => 'rule 1 (jazm on a final vowel)', 'zer-before-e' => 'rule 2 (zer before ې)'] as $id => $label) {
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
        $words = [...array_map(self::plain(...), $tokens), ...array_map(self::key(...), $tokens)];
        foreach (array_unique($words) as $word) {
            if (str_ends_with($word, 'ه')) {
                $stem = mb_substr($word, 0, -1);
                $words[] = $stem.'ۀ';
                $words[] = $stem."ه\u{0654}";
            }
        }

        return DB::table('pashto_words')->whereIn('word', array_unique($words))->get(['word', 'marked', 'source'])
            ->sortBy(fn ($row) => [$row->source === 'admin', $row->word === self::key($row->word)])
            ->keyBy(fn ($row) => self::key($row->word))->map(function ($row) {
                $row->marked = Marks::normaliseZwarakai($row->marked);

                return (array) $row;
            })->all();
    }

    public function apply(string $text, array $dictionary): string
    {
        return preg_replace_callback(self::WORD, fn ($match) => $dictionary[self::key($match[0])]['marked'] ?? $match[0], $text);
    }

    public function save(string $word, string $marked, ?string $existingWord = null): string
    {
        $plain = self::key($word);
        $version = self::key($marked);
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
        if ($plain === '' || array_filter(mb_str_split($plain), fn ($letter) => ! Marks::isLetter($letter))) {
            throw ValidationException::withMessages(['word' => 'Enter one word using Pashto letters.']);
        }

        $key = $existingWord ?? $plain;
        DB::table('pashto_words')->upsert(
            [['word' => $key, 'marked' => Marks::normaliseZwarakai($marked), 'source' => 'admin', 'created_at' => now(), 'updated_at' => now()]],
            ['word', 'source'], ['marked', 'updated_at'],
        );

        return $key;
    }

    public function backToLearned(string $word, bool $expectLearned = true): void
    {
        DB::transaction(function () use ($word, $expectLearned): void {
            $rows = DB::table('pashto_words')->where('word', $word);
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

    public function waiting(): Builder
    {
        return DB::table('pashto_word_candidates as candidate')->whereNotExists(fn ($query) => $query
            ->selectRaw('1')->from('pashto_words as entry')->whereColumn('entry.word', 'candidate.word'));
    }

    public function approve(string $word, string $marked): void
    {
        DB::transaction(function () use ($word, $marked): void {
            if (! $this->waiting()->where('candidate.word', $word)->where('candidate.marked', $marked)->exists()
                || ! DB::table('pashto_words')->insertOrIgnore([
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

    public function recordSong(string $job, ?string $original, string $preSwapText, array $used = []): int
    {
        $fingerprint = self::poemFingerprint($original);
        $readings = [];
        foreach (self::words(Clean::apply($preSwapText)) as $marked) {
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
                if ($marked === null && ! $used) {
                    continue;
                }

                if ($marked !== null) {
                    DB::table('pashto_word_candidates')->insertOrIgnore(['word' => $word, 'marked' => $marked]);
                    DB::table('pashto_word_candidates')->where('word', $word)->lockForUpdate()->get();
                }

                $key = ['generation_job_id' => $job, 'word' => $word];
                $added = DB::table('pashto_word_songs')->insertOrIgnore([...$key, 'marked' => $marked, 'used' => $used, 'poem_fingerprint' => $fingerprint]);
                if (! $added) {
                    $row = DB::table('pashto_word_songs')->where($key);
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
        $candidates = DB::table('pashto_word_candidates')->where('word', $word);
        $candidates->lockForUpdate()->get();
        $observations = DB::table('pashto_word_songs')->where('word', $word)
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
            DB::table('pashto_word_candidates')->upsert(
                [['word' => $word, 'marked' => $marked, 'song_count' => count($fingerprints)]],
                ['word', 'marked'], ['song_count'],
            );
        }
        $top = $candidates->orderByDesc('song_count')->orderBy('marked')->limit(2)->lockForUpdate()->get();
        $winner = $top->first();
        $learned = ['word' => $word, 'source' => 'learned'];
        if ($winner === null || $winner->song_count < 3 || $winner->song_count <= ($top[1]->song_count ?? 0)) {
            DB::table('pashto_words')->where($learned)->delete();

            return;
        }

        DB::table('pashto_words')->upsert([[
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
