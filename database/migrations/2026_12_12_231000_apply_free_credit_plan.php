<?php

use App\Models\AdminSetting;
use App\Services\AdminSettingsService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $previous = AdminSetting::where('key', 'free_tier_bonus')->lockForUpdate()->value('value');
            $start = AdminSetting::firstOrCreate(['key' => AdminSettingsService::FREE_PLAN_START], [
                'value' => json_encode(['started_at' => now()->timestamp, 'previous_bonus' => (int) $previous], JSON_THROW_ON_ERROR),
                'cast' => 'json', 'group' => 'pricing',
                'label' => 'Free credit plan start', 'is_public' => false,
            ]);
            if ($start->wasRecentlyCreated) {
                $settings = app(AdminSettingsService::class);
                $settings->setPricing('free_tier_bonus', 14, null, 'system');
                DB::afterCommit(fn () => $settings->flush(AdminSettingsService::FREE_PLAN_START));
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Changing the free credit plan requires owner approval.');
    }
};
