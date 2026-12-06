<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feature_permission_reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('clip_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('source', 12);
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('expired_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_permission_reviews');
    }
};
