<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 100);
            $table->string('email', 254);
            $table->char('email_hash', 64);
            $table->char('ip_hash', 64);
            $table->string('user_agent', 512)->nullable();
            $table->string('subject', 80);
            $table->text('message');
            $table->text('song_link')->nullable();
            $table->json('account_context')->nullable();
            $table->string('status', 12)->default('new');
            $table->text('admin_note')->nullable();
            $table->string('owner_mail_id', 100)->nullable();
            $table->string('confirmation_mail_id', 100)->nullable();
            $table->timestamps();
            $table->index(['ip_hash', 'created_at']);
            $table->index(['email_hash', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_messages');
    }
};
