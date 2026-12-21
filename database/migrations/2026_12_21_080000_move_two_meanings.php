<?php

use App\Services\AdminSettingsService;
use App\Services\Pashto\TwoMeanings;
use App\Services\Pashto\WordDictionary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $dictionary = new WordDictionary('ps');
            $meanings = new TwoMeanings($dictionary);
            foreach ([
                'خوله' => ['خُوله' => 'mouth', 'خَوله' => 'sweat'],
                'ملا' => ['مُلا' => 'mullah', 'مْلا' => 'back'],
            ] as $word => $versions) {
                $entry = DB::table('pashto_words')->where('word', $word)->lockForUpdate()->first();
                if (($entry->source ?? null) !== WordDictionary::NOT_GUIDED) {
                    $dictionary->removeGuidance($word);
                } elseif ($entry->review_readings) {
                    continue;
                }
                $readings = [];
                foreach ($versions as $marked => $hint) {
                    $readings[] = compact('marked', 'hint');
                }
                $meanings->save($word, $readings, true);
            }

            $settings = DB::table('admin_settings')->where('key', 'pashto_pronunciation');
            $config = json_decode($settings->lockForUpdate()->value('value') ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $rule = '32fb2e52-0c2e-4a35-b723-a13cae3f01a3';
            if (isset($config['rules'][$rule])) {
                unset($config['rules'][$rule]);
                $settings->update(['value' => json_encode($config, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            }
        }, 3);
        app(AdminSettingsService::class)->flush('pashto_pronunciation');
    }
};
