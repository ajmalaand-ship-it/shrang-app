<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('terms_version_accepted', 32)->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
        });

        Schema::table('clips', function (Blueprint $table): void {
            $table->boolean('allow_shrang_feature')->default(false);
        });

        DB::table('admin_settings')->insertOrIgnore([
            ['key' => 'new_legal_pages_live', 'value' => '0', 'cast' => 'bool', 'group' => 'general', 'label' => 'New legal pages live'],
            ['key' => 'terms_version', 'value' => '2026-12', 'cast' => 'string', 'group' => 'general', 'label' => 'Legal terms version'],
        ]);
    }

    public function down(): void
    {
        DB::table('admin_settings')->whereIn('key', ['new_legal_pages_live', 'terms_version'])->delete();
        Schema::table('clips', fn (Blueprint $table) => $table->dropColumn('allow_shrang_feature'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['terms_version_accepted', 'terms_accepted_at']));
    }
};
