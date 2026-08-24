<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('language_hints')
            ->where('language_code', 'ps')
            ->whereIn('word', ['ښ', 'ږ', 'ټ', 'ډ', 'ڼ'])
            ->update(['match_mode' => 'character']);
    }

    public function down(): void
    {
        DB::table('language_hints')
            ->where('language_code', 'ps')
            ->whereIn('word', ['ښ', 'ږ', 'ټ', 'ډ', 'ڼ'])
            ->update(['match_mode' => 'word']);
    }
};
