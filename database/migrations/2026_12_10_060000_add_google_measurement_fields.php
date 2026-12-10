<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_orders', function (Blueprint $table): void {
            $table->boolean('google_purchase_pending')->default(false);
            $table->index(['user_id', 'google_purchase_pending'], 'payment_google_pending_index');
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->json('first_campaign')->nullable();
            $table->boolean('google_signup_pending')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('payment_orders', function (Blueprint $table): void {
            $table->dropIndex('payment_google_pending_index');
            $table->dropColumn('google_purchase_pending');
        });
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['first_campaign', 'google_signup_pending']));
    }
};
