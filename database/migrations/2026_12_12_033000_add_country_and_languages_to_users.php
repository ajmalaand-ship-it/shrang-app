<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->char('signup_country', 2)->nullable();
            $table->char('last_country', 2)->nullable();
            $table->date('country_checked_on')->nullable();
            $table->string('interface_language', 12)->nullable();
            $table->string('main_song_language', 12)->nullable();
            $table->string('browser_language', 35)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'signup_country', 'last_country', 'country_checked_on',
            'interface_language', 'main_song_language', 'browser_language',
        ]));
    }
};
