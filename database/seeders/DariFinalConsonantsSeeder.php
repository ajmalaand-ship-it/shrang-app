<?php

namespace Database\Seeders;

use App\Services\Pashto\WordDictionary;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class DariFinalConsonantsSeeder extends Seeder
{
    private const READINGS = [
        'صبح' => ['صُبْح', 'سُبْح'],
        'روح' => ['رُوح', 'رُوح'],
        'صلح' => ['صُلْح', 'سُلْح'],
        'فتح' => ['فَتْح', 'فَتْح'],
        'شمع' => ['شَمْع', 'شَمْءْ'],
        'شروع' => ['شُروع', 'شُرو'],
    ];

    public function run(): void
    {
        $dictionary = new WordDictionary('fa_af');
        DB::transaction(function () use ($dictionary): void {
            foreach (self::READINGS as $word => [$marked, $sung]) {
                if (! DB::table('dari_words')->where('word', $word)->lockForUpdate()->first()) {
                    $dictionary->save($word, $marked, singAs: $sung);
                }
            }
        });
    }
}
