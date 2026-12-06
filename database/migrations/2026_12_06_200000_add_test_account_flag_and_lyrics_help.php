<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LINE = '30-second songs work best with short lyrics. For longer lyrics, choose 60 seconds.';

    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('is_test')->default(false));
        $article = DB::table('help_articles')->where('slug', 'lyrics-not-accepted')->where('locale', 'en');
        $body = $article->value('body');
        if (is_string($body) && ! str_contains($body, self::LINE)) {
            $article->update(['body' => rtrim($body)."\n\n".self::LINE]);
        }
        // Account independently verified as test-marked in the owner-approved diagnosis.
        DB::table('users')->where('id', 'like', '01a065ba%')->where('role', 'user')->whereRaw('lower(name) like ?', ['%test%'])->update(['is_test' => true]);
    }

    public function down(): void
    {
        $article = DB::table('help_articles')->where('slug', 'lyrics-not-accepted')->where('locale', 'en');
        $body = $article->value('body');
        if (is_string($body) && str_ends_with($body, "\n\n".self::LINE)) {
            $article->update(['body' => substr($body, 0, -strlen("\n\n".self::LINE))]);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_test'));
    }
};
