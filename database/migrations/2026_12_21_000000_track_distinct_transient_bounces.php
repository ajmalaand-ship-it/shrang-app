<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_suppressions', function (Blueprint $table) {
            $table->char('first_transient_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('email_suppressions', function (Blueprint $table) {
            $table->dropColumn('first_transient_hash');
        });
    }
};
