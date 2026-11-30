<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $defaults = ['credit_cost_song_30' => 6, 'credit_cost_song_60' => 8, 'credit_cost_song_180' => 10, 'credit_cost_bed' => 6, 'credit_cost_cover_new' => 3, 'credit_cost_reel' => 0, 'reel_daily_limit' => 10, 'free_tier_bonus' => 28];
            $before = [];
            foreach ($defaults as $key => $value) {
                $before[$key] = DB::table('admin_settings')->where('key', $key)->value('value');
                DB::table('admin_settings')->updateOrInsert(['key' => $key], ['value' => (string) $value, 'cast' => 'int', 'group' => 'pricing', 'label' => __('ui.pricing_labels.'.$key), 'is_public' => false, 'updated_at' => now()]);
            }
            DB::table('audit_logs')->insert(['actor_type' => 'system', 'action' => 'pricing.owner_approved.applied', 'target_type' => 'pricing', 'before' => json_encode($before), 'after' => json_encode($defaults), 'created_at' => now()]);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Pricing/financial audit history requires an explicitly approved rollback.');
    }
};
