<?php

use App\Services\SignupBonusService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signup_bonus_state', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->timestamp('started_at');
        });
        DB::table('signup_bonus_state')->insert(['id' => 1, 'started_at' => now()]);
        Schema::create('signup_bonus_inboxes', function (Blueprint $table) {
            $table->char('email_hash', 64)->primary();
        });
        Schema::create('signup_bonus_decisions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->char('ip_hash', 64)->nullable();
            $table->string('outcome', 24);
            $table->timestamp('created_at');
            $table->index(['outcome', 'created_at']);
            $table->index(['ip_hash', 'outcome', 'created_at'], 'bonus_ip_window');
        });
        Schema::table('users', function (Blueprint $table) {
            // All existing accounts are handled, irrespective of verification/balance.
            $table->string('signup_bonus_status', 24)->default('legacy');
            $table->char('signup_bonus_ip_hash', 64)->nullable();
        });
        DB::table('users')->select(['id', 'email'])->orderBy('id')->chunkById(200, function ($users) {
            foreach ($users as $user) {
                DB::table('signup_bonus_inboxes')->insertOrIgnore([
                    'email_hash' => app(SignupBonusService::class)->emailHash($user->email),
                ]);
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Retain anti-abuse history; disable the bonus through Admin pricing instead.');
    }
};
