<?php

namespace Database\Seeders;

use App\Services\Pashto\WordDictionary;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

final class KabuliDariSeeder extends Seeder
{
    public function run(): void
    {
        $dictionary = new WordDictionary('fa_af');
        $lines = file(database_path('data/kabuli-dari-approved.tsv'), FILE_IGNORE_NEW_LINES);
        array_shift($lines); // Column names

        DB::transaction(function () use ($dictionary, $lines): void {
            foreach ($lines as $line) {
                [$word, $marked, $sound, $group, $hint] = explode("\t", $line);
                if (strtr($hint, ['ې' => 'ی', 'ۆ' => 'و']) !== $marked
                    || substr_count($hint, 'ې') !== substr_count($sound, 'ē')
                    || substr_count($hint, 'ۆ') !== substr_count($sound, 'ō')
                    || ! in_array($group, range(1, 8))) {
                    throw new UnexpectedValueException("Invalid Kabuli reading for {$word}");
                }

                // Preserve every existing source, including learned and blocked words.
                if (DB::table('dari_words')->where('word', $dictionary->wordKey($word))->lockForUpdate()->first()) {
                    continue;
                }
                $dictionary->save($word, $marked, singAs: $hint);
            }
        });
    }
}
