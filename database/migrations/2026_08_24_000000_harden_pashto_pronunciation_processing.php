<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('language_hints', function (Blueprint $table): void {
            $table->string('match_mode', 20)->default('word')->after('word');
            $table->string('replacement_text', 500)->nullable()->after('phoneme_hint');
            $table->string('source_reference', 500)->nullable()->after('notes');
        });
        Schema::table('generation_jobs', function (Blueprint $table): void {
            $table->json('request_metadata')->nullable()->after('provider_response');
        });
    }

    public function down(): void
    {
        Schema::table('generation_jobs', fn (Blueprint $table) => $table->dropColumn('request_metadata'));
        Schema::table('language_hints', fn (Blueprint $table) => $table->dropColumn(['match_mode', 'replacement_text', 'source_reference']));
    }
};
