<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

trait BuildsIsolatedMediaSchema
{
    protected function withPaidOrder(\App\Models\User $user): \App\Models\User
    {
        \App\Models\PaymentOrder::create([
            'user_id' => $user->id, 'status' => 'paid', 'paid_at' => now(),
            'amount_cents' => 299,
        ]);

        return $user;
    }

    protected function useIsolatedMediaDisks(): void
    {
        $base = sys_get_temp_dir().'/shrang-gate4-tests/'.getmypid().'/'.spl_object_id($this);
        foreach (['public', 'media_private', 'media_temp'] as $disk) {
            Storage::set($disk, Storage::build([
                'driver' => 'local',
                'root' => $base.'/'.$disk,
                'throw' => false,
            ]));
        }
    }

    protected function placeOnDiscover(\App\Models\Clip $clip): void
    {
        $clip->user->forceFill(['is_test' => true])->save();
        \App\Models\ClipFeature::create(['clip_id' => $clip->id, 'featured_by' => $clip->user_id, 'featured_at' => now()]);
    }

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
            $table->boolean('is_test')->default(false);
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

        (require database_path('migrations/2026_11_30_100000_add_signup_bonus_protection.php'))->up();
        (require database_path('migrations/2026_11_30_110000_track_google_password_setup.php'))->up();
        (require database_path('migrations/2026_12_03_060000_add_reel_watermark_preferences_to_users.php'))->up();
        (require database_path('migrations/2026_05_24_133749_create_payment_orders_table.php'))->up();
        (require database_path('migrations/2026_06_01_214236_add_refund_fields_to_payment_orders.php'))->up();

        (require database_path('migrations/2026_11_30_090000_create_reel_daily_usage.php'))->up();

        (require database_path('migrations/2026_12_14_010000_create_music_lab_songs_table.php'))->up();
        Schema::create('clips', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('title');
            $table->text('lyrics_input')->nullable();
            $table->string('language', 10)->default('en');
            $table->string('script_direction')->default('ltr');
            $table->string('status')->default('draft');
            $table->string('visibility')->default('private');
            $table->string('moderation_status')->default('active');
            $table->json('ai_metadata')->nullable();
            $table->string('cover_image_key')->nullable();
            $table->string('slug')->nullable()->unique();
            $table->string('share_token', 32)->nullable()->unique();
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
            $table->string('checksum_sha256', 64)->nullable();
            $table->integer('duration_seconds')->nullable();
            $table->integer('width')->nullable();
            $table->integer('height')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_temp')->default(false);
            $table->string('lifecycle_status')->default('ready');
            $table->text('deletion_error')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('generation_jobs', function (Blueprint $table): void {
            $table->uuid('parent_generation_job_id')->nullable();
            $table->timestamp('audio_saved_at')->nullable();
            $table->unsignedInteger('cover_sequence')->nullable();
            $table->string('progress_stage')->nullable();
            $table->text('retry_request')->nullable();
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('clip_id')->nullable();
            $table->string('job_class')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedTinyInteger('progress_pct')->default(0);
            $table->string('progress_message')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('clip_likes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('clip_id');
            $table->uuid('user_id')->nullable();
            $table->string('guest_token')->nullable();
        });

        Schema::create('clip_reports', function (Blueprint $table): void {
            $table->uuid('reported_clip_id'); $table->string('status');
        });
        Schema::create('clip_features', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('clip_id');
            $table->uuid('featured_by')->nullable();
            $table->boolean('is_pinned')->default(false);
            $table->boolean('is_blocked')->default(false);
            $table->timestamp('featured_at')->nullable();
        });

        Schema::create('clip_stats', function (Blueprint $table): void {
            $table->uuid('clip_id')->primary();
            $table->unsignedBigInteger('play_count')->default(0);
            $table->unsignedBigInteger('download_count')->default(0);
            $table->unsignedBigInteger('like_count')->default(0);
        });

        Schema::create('admin_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('cast')->default('string');
            $table->string('group')->default('general');
            $table->string('label')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_public')->default(false);
            $table->uuid('updated_by')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        (require database_path('migrations/2026_12_06_080000_add_clip_file_expiry.php'))->up();

        Schema::create('credit_packages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->integer('credits');
            $table->integer('price_cents');
            $table->string('currency')->default('USD');
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });
        \Illuminate\Support\Facades\DB::table('admin_settings')->insert(['key'=>'auto_cover_enabled','value'=>'0','cast'=>'bool']);
        (require base_path('database/migrations/2026_09_05_120000_create_social_identities_table.php'))->up();
    }
}
