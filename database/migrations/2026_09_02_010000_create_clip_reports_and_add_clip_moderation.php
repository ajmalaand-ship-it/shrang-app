<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clip_reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('reporter_user_id')->index();
            $table->uuid('reported_clip_id')->index();
            $table->string('reason', 32);
            $table->text('details')->nullable();
            $table->string('status', 16)->default('pending')->index();
            $table->string('open_dedupe_key', 64)->nullable()->unique();
            $table->uuid('reviewed_by_admin_id')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->uuid('resolved_by_admin_id')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->string('decision', 32)->nullable();
            $table->text('moderator_note')->nullable();
            $table->uuid('restored_by_admin_id')->nullable();
            $table->timestamp('restored_at')->nullable();
            $table->string('restore_reason', 1000)->nullable();
            $table->timestamps();
        });

        Schema::table('clips', function (Blueprint $table): void {
            $table->string('moderation_status', 16)->default('active')->index();
            $table->uuid('moderation_report_id')->nullable();
            $table->uuid('moderated_by_admin_id')->nullable();
            $table->string('moderation_reason', 1000)->nullable();
            $table->timestamp('moderated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clips', function (Blueprint $table): void {
            $table->dropIndex(['moderation_status']);
            $table->dropColumn(['moderation_status', 'moderation_report_id', 'moderated_by_admin_id', 'moderation_reason', 'moderated_at']);
        });
        Schema::dropIfExists('clip_reports');
    }
};
