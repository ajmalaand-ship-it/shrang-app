<?php

use App\Services\AdminSettingsService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(AdminSettingsService::class)->setPricing('free_tier_bonus', 20, null, 'system');
    }

    public function down(): void
    {
        throw new RuntimeException('Signup pricing audit history requires an explicitly approved rollback.');
    }
};
