<?php

use App\Services\Pashto\WordDictionary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['ps', 'fa_af'] as $language) {
            $dictionary = new WordDictionary($language);
            $name = $dictionary->table();
            if (! Schema::hasTable($name)) {
                continue;
            }
            $mysql = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true);
            if (! Schema::hasColumn($name, 'base_form')) {
                Schema::table($name, function (Blueprint $table) use ($mysql) {
                    $column = $table->string('base_form', 80)->nullable();
                    if ($mysql) {
                        $column->collation('utf8mb4_bin');
                    }
                    $table->unsignedInteger('legacy_slot')->default(0);
                    $table->string('learned_marked', 300)->nullable();
                });
            }

            // Slot zero is the only slot used by new readings. Number only
            // pre-existing collisions, leaving all original fields untouched.
            DB::transaction(function () use ($name, $dictionary) {
                $slots = [];
                $rows = DB::table($name)->orderBy('source')->orderBy('word')->lockForUpdate()->get();
                foreach ($rows as $row) {
                    $base = $dictionary->baseForm($row->typed_word ?? $row->word);
                    $slot = $slots[$base] ?? 0;
                    $slots[$base] = $slot + 1;
                    DB::table($name)->where(['word' => $row->word, 'source' => $row->source])
                        ->update(['base_form' => $base, 'legacy_slot' => $slot]);
                }
            });
            if (! Schema::hasIndex($name, ['base_form', 'legacy_slot'])) {
                Schema::table($name, function (Blueprint $table) use ($mysql) {
                    if ($mysql) {
                        $table->string('base_form', 80)->collation('utf8mb4_bin')->nullable(false)->change();
                    }
                    $table->unique(['base_form', 'legacy_slot']);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['pashto_words', 'dari_words'] as $name) {
            if (Schema::hasColumn($name, 'base_form')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->dropUnique(['base_form', 'legacy_slot']);
                    $table->dropColumn(['base_form', 'legacy_slot', 'learned_marked']);
                });
            }
        }
    }
};
