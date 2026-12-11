<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_gifts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('payment_order_id')->unique()->constrained('payment_orders')->restrictOnDelete();
            $table->foreignUuid('buyer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('recipient_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('recipient_email')->nullable();
            $table->string('recipient_email_hash', 64)->nullable();
            $table->text('sender_name')->nullable();
            $table->text('message')->nullable();
            $table->string('locale', 5);
            $table->string('status', 12)->nullable();
            $table->timestamp('confirmed_at')->nullable()->index();
            $table->timestamp('notified_at')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();
            $table->index(['buyer_id', 'created_at']);
            $table->index(['recipient_email_hash', 'status']);
            $table->index(['recipient_id', 'seen_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_gifts');
    }
};
