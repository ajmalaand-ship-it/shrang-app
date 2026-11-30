<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generation_jobs', function (Blueprint $table) {
            // NULL on historical jobs: never invent historical stage transitions.
            $table->string('progress_stage', 16)->nullable();
            $table->longText('retry_request')->nullable();
            $table->index(['status', 'completed_at'], 'generation_progress_timing_index');
        });
    }

    public function down(): void
    {
        Schema::table('generation_jobs', function (Blueprint $table) {
            $table->dropIndex('generation_progress_timing_index');
            $table->dropColumn(['progress_stage', 'retry_request']);
        });
    }
};
