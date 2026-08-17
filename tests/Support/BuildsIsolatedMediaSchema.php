<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

trait BuildsIsolatedMediaSchema
{
    protected function rebuildIsolatedMediaSchema(): void
    {
        if (
            config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
        ) {
            throw new RuntimeException('Media privacy tests require SQLite in-memory.');
        }

        Schema::dropAllTables();

        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('preferred_language', 10)->default('en');
            $table->string('locale', 10)->default('en');
            $table->integer('credit_balance')->default(0);
            $table->string('role')->default('user');
            $table->boolean('is_active')->default(true);
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('clips', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('title');
            $table->text('lyrics_input')->nullable();
            $table->string('language', 10)->default('en');
            $table->string('script_direction')->default('ltr');
            $table->string('status')->default('draft');
            $table->string('visibility')->default('private');
            $table->json('ai_metadata')->nullable();
            $table->string('cover_image_key')->nullable();
            $table->string('slug')->nullable()->unique();
            $table->boolean('allow_download')->default(true);
            $table->boolean('lyrics_public')->default(false);
            $table->timestamps();
        });

        Schema::create('media_assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('clip_id');
            $table->uuid('user_id');
            $table->uuid('generation_job_id')->nullable();
            $table->string('type');
            $table->string('storage_disk');
            $table->string('storage_key');
            $table->string('cdn_url')->nullable();
            $table->string('mime_type')->nullable();
            $table->bigInteger('file_size_bytes')->default(0);
            $table->integer('duration_seconds')->nullable();
            $table->integer('width')->nullable();
            $table->integer('height')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_temp')->default(false);
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('generation_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('clip_id')->nullable();
            $table->string('job_class')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('clip_likes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('clip_id');
            $table->uuid('user_id')->nullable();
            $table->string('guest_token')->nullable();
        });

        Schema::create('clip_stats', function (Blueprint $table): void {
            $table->uuid('clip_id')->primary();
            $table->unsignedBigInteger('play_count')->default(0);
            $table->unsignedBigInteger('download_count')->default(0);
            $table->unsignedBigInteger('like_count')->default(0);
        });
    }
}
