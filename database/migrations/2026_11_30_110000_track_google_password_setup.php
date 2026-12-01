<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // NULL preserves unknown historical state; never infer it from a password hash.
            $table->boolean('has_login_password')->nullable();
            $table->timestamp('password_reminder_dismissed_at')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Retain password-state and reminder preferences during code rollback.');
    }
};
