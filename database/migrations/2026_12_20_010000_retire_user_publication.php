<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('feature_permission_reviews');
        Schema::dropIfExists('file_expiry_reminders');
        DB::table('admin_settings')->where('key', 'feature_permission_grace_started_at')->delete();
        $settings = DB::table('admin_settings')->where('key', 'file_expiry');
        if ($json = $settings->value('value')) {
            $options = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            unset($options['reminder_days'], $options['keep_days']);
            $settings->update(['value' => json_encode($options, JSON_THROW_ON_ERROR)]);
        }
        // file_retention_reset_at records withdrawal, the start of the private period.
        Schema::table('clips', fn ($table) => $table->dropColumn([
            'allow_shrang_feature', 'file_expiry_reminded_at', 'file_retention_exempt',
        ]));
    }

    public function down(): void
    {
        throw new RuntimeException('Restore the pre-retirement database backup to recover permission history.');
    }
};
