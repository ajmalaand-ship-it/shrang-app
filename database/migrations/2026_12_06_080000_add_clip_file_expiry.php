<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clips', function (Blueprint $table): void {
            $table->timestamp('file_retention_reset_at')->nullable();
            $table->boolean('file_retention_exempt')->default(false);
            $table->timestamp('file_expiry_started_at')->nullable();
            $table->timestamp('files_expired_at')->nullable();
            $table->timestamp('file_expiry_reminded_at')->nullable();
            $table->json('file_expiry_manifest')->nullable();
        });
        DB::table('admin_settings')->insertOrIgnore([
            'key' => 'file_expiry', 'cast' => 'json', 'group' => 'media', 'label' => 'File expiry active',
            'is_public' => false, 'value' => '{"enabled":false,"keep_days":90,"reminder_days":7,"activated_at":null}',
        ]);
        Schema::create('file_expiry_reminders', function (Blueprint $table): void {
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->date('sent_on');
            $table->primary(['user_id', 'sent_on']);
        });
    }

    public function down(): void
    {
        DB::table('admin_settings')->whereIn('key', ['file_expiry', 'file_expiry_run_state'])->delete();
        Schema::dropIfExists('file_expiry_reminders');
        Schema::table('clips', fn (Blueprint $table) => $table->dropColumn([
            'file_retention_reset_at', 'file_retention_exempt', 'file_expiry_started_at',
            'files_expired_at', 'file_expiry_reminded_at', 'file_expiry_manifest',
        ]));
    }
};
