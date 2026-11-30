<?php

namespace Tests\Feature\Generation;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class StaleGenerationMonitorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        Schema::dropAllTables();
        Schema::create('generation_jobs', function (Blueprint $t): void {
            $t->uuid('parent_generation_job_id')->nullable();
            $t->timestamp('audio_saved_at')->nullable();
            $t->unsignedInteger('cover_sequence')->nullable();
            $t->string('progress_stage')->nullable();
            $t->text('retry_request')->nullable();
            $t->uuid('id')->primary();
            $t->uuid('user_id')->nullable();
            $t->string('job_class');
            $t->string('status');
            $t->timestamp('started_at')->nullable();
            $t->timestamps();
        });
    }

    public function test_monitor_separates_seven_day_stale_from_type_aware_attention_without_writes(): void
    {
        $now = now();
        foreach ([[GenerateSongJob::class, 'pending', 11520], [GenerateSongJob::class, 'pending', 31], [GenerateBedMusicJob::class, 'running', 61], [GenerateReelJob::class, 'running', 16], [GenerateSongJob::class, 'pending', 5]] as [$type, $status, $minutes]) {
            DB::table('generation_jobs')->insert(['id' => (string) Str::uuid(), 'job_class' => $type, 'status' => $status, 'started_at' => $status === 'running' ? $now->copy()->subMinutes($minutes) : null, 'created_at' => $now->copy()->subMinutes($minutes), 'updated_at' => $now->copy()->subMinutes($minutes)]);
        }
        $mutations = [];
        DB::listen(function ($query) use (&$mutations): void {
            if (preg_match('/^\s*(insert|update|delete|replace|alter|drop|create|truncate)\b/i', $query->sql)) {
                $mutations[] = $query->sql;
            }
        });
        Log::spy();

        self::assertSame(0, Artisan::call('generation:monitor-stale', ['--json' => true, '--report-only' => true]));
        $report = json_decode(Artisan::output(), true);
        self::assertSame(7, $report['stale_policy_days']);
        self::assertSame(1, $report['stale_total']);
        self::assertCount(1, $report['stale_groups']);
        self::assertSame(3, $report['attention_total']);
        self::assertCount(3, $report['attention_groups']);
        self::assertSame([], $mutations);
        Log::shouldHaveReceived('warning')->once();
    }
}
