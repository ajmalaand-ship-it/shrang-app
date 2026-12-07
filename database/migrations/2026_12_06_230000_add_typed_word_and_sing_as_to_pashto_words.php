<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pashto_words', function (Blueprint $table): void {
            $table->string('typed_word', 80)->nullable();
            $table->string('sing_as', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pashto_words', fn (Blueprint $table) => $table->dropColumn(['typed_word', 'sing_as']));
    }
};
