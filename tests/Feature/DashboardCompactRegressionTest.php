<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Models\Clip;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class DashboardCompactRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::dropAllTables();
        (require database_path('migrations/2026_05_24_133852_create_admin_settings_table.php'))->up();
        // Account-owned inserts lock the owning user; every clip has one in the real schema.
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->timestamp('deletion_started_at')->nullable();
        });
        (require database_path('migrations/2026_12_14_010000_create_music_lab_songs_table.php'))->up();
        Schema::create('clips', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('title');
            $table->string('status');
            $table->string('visibility')->default('private');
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
            $table->uuid('clip_id');
            $table->string('job_class');
            $table->string('status');
            $table->text('error_message')->nullable();
            $table->json('provider_response')->nullable();
            $table->json('request_metadata')->nullable();
            $table->timestamps();
        });
        Schema::create('ai_usage_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('generation_job_id')->nullable();
            $table->string('status');
            $table->string('error_code')->nullable();
            $table->string('capability')->nullable();
            $table->timestamp('created_at');
        });
        Schema::create('credit_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('generation_job_id');
            $table->string('status');
        });
        Schema::create('credit_transactions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('reference_id')->nullable();
            $table->string('type');
        });
        Schema::create('media_assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('clip_id');
            $table->string('type');
            $table->boolean('is_primary')->default(false);
            $table->string('lifecycle_status')->default('ready');
        });
    }

    public function test_my_clips_does_not_load_or_query_failure_diagnostics_per_card(): void
    {
        $userId = (string) Str::uuid();
        DB::table('users')->insert(['id' => $userId]);
        foreach (range(1, 3) as $number) {
            $clip = Clip::query()->create([
                'user_id' => $userId, 'title' => "Synthetic {$number}",
                'status' => 'failed', 'visibility' => 'private',
            ]);
            DB::table('generation_jobs')->insert([
                'id' => (string) Str::uuid(), 'user_id' => $userId, 'clip_id' => $clip->id,
                'job_class' => 'App\\Jobs\\GenerateSongJob', 'status' => 'failed',
                'error_message' => 'Generation ended before durable output was completed.',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });
        $request = Request::create('/dashboard?filter=failed');
        $request->setUserResolver(fn () => (new \App\Models\User)->forceFill(['id' => $userId, 'role'=>'user']));

        app(DashboardController::class)->index($request);

        self::assertCount(1, array_filter($queries, fn ($sql) => str_contains($sql, 'generation_jobs')));
        self::assertLessThanOrEqual(9, count($queries));
        self::assertSame([], array_values(array_filter($queries, fn (string $sql): bool => str_contains($sql, 'retry_request')
            || str_contains($sql, 'credit_reservations') || str_contains($sql, 'credit_transactions')
        )));
    }

    public function test_cards_keep_existing_states_and_navigation_with_failure_reason_body(): void
    {
        $template = file_get_contents(resource_path('views/pages/dashboard/index.blade.php'));

        self::assertStringContainsString("route('studio.show', \$clip)", $template);
        self::assertStringContainsString('dashboard.badge_failed', $template);
        self::assertStringContainsString('dashboard.overlay_failed', $template);
        self::assertStringContainsString("\$clip->status === 'ready'", $template);
        self::assertStringContainsString("\$clip->status === 'processing'", $template);
        self::assertStringContainsString('failureReasons', $template);
        self::assertStringNotContainsString('failure.reason_', $template);
    }
}
