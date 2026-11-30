<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            // Append only: preserve every existing enum value and row.
            DB::statement("ALTER TABLE ai_usage_logs MODIFY capability ENUM('song','bed','voice','cover','transcribe','lyrics') NOT NULL");
        } else {
            Schema::table('ai_usage_logs', function (Blueprint $table) {
                $table->enum('capability', ['song', 'bed', 'voice', 'cover', 'transcribe', 'lyrics'])->change();
            });
        }
        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->string('model', 100)->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Lyrics usage history is additive; rollback application code without deleting usage data.');
    }
};
