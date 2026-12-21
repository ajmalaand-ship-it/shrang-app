<?php

namespace App\Services\Pashto;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TwoMeanings
{
    public function __construct(private readonly WordDictionary $dictionary) {}

    // Blocked rows already exclude the base word from both lookup and learning.
    // Their alternative readings use the dictionary's existing JSON column.
    public function save(string $word, array $readings, bool $editing): void
    {
        $key = $this->dictionary->baseForm($word);
        $seen = [];
        foreach ($readings as $reading) {
            $marked = $reading['marked'];
            $normalized = $this->dictionary->comparison($marked);
            if (WordDictionary::words($marked) !== [$marked] || $this->dictionary->baseForm($marked) !== $key
                || Marks::additions($key, $normalized) === null
                || !preg_match(Marks::MARKS, $marked) || isset($seen[$normalized])
                || trim($reading['hint']) === '') {
                throw ValidationException::withMessages(['readings' => __('admin_pronunciation.invalid_choices')]);
            }
            $seen[$normalized] = true;
        }
        if (count($seen) < 2) {
            throw ValidationException::withMessages(['readings' => __('admin_pronunciation.invalid_choices')]);
        }

        DB::transaction(function () use ($key, $word, $editing, $readings) {
            $row = DB::table($this->dictionary->table())->where('word', $key);
            $current = (clone $row)->lockForUpdate()->first();
            if ($editing && ($current->source ?? null) !== WordDictionary::NOT_GUIDED) {
                throw ValidationException::withMessages(['word' => __('admin_pronunciation.stale_word')]);
            }
            if (!$editing) {
                if ($current) {
                    throw ValidationException::withMessages(['word' => __('admin_pronunciation.already')]);
                }
                $this->dictionary->removeGuidance($word);
            }
            $row->where('source', WordDictionary::NOT_GUIDED)->update([
                'review_readings' => json_encode(array_values($readings), JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
        }, 3);
    }

    public function matching(string $lyrics): array
    {
        $keys = array_unique(array_map($this->dictionary->wordKey(...), WordDictionary::words($lyrics)));
        $choices = [];
        foreach (DB::table($this->dictionary->table())->where('source', WordDictionary::NOT_GUIDED)
            ->whereIn('word', $keys)->get() as $row) {
            if ($row->review_readings ?? null) {
                $choices[$row->word] = json_decode($row->review_readings, true, flags: JSON_THROW_ON_ERROR);
            }
        }

        return $choices;
    }

    public function apply(string $marked, array $choices, array &$log): string
    {
        return preg_replace_callback(WordDictionary::WORD, function ($match) use ($choices, &$log) {
            $key = $this->dictionary->wordKey($match[0]);
            if (!isset($choices[$key])) {
                return $match[0];
            }
            $selected = $choices[$key][0];
            foreach ($choices[$key] as $reading) {
                if ($this->dictionary->comparison($match[0]) === $this->dictionary->comparison($reading['marked'])) {
                    $selected = $reading;
                    break;
                }
            }
            $log[] = ['word' => $key] + $selected;

            return $selected['marked'];
        }, $marked);
    }
}
