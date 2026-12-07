<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Connection;

final class ShowcaseSearch
{
    private const LETTERS = ['ي' => 'ی', 'ې' => 'ی', 'ۍ' => 'ی', 'ك' => 'ک', 'ۀ' => 'ه', 'ة' => 'ه'];

    private const MARKS = '[\p{M}ـ]';

    public function apply(Builder $query, string $search): void
    {
        $this->match($query->getQuery(), $search, ['clips.title', 'clips.lyrics_input'], waveAlias: true);
    }

    public function match(QueryBuilder $query, string $search, array $columns, bool $waveAlias = false): void
    {
        $term = trim(self::normalize($search));
        if ($term === '') {
            return;
        }

        // Also accept the spelling supplied for the Pashto wave lyric.
        $alternate = $waveAlias ? preg_replace('/(?<!\p{L})خپی(?!\p{L})/u', 'څپی', $term) : $term;
        $terms = array_unique([$term, $alternate]);
        $connection = $query->getConnection();
        $query->where(function (QueryBuilder $match) use ($connection, $terms, $columns): void {
            foreach ($columns as $column) {
                [$expression, $bindings] = $this->expression($connection, $column);
                foreach ($terms as $value) {
                    $pattern = '%'.strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                    $match->orWhereRaw("$expression LIKE ? ESCAPE '!'", [...$bindings, $pattern]);
                }
            }
        });
    }

    public static function normalize(string $value): string
    {
        return strtr(preg_replace('/'.self::MARKS.'/u', '', $value), self::LETTERS);
    }

    public function expression(Connection $connection, string $column): array
    {
        if ($connection->getDriverName() === 'sqlite') {
            $connection->getPdo()->sqliteCreateFunction(
                'shrang_showcase_normalize',
                fn (?string $value) => $value === null ? null : self::normalize($value),
                1,
            );

            return ["shrang_showcase_normalize($column)", []];
        }

        $expression = "REGEXP_REPLACE($column, ?, '')";
        $bindings = [self::MARKS];
        foreach (self::LETTERS as $from => $to) {
            $expression = "REPLACE($expression, ?, ?)";
            array_push($bindings, $from, $to);
        }

        return [$expression, $bindings];
    }
}
