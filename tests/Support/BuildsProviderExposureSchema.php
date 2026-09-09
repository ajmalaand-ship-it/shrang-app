<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait BuildsProviderExposureSchema
{
    protected function buildProviderExposureSchema(): void
    {
        $this->assertIsolatedTestDatabase();
        Schema::create('admin_settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->string('value');
        });
        (require base_path('database/migrations/2026_05_24_134033_create_ai_usage_logs_table.php'))->up();
        (require base_path('database/migrations/2026_09_09_120000_add_provider_exposure_accounting.php'))->up();
        config(['logging.default' => 'null']);
    }
}
