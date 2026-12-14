<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('music_lab_songs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('admin_id')->index();
            $table->uuid('legacy_clip_id')->nullable()->unique();
            $table->char('exposure_key', 64)->unique();
            $table->string('title');
            $table->string('language', 10);
            $table->mediumText('source');
            $table->unsignedInteger('seconds');
            $table->unsignedInteger('measured_seconds')->nullable();
            $table->string('storage_key')->nullable();
            $table->char('checksum', 64)->nullable();
            $table->string('status', 20);
            $table->timestamps();
            $table->index('created_at');
        });
    }
};
