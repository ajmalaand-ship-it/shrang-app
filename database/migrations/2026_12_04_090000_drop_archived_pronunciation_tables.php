<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('harakat_readings');
        Schema::dropIfExists('language_hints');
    }

    public function down(): void
    {
        throw new RuntimeException('Restore the archived pronunciation tables from the verified pre-removal backups.');
    }
};
