<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reel_daily_usage', function (Blueprint $t) {
            $t->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $t->date('utc_day');
            $t->unsignedInteger('used')->default(0);
            $t->primary(['user_id', 'utc_day']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Daily usage history requires a reviewed rollback.');
    }
};
