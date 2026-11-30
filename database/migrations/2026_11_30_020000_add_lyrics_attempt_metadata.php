<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->string('finish_reason', 40)->nullable();
            $table->unsignedInteger('thinking_tokens')->nullable();
            $table->unsignedTinyInteger('attempt_number')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Lyrics attempt history is additive; rollback application code without deleting usage data.');
    }
};
