<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reminder_settings', function (Blueprint $t) {
            $t->id();
            $t->boolean('sending_enabled')->default(false);
            $t->unsignedInteger('cap')->default(200);
            $t->json('enabled');
            $t->json('texts');
            $t->string('address')->nullable();
            $t->dateTime('cutoff')->nullable();
        });
        DB::table('reminder_settings')->insert(['id' => 1, 'enabled' => '["verify_reminder","first_song"]', 'texts' => '{}']);
        Schema::create('email_sends', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('user_id');
            $t->string('type', 32);
            $t->string('reference', 64);
            $t->char('recipient', 64);
            $t->string('provider_id')->nullable()->unique();
            $t->dateTime('reserved_at')->index();
            foreach (['sent', 'delivered', 'opened', 'clicked', 'unsubscribed', 'bounced'] as $event) {
                $t->dateTime($event.'_at')->nullable();
            }
            $t->unique(['user_id', 'type', 'reference']);
            $t->index(['user_id', 'reserved_at']);
        });
        Schema::create('email_suppressions', function (Blueprint $t) {
            $t->string('identity', 70)->primary();
            $t->string('reason');
            $t->dateTime('created_at');
        });
    }

    public function down(): void
    {
        foreach (['email_suppressions', 'email_sends', 'reminder_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
