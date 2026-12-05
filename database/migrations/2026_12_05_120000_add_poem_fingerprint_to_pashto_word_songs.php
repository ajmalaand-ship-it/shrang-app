<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pashto_word_songs', function (Blueprint $table): void {
            $table->char('poem_fingerprint', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pashto_word_songs', function (Blueprint $table): void {
            $table->dropColumn('poem_fingerprint');
        });
    }
};
