<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('provider_spend_days', function (Blueprint $table) {
            $table->date('utc_day')->primary();
        });
        Schema::create('provider_exposures', function (Blueprint $table) {
            $table->char('request_key', 64)->primary();
            $table->date('utc_day')->index();
            $table->string('provider', 32);
            $table->string('model', 100);
            $table->unsignedInteger('billable_count');
            $table->unsignedBigInteger('authorized_micro_usd');
            $table->decimal('settled_cost_usd', 14, 6)->nullable();
            $table->char('currency', 3);
            $table->string('pricing_reference');
            $table->string('state', 16)->index();
            $table->timestamps();
        });
        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->char('provider_exposure_key', 64)->nullable()->index();
        });
    }

    public function down(): void
    {
        // Financial exposure history must not be discarded by a routine rollback.
        throw new RuntimeException('Provider exposure history requires an explicitly reviewed rollback.');
    }
};
