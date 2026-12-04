<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('harakat_readings', function (Blueprint $table) {
            $table->id();
            $table->string('base_word', 64);
            $table->char('base_key', 64)->index();
            $table->string('reading', 192);
            $table->char('reading_key', 64)->unique();
            $table->string('source', 8);
            $table->unsignedInteger('times_seen')->default(0);
            $table->unsignedInteger('times_used')->default(0)->index();
            $table->string('status', 20);
            $table->timestamp('last_used')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('harakat_readings');
    }
};
