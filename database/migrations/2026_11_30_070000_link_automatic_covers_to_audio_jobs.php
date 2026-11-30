<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generation_jobs', function (Blueprint $t) {
            $t->uuid('parent_generation_job_id')->nullable()->index();
            $t->timestamp('audio_saved_at')->nullable();
            $t->unsignedInteger('cover_sequence')->nullable();
            $t->unique(['parent_generation_job_id', 'cover_sequence'], 'automatic_cover_sequence_unique');
        });
    }

    public function down(): void
    {
        Schema::table('generation_jobs', function (Blueprint $t) {
            $t->dropIndex(['parent_generation_job_id']);
            $t->dropUnique('automatic_cover_sequence_unique');
            $t->dropColumn(['parent_generation_job_id', 'audio_saved_at', 'cover_sequence']);
        });
    }
};
