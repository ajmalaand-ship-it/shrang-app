<?php

namespace Tests\Feature\Generation;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\CreditService;
use App\Services\GenerationBillingService;
use App\Services\GenerationTerminalService;
use App\Services\StaleGenerationResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class StaleGenerationResolutionTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private int $queueResult = 0;

    private bool $queueUnavailable = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->rebuildIsolatedMediaSchema();
        $this->useIsolatedMediaDisks();
        $this->addBillingSchema();
        config(['queue.default' => 'redis']);
        Cache::flush();
        Http::preventStrayRequests();
        Bus::fake();
        $connection = \Mockery::mock();
        $connection->shouldReceive('eval')->andReturnUsing(function ($script, $count, ...$args) {
            self::assertStringContainsString('total>1000', $script);
            self::assertNotContains('LREM', explode(' ', $script));
            self::assertSame(9, $count);
            self::assertContains('queues:ai-generation:reserved', $args);
            self::assertContains('queues:default:delayed', $args);
            if ($this->queueUnavailable) {
                throw new \RuntimeException('Synthetic Redis unavailable');
            }

            return $this->queueResult;
        });
        Redis::shouldReceive('connection')->andReturn($connection);
        $this->travelTo(now()->startOfSecond());
    }

    public static function types(): array
    {
        return [
            'song' => [GenerateSongJob::class, 'song', 'song_audio'],
            'bed' => [GenerateBedMusicJob::class, 'bed', 'bed_audio'],
            'cover' => [GenerateCoverImageJob::class, 'cover', 'cover_image'],
            'reel' => [GenerateReelJob::class, 'reel', 'reel_video'],
        ];
    }

    #[DataProvider('types')]
    public function test_abandoned_job_fails_clip_releases_once_and_never_dispatches(string $class, string $billingType, string $mediaType): void
    {
        [$job, $clip, $user] = $this->fixture($class, $billingType);
        Log::spy();
        $report = $this->monitor();
        self::assertSame(1, $report['resolved_total']);
        self::assertSame('failed', $job->fresh()->status);
        self::assertSame('failed', $clip->fresh()->status);
        $this->assertDatabaseHas('credit_reservations', ['generation_job_id' => $job->id, 'status' => 'released']);
        $this->assertDatabaseCount('credit_transactions', 0);
        self::assertSame(100, (int) $user->fresh()->credit_balance);
        self::assertSame('no_longer_stale', app(StaleGenerationResolver::class)->resolve($job));
        self::assertSame(0, $this->monitor()['resolved_total']);
        Log::shouldHaveReceived('warning')->with('Generation terminal failure recorded', \Mockery::on(fn ($context) => $context['reason_code'] === 'stale_generation_abandoned'))->once();
        Bus::assertNothingDispatched();
        Http::assertNothingSent();
    }

    public function test_queued_and_unavailable_or_oversized_queue_evidence_never_changes_work(): void
    {
        [$job, $clip] = $this->fixture();
        foreach ([1, 2] as $result) {
            $this->queueResult = $result;
            self::assertSame(0, $this->monitor()['resolved_total']);
            self::assertSame('pending', $job->fresh()->status);
        }
        $this->queueUnavailable = true;
        self::assertSame(0, $this->monitor()['resolved_total']);
        self::assertSame('processing', $clip->fresh()->status);
        $this->assertDatabaseHas('credit_reservations', ['status' => 'held']);
    }

    public static function uncertainty(): array
    {
        return [
            'recent running' => [['status' => 'running', 'started_at' => 'recent']],
            'missing execution timestamp' => [['status' => 'running', 'started_at' => null]],
            'recent activity' => [['updated_at' => 'recent']],
            'provider-owned' => [['provider_job_id' => 'synthetic-operation']],
            'unknown job type' => [['job_class' => 'UnknownGenerationJob']],
            'declared charge' => [['credits_charged' => 10]],
        ];
    }

    #[DataProvider('uncertainty')]
    public function test_uncertain_or_running_state_is_untouched(array $changes): void
    {
        [$job, $clip] = $this->fixture();
        foreach ($changes as $key => $value) {
            if ($value === 'recent') {
                $changes[$key] = now();
            }
        }
        DB::table('generation_jobs')->where('id', $job->id)->update($changes);
        self::assertSame(0, $this->monitor()['resolved_total']);
        self::assertSame('processing', $clip->fresh()->status);
        $this->assertDatabaseHas('credit_reservations', ['status' => 'held']);
    }

    public function test_existing_seven_day_policy_and_execution_margin_are_preserved(): void
    {
        [$job] = $this->fixture();
        DB::table('generation_jobs')->where('id', $job->id)->update(['created_at' => now()->subDays(6)]);
        self::assertSame(0, $this->monitor()['resolved_total']);
        DB::table('generation_jobs')->where('id', $job->id)->update(['created_at' => now()->subDays(8), 'status' => 'running', 'started_at' => now()->subSeconds(630)]);
        self::assertSame(0, $this->monitor()['resolved_total']);
        $this->travel(1)->seconds();
        self::assertSame(1, $this->monitor()['resolved_total']);
    }

    public function test_conflicting_billing_and_output_require_review(): void
    {
        [$job, $clip, $user] = $this->fixture();
        DB::table('credit_reservations')->where('generation_job_id', $job->id)->update(['status' => 'committed']);
        self::assertSame(0, $this->monitor()['resolved_total']);
        DB::table('credit_reservations')->where('generation_job_id', $job->id)->update(['status' => 'held']);
        MediaAsset::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'generation_job_id' => $job->id, 'type' => 'song_audio', 'storage_disk' => 'media_private', 'storage_key' => 'synthetic-output', 'file_size_bytes' => 100]);
        self::assertSame(0, $this->monitor()['resolved_total']);
        self::assertSame('pending', $job->fresh()->status);
        $this->assertDatabaseHas('credit_reservations', ['status' => 'held']);
    }

    public function test_other_active_clip_work_blocks_clip_failure(): void
    {
        [$job, $clip, $user] = $this->fixture();
        GenerationJob::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => GenerateCoverImageJob::class, 'status' => 'running', 'started_at' => now()]);
        self::assertSame(0, $this->monitor()['resolved_total']);
        self::assertSame('processing', $clip->fresh()->status);
        self::assertSame('pending', $job->fresh()->status);
    }

    public function test_recheck_preserves_job_that_worker_started_after_candidate_selection(): void
    {
        [$candidate] = $this->fixture();
        DB::table('generation_jobs')->where('id', $candidate->id)->update(['status' => 'running', 'started_at' => now(), 'updated_at' => now()]);
        self::assertSame('execution_still_possible', app(StaleGenerationResolver::class)->resolve($candidate));
        self::assertSame('running', $candidate->fresh()->status);
    }

    public function test_bounded_cursor_rotates_past_uncertain_records(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->fixture();
        }
        $this->queueResult = 1;
        $first = $this->monitor();
        self::assertSame(25, $first['inspected_total']);
        self::assertSame(25, $first['batch_limit']);
        self::assertSame(0, $first['resolved_total']);
        $this->queueResult = 0;
        $second = $this->monitor();
        self::assertSame(5, $second['inspected_total']);
        self::assertSame(5, $second['resolved_total']);
        $third = $this->monitor();
        self::assertSame(25, $third['resolved_total']);
        $this->assertDatabaseCount('credit_transactions', 0);
    }

    #[DataProvider('types')]
    public function test_successful_durable_generation_and_charge_are_preserved(string $class, string $billingType, string $mediaType): void
    {
        [$job, $clip, $user] = $this->fixture($class, $billingType);
        Storage::disk('media_private')->put('synthetic-success', str_repeat('x', 100));
        MediaAsset::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'generation_job_id' => $job->id, 'type' => $mediaType, 'storage_disk' => 'media_private', 'storage_key' => 'synthetic-success', 'file_size_bytes' => 100, 'lifecycle_status' => 'ready', 'is_temp' => false]);
        app(GenerationBillingService::class)->completeAfterDurableOutput($job->id, $mediaType, ['status' => 'ready']);
        $balance = $user->fresh()->credit_balance;
        self::assertSame(0, $this->monitor()['resolved_total']);
        self::assertSame('done', $job->fresh()->status);
        self::assertSame('ready', $clip->fresh()->status);
        self::assertSame($balance, $user->fresh()->credit_balance);
        $this->assertDatabaseCount('credit_transactions', 1);
        $this->assertDatabaseHas('credit_reservations', ['status' => 'committed']);
    }

    public function test_unproven_queue_driver_and_cache_failure_do_not_resolve(): void
    {
        [$job] = $this->fixture();
        config(['queue.default' => 'sync']);
        self::assertSame(0, $this->monitor()['resolved_total']);
        config(['queue.default' => 'redis']);
        Cache::shouldReceive('get')->once()->andThrow(new \RuntimeException('Synthetic cache failure'));
        self::assertSame(1, Artisan::call('generation:monitor-stale', ['--json' => true]));
        self::assertSame('pending', $job->fresh()->status);
    }

    public function test_terminal_failure_rolls_back_if_existing_release_service_fails(): void
    {
        [$job, $clip] = $this->fixture();
        $credits = \Mockery::mock(CreditService::class);
        $credits->shouldReceive('releaseReservation')->once()->andThrow(new \RuntimeException('Synthetic release failure'));
        $this->app->instance(GenerationTerminalService::class, new GenerationTerminalService($credits));
        $report = $this->monitor();
        self::assertSame(0, $report['resolved_total']);
        self::assertSame(1, $report['deferred_groups']['inspection_failed']);
        self::assertSame('pending', $job->fresh()->status);
        self::assertSame('processing', $clip->fresh()->status);
        $this->assertDatabaseHas('credit_reservations', ['status' => 'held']);
    }

    public function test_abandoned_regeneration_preserves_previous_ready_clip_and_output(): void
    {
        [$job, $clip, $user] = $this->fixture();
        $clip->update(['status' => 'ready']);
        MediaAsset::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'generation_job_id' => (string) Str::uuid(), 'type' => 'song_audio', 'storage_disk' => 'media_private', 'storage_key' => 'synthetic-previous-output', 'file_size_bytes' => 100, 'is_primary' => true]);
        self::assertSame(1, $this->monitor()['resolved_total']);
        self::assertSame('failed', $job->fresh()->status);
        self::assertSame('ready', $clip->fresh()->status);
        $this->assertDatabaseHas('media_assets', ['is_primary' => true, 'storage_key' => 'synthetic-previous-output']);
    }

    public function test_terminal_history_is_bounded_and_does_not_starve_following_work(): void
    {
        for ($i = 0; $i < 26; $i++) {
            [$job] = $this->fixture();
            DB::table('generation_jobs')->where('id', $job->id)->update(['status' => 'done']);
        }
        [$pending] = $this->fixture();
        $first = $this->monitor();
        self::assertSame(25, $first['inspected_total']);
        self::assertSame(0, $first['resolved_total']);
        self::assertSame(1, $this->monitor()['resolved_total']);
        self::assertSame('failed', $pending->fresh()->status);
    }

    public function test_report_only_preserves_reservations_jobs_and_cursor(): void
    {
        [$job, $clip] = $this->fixture();
        self::assertSame(0, Artisan::call('generation:monitor-stale', ['--json' => true, '--report-only' => true]));
        $report = json_decode(Artisan::output(), true);
        self::assertSame(1, $report['stale_total']);
        self::assertSame(0, $report['resolved_total']);
        self::assertSame('pending', $job->fresh()->status);
        self::assertSame('processing', $clip->fresh()->status);
        self::assertNull(Cache::get('generation:monitor-stale:cursor'));
        $this->assertDatabaseHas('credit_reservations', ['status' => 'held']);
    }

    private function monitor(): array
    {
        self::assertSame(0, Artisan::call('generation:monitor-stale', ['--json' => true]));

        return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    }

    private function fixture(string $class = GenerateSongJob::class, string $billingType = 'song'): array
    {
        $user = User::factory()->create(['credit_balance' => 100, 'is_active' => true]);
        $clip = Clip::create(['user_id' => $user->id, 'title' => 'Synthetic fixture', 'status' => 'processing', 'slug' => (string) Str::uuid()]);
        $job = GenerationJob::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => $class, 'status' => 'pending']);
        self::assertTrue(app(CreditService::class)->checkAndReserve($user, $billingType, $job->id));
        DB::table('generation_jobs')->where('id', $job->id)->update(['created_at' => now()->subDays(8), 'updated_at' => now()->subDays(8)]);

        return [$job->fresh(), $clip, $user];
    }

    private function addBillingSchema(): void
    {
        Schema::table('generation_jobs', function (Blueprint $table): void {
            $table->string('ai_provider')->nullable();
            $table->integer('credits_reserved')->default(0);
            $table->integer('credits_charged')->nullable();
            $table->string('provider_job_id')->nullable();
            $table->json('provider_response')->nullable();
            $table->json('request_metadata')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('started_at')->nullable();
        });
        Schema::create('credit_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('generation_job_id')->unique();
            $table->integer('amount');
            $table->string('status');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('committed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
        });
        Schema::create('credit_transactions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('payment_order_id')->nullable();
            $table->string('type');
            $table->integer('amount');
            $table->string('reason');
            $table->uuid('reference_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('ai_usage_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->nullable();
            $table->uuid('generation_job_id')->nullable();
            $table->string('provider');
            $table->string('capability');
            $table->decimal('provider_cost_usd', 10, 4)->nullable();
            $table->string('status')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }
}
