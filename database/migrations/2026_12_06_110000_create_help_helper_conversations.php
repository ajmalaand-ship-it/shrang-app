<?php

use App\Services\HelpHelperSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_helper_conversations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->date('day');
            $table->char('audience', 64);
            $table->char('viewer', 64);
            $table->text('question');
            $table->text('answer')->nullable();
            $table->string('status', 16)->default('pending');
            $table->foreignId('help_article_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('handed_off')->default(false);
            $table->boolean('helpful')->nullable();
            $table->unsignedInteger('estimated_microusd')->nullable();
            $table->timestamps();
            $table->index(['day', 'audience']);
            $table->index('created_at');
        });
        DB::table('admin_settings')->insertOrIgnore([
            'key' => HelpHelperSettings::KEY, 'value' => json_encode(HelpHelperSettings::DEFAULTS),
            'cast' => 'json', 'group' => 'support', 'label' => 'Shrang helper', 'is_public' => false,
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('help_helper_conversations');
        DB::table('admin_settings')->where('key', HelpHelperSettings::KEY)->delete();
    }
};
