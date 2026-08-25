<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('language_hints', function (Blueprint $table): void {
            $table->string('review_status', 20)->default('draft')->after('is_active');
            $table->string('provenance_type', 40)->default('experimental')->after('review_status');
            $table->string('dialect_scope', 40)->default('general')->after('provenance_type');
            $table->timestamp('reviewed_at')->nullable()->after('dialect_scope');
            $table->uuid('reviewed_by')->nullable()->after('reviewed_at');
            $table->text('review_note')->nullable()->after('reviewed_by');
        });
    }

    public function down(): void
    {
        Schema::table('language_hints', fn (Blueprint $table) => $table->dropColumn([
            'review_status', 'provenance_type', 'dialect_scope', 'reviewed_at', 'reviewed_by', 'review_note',
        ]));
    }
};
