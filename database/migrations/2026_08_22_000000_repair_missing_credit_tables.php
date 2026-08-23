<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('credit_reservations')) {
            Schema::create('credit_reservations', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('user_id');
                $table->uuid('generation_job_id');
                $table->integer('amount');
                $table->enum('status', ['held', 'committed', 'released', 'expired'])->default('held');
                $table->timestamp('expires_at');
                $table->timestamp('committed_at')->nullable();
                $table->timestamp('released_at')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('credit_transactions')) {
            Schema::create('credit_transactions', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('user_id');
                $table->uuid('payment_order_id')->nullable();
                $table->enum('type', ['debit', 'credit', 'refund', 'manual_adjust']);
                $table->integer('amount');
                $table->string('reason');
                $table->uuid('reference_id')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                $table->timestamp('created_at');
            });
        }
    }

    public function down(): void
    {
        // Forward-only repair: rollback must never remove pre-existing or repaired credit data.
    }
};
