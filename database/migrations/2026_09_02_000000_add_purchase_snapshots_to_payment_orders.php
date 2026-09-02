<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_orders', function (Blueprint $table): void {
            $table->integer('purchased_credits')->nullable()->after('currency');
            $table->string('package_name_snapshot')->nullable()->after('purchased_credits');
        });
    }

    public function down(): void
    {
        Schema::table('payment_orders', function (Blueprint $table): void {
            $table->dropColumn(['purchased_credits', 'package_name_snapshot']);
        });
    }
};
