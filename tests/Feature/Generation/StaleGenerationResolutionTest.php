<?php

namespace Tests\Feature\Generation;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Jobs\RecordGenerationFailureJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\CreditService;
use App\Services\GenerationBillingService;
use App\Services\GenerationFailureDiagnostics;
use App\Services\GenerationTerminalService;
use App\Services\StaleGenerationResolver;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\QueryException;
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
            self::assertSame(18, $count);
            foreach (['', ':delayed', ':reserved'] as $suffix) {
                self::assertContains('queues:wide-reels'.$suffix, $args);
                self::assertContains('queues:cover-generation'.$suffix, $args);
                self::assertContains('queues:reels'.$suffix, $args);
            }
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
        self::assertSame($class === GenerateCoverImageJob::class ? 'processing' : 'failed', $clip->fresh()->status);
        $this->assertDatabaseHas('credit_reservations', ['generation_job_id' => $job->id, 'status' => 'released']);
        $this->assertDatabaseCount('credit_transactions', 0);
        self::assertSame(100, (int) $user->fresh()->credit_balance);
        self::assertSame('no_longer_stale', app(StaleGenerationResolver::class)->resolve($job));
        self::assertSame(0, $this->monitor()['resolved_total']);
        Log::shouldHaveReceived('warning')->with('Generation terminal failure recorded', \Mockery::on(fn ($context) => $context['reason_code'] === 'stale_generation_abandoned'))->once();
        Bus::assertNothingDispatched();
        Http::assertNothingSent();
    }

    public function test_move_cancelled_clip_is_reconciled_only_after_its_reservation_is_released(): void
    {
        [$job, $clip] = $this->fixture();
        $job->update(['status' => 'failed', 'request_metadata' => ['migration_cancellation' => ['reason' => 'server_move']]]);
        $this->assertSame(0, $this->monitor()['move_cancelled_clips_reconciled']);
        $this->assertSame('processing', $clip->fresh()->status);
        app(CreditService::class)->releaseReservation($job->id);
        $this->assertSame(1, $this->monitor()['move_cancelled_clips_reconciled']);
        $this->assertSame('failed', $clip->fresh()->status);
        $this->assertSame(0, $this->monitor()['move_cancelled_clips_reconciled']);
        $this->assertDatabaseCount('credit_transactions', 0);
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
        // Younger pending work is resolved only when proven lost (TMP-FULL-01 Fix 4); still queued, it is untouched.
        $this->queueResult = 1;
        self::assertSame(0, $this->monitor()['resolved_total']);
        $this->queueResult = 0;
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

    // TMP-FULL-01 Fix 4: running work abandoned past its deadline, and pending work that never reached a worker.

    #[DataProvider('types')]
    public function test_overdue_running_job_resolves_an_hour_after_its_execution_deadline(string $class, string $billingType, string $mediaType): void
    {
        [$job, $clip, $user] = $this->fixture($class, $billingType);
        $this->makeOverdue($job, $class, secondsEarly: 1);
        Log::spy();
        $report = $this->monitor();
        self::assertSame(0, $report['overdue_total']);
        self::assertSame(0, $report['resolved_total']);
        self::assertSame('running', $job->fresh()->status);
        $this->travel(1)->seconds();
        $report = $this->monitor();
        self::assertSame(1, $report['overdue_total']);
        self::assertSame(1, $report['resolved_total']);
        self::assertSame('failed', $job->fresh()->status);
        self::assertSame($class === GenerateCoverImageJob::class ? 'processing' : 'failed', $clip->fresh()->status);
        $this->assertDatabaseHas('credit_reservations', ['generation_job_id' => $job->id, 'status' => 'released']);
        $this->assertDatabaseCount('credit_transactions', 0);
        self::assertSame(100, (int) $user->fresh()->credit_balance);
        Log::shouldHaveReceived('warning')->with('Generation terminal failure recorded', \Mockery::on(fn ($context) => $context['reason_code'] === 'overdue_generation_abandoned'))->once();
        Bus::assertNothingDispatched();
        Http::assertNothingSent();
    }

    public function test_lost_pending_job_resolves_after_two_hours_absent_from_every_queue(): void
    {
        [$job, $clip] = $this->fixture();
        $created = now()->subMinutes(120)->addSecond();
        DB::table('generation_jobs')->where('id', $job->id)->update(['created_at' => $created, 'updated_at' => $created]);
        Log::spy();
        $report = $this->monitor();
        self::assertSame(0, $report['lost_pending_total']);
        self::assertSame('pending', $job->fresh()->status);
        $this->travel(1)->seconds();
        $report = $this->monitor();
        self::assertSame(1, $report['lost_pending_total']);
        self::assertSame(1, $report['resolved_total']);
        self::assertSame('failed', $job->fresh()->status);
        self::assertSame('failed', $clip->fresh()->status);
        $this->assertDatabaseHas('credit_reservations', ['generation_job_id' => $job->id, 'status' => 'released']);
        Log::shouldHaveReceived('warning')->with('Generation terminal failure recorded', \Mockery::on(fn ($context) => $context['reason_code'] === 'lost_pending_generation'))->once();
        Bus::assertNothingDispatched();
    }

    public static function unprovenAbandonment(): array
    {
        $cases = [];
        foreach (['overdue running' => 'running', 'lost pending' => 'pending'] as $label => $status) {
            foreach (['queued', 'queue unavailable', 'output exists', 'charged', 'provider-owned', 'account deleting', 'other clip work', 'recent activity'] as $proof) {
                $cases["{$label}: {$proof}"] = [$status, $proof];
            }
        }

        return $cases;
    }

    #[DataProvider('unprovenAbandonment')]
    public function test_new_windows_still_require_every_existing_proof(string $status, string $proof): void
    {
        [$job, $clip, $user] = $this->fixture();
        if ($status === 'running') {
            $this->makeOverdue($job, GenerateSongJob::class);
        } else {
            $created = now()->subHours(3);
            DB::table('generation_jobs')->where('id', $job->id)->update(['created_at' => $created, 'updated_at' => $created]);
        }
        match ($proof) {
            'queued' => $this->queueResult = 1,
            'queue unavailable' => $this->queueUnavailable = true,
            'output exists' => MediaAsset::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'generation_job_id' => $job->id, 'type' => 'song_audio', 'storage_disk' => 'media_private', 'storage_key' => 'synthetic-output', 'file_size_bytes' => 100]),
            'charged' => DB::table('generation_jobs')->where('id', $job->id)->update(['credits_charged' => 10]),
            'provider-owned' => DB::table('generation_jobs')->where('id', $job->id)->update(['provider_job_id' => 'synthetic-operation']),
            'account deleting' => $this->markAccountDeleting($user),
            'other clip work' => GenerationJob::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => GenerateCoverImageJob::class, 'status' => 'running', 'started_at' => now()]),
            'recent activity' => DB::table('generation_jobs')->where('id', $job->id)->update(['updated_at' => now()]),
        };
        self::assertSame(0, $this->monitor()['resolved_total']);
        self::assertSame($status, $job->fresh()->status);
        self::assertSame('processing', $clip->fresh()->status);
        $this->assertDatabaseHas('credit_reservations', ['generation_job_id' => $job->id, 'status' => 'held']);
    }

    public function test_running_within_grace_and_young_pending_work_are_untouched(): void
    {
        [$running] = $this->fixture();
        $this->makeOverdue($running, GenerateSongJob::class, secondsEarly: 600);
        [$pending] = $this->fixture();
        $created = now()->subMinutes(90);
        DB::table('generation_jobs')->where('id', $pending->id)->update(['created_at' => $created, 'updated_at' => $created]);
        $report = $this->monitor();
        self::assertSame(0, $report['overdue_total'] + $report['lost_pending_total'] + $report['resolved_total']);
        self::assertSame('running', $running->fresh()->status);
        self::assertSame('pending', $pending->fresh()->status);
    }

    public function test_monitor_finds_overdue_and_lost_work_outside_the_cursor_batch_in_one_run(): void
    {
        for ($i = 0; $i < 26; $i++) {
            [$done] = $this->fixture();
            DB::table('generation_jobs')->where('id', $done->id)->update(['status' => 'done']);
        }
        [$overdue] = $this->fixture();
        $this->makeOverdue($overdue, GenerateSongJob::class);
        [$lost] = $this->fixture();
        $created = now()->subHours(3);
        DB::table('generation_jobs')->where('id', $lost->id)->update(['created_at' => $created, 'updated_at' => $created]);
        $report = $this->monitor();
        self::assertSame(25, $report['inspected_total']);
        self::assertSame(2, $report['resolved_total']);
        self::assertSame('failed', $overdue->fresh()->status);
        self::assertSame('failed', $lost->fresh()->status);
    }

    public function test_report_only_counts_overdue_and_lost_work_without_changing_it(): void
    {
        [$overdue] = $this->fixture();
        $this->makeOverdue($overdue, GenerateSongJob::class);
        [$lost] = $this->fixture();
        $created = now()->subHours(3);
        DB::table('generation_jobs')->where('id', $lost->id)->update(['created_at' => $created, 'updated_at' => $created]);
        self::assertSame(0, Artisan::call('generation:monitor-stale', ['--json' => true, '--report-only' => true]));
        $report = json_decode(Artisan::output(), true);
        self::assertSame(1, $report['overdue_total']);
        self::assertSame(1, $report['lost_pending_total']);
        self::assertSame(0, $report['resolved_total']);
        self::assertSame('running', $overdue->fresh()->status);
        self::assertSame('pending', $lost->fresh()->status);
        $this->assertDatabaseMissing('credit_reservations', ['status' => 'released']);
    }

    // TMP-FULL-01 Fix 4: a terminal failure that cannot be saved is retried, never left "running".

    public function test_transient_attempts_keep_one_reservation_and_terminal_failure_releases_it_once(): void
    {
        foreach ([
            ['provider_500', [], 'provider_500', false],
            ['timeout', [], 'timeout', false],
            ['provider_network', [], 'provider_network', false],
            ['HTTP failure', ['http_status' => 429], 'rate_limited', true],
            ['storage_error', [], 'storage_error', false],
            ['provider_rejected', [], 'provider_rejected', false],
            ['missing_or_invalid_audio', [], 'no_audio', false],
        ] as [$detail, $evidence, $code, $retry]) {
            [$job, $clip] = $this->fixture();
            $handler = new \ReflectionMethod(GenerateSongJob::class, 'handleFailure');
            foreach ($retry ? [1, 2, 3] : [1] as $attempt) {
                $job->update(['status' => 'running', 'attempts' => $attempt, 'progress_stage' => 'generating']);
                $transport = \Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
                $transport->shouldReceive('attempts')->andReturn($attempt);
                if ($retry && $attempt < 3) {
                    $transport->shouldReceive('release')->once()->with($attempt === 1 ? 15 : 45);
                } else {
                    $transport->shouldNotReceive('release');
                }
                $worker = (new GenerateSongJob($job->id, []))->setJob($transport);
                $handler->invoke($worker, $job->fresh(), $detail, app(CreditService::class), $evidence);
                if ($retry && $attempt < 3) {
                    $this->assertSame('queued', $job->fresh()->progress_stage);
                    $this->assertSame($attempt + 1, $job->fresh()->request_metadata['provider_retry_number']);
                    $this->assertDatabaseHas('credit_reservations', ['generation_job_id' => $job->id, 'status' => 'held']);
                }
            }
            $this->assertSame('failed', $clip->fresh()->status);
            $this->assertSame($code, $job->fresh()->error_message);
            $this->assertDatabaseHas('credit_reservations', ['generation_job_id' => $job->id, 'status' => 'released']);
            $this->assertSame(1, DB::table('credit_reservations')->where('generation_job_id', $job->id)->count());
        }
        $this->assertDatabaseCount('credit_transactions', 0);
    }

    public function test_unsaved_job_failure_is_deferred_to_a_retry_without_rethrowing(): void
    {
        [$job] = $this->fixture(GenerateBedMusicJob::class, 'bed');
        DB::table('generation_jobs')->where('id', $job->id)->update(['status' => 'running', 'started_at' => now(), 'attempts' => 2]);
        $this->rejectFailureWrites();
        Log::spy();

        $handle = new \ReflectionMethod(GenerateBedMusicJob::class, 'handleFailure');
        $handle->invoke(new GenerateBedMusicJob($job->id, []), $job->fresh(), 'synthetic', app(CreditService::class));
        (new GenerateSongJob($job->id, []))->failed(new \RuntimeException('Synthetic attempts exhausted'));

        self::assertSame('running', $job->fresh()->status);
        Bus::assertDispatched(RecordGenerationFailureJob::class, fn (RecordGenerationFailureJob $retry) => $retry->generationJobId === $job->id
            && $retry->reasonCode === 'terminal_provider_or_output_failure' && $retry->attempt === 2 && $retry->queue === 'default'
            && $retry->delay instanceof \DateTimeInterface && abs($retry->delay->getTimestamp() - now()->addSeconds(60)->getTimestamp()) <= 1);
        Bus::assertDispatched(RecordGenerationFailureJob::class, fn (RecordGenerationFailureJob $retry) => $retry->reasonCode === 'queue_attempts_exhausted' && $retry->attempt === null);
        Log::shouldHaveReceived('warning')->with('Generation terminal failure deferred', \Mockery::type('array'))->twice();
    }

    public function test_terminal_failure_persists_private_structured_diagnostics_and_safe_provider_metadata(): void
    {
        [$job] = $this->fixture(GenerateSongJob::class, 'song');
        DB::table('generation_jobs')->where('id', $job->id)->update(['status' => 'running', 'attempts' => 2]);
        $diagnostics = GenerationFailureDiagnostics::fromResult([
            'http_status' => 200,
            'provider_finish_reason' => 'RECITATION',
        ], 'Provider returned no audio (copyright).', 2);

        app(GenerationTerminalService::class)->fail($job->id, 'terminal_provider_or_output_failure', null, $diagnostics);

        $job = $job->fresh();
        self::assertSame('recitation_copyright', $job->error_message);
        self::assertSame($diagnostics, $job->request_metadata['failure']);
        self::assertSame(200, $job->provider_response['http_status']);
        self::assertSame('RECITATION', $job->provider_response['finish_reason']);
        self::assertArrayNotHasKey('internal_error_detail', $job->provider_response);
    }

    public function test_deferred_failure_releases_credits_once_the_database_accepts_writes(): void
    {
        [$job, $clip] = $this->fixture();
        DB::table('generation_jobs')->where('id', $job->id)->update(['status' => 'running', 'started_at' => now(), 'attempts' => 1]);
        $retry = new RecordGenerationFailureJob($job->id, 'terminal_provider_or_output_failure', 1);

        $this->rejectFailureWrites();
        try {
            $retry->handle(app(GenerationTerminalService::class));
            self::fail('A rejected write must surface so the queue retries it.');
        } catch (QueryException) {
        }
        self::assertSame('running', $job->fresh()->status);
        $this->assertDatabaseHas('credit_reservations', ['generation_job_id' => $job->id, 'status' => 'held']);

        DB::statement('DROP TRIGGER reject_failure_writes');
        $retry->handle(app(GenerationTerminalService::class));
        self::assertSame('failed', $job->fresh()->status);
        self::assertSame('failed', $clip->fresh()->status);
        $this->assertDatabaseHas('credit_reservations', ['generation_job_id' => $job->id, 'status' => 'released']);
        $retry->handle(app(GenerationTerminalService::class));
        self::assertSame(1, DB::table('credit_reservations')->where('generation_job_id', $job->id)->where('status', 'released')->count());
        Bus::assertNothingDispatched();
    }

    public function test_deferred_failure_stands_down_for_a_newer_attempt_or_finished_work(): void
    {
        [$job, $clip] = $this->fixture();
        DB::table('generation_jobs')->where('id', $job->id)->update(['status' => 'running', 'started_at' => now(), 'attempts' => 3]);
        (new RecordGenerationFailureJob($job->id, 'terminal_provider_or_output_failure', 2))->handle(app(GenerationTerminalService::class));
        self::assertSame('running', $job->fresh()->status);
        DB::table('generation_jobs')->where('id', $job->id)->update(['status' => 'done']);
        (new RecordGenerationFailureJob($job->id, 'queue_attempts_exhausted'))->handle(app(GenerationTerminalService::class));
        self::assertSame('done', $job->fresh()->status);
        self::assertSame('processing', $clip->fresh()->status);
        $this->assertDatabaseHas('credit_reservations', ['generation_job_id' => $job->id, 'status' => 'held']);
    }

    public function test_deferred_failure_retries_with_backoff_for_a_day(): void
    {
        $retry = new RecordGenerationFailureJob((string) Str::uuid(), 'queue_attempts_exhausted');
        self::assertSame([60, 120, 300, 600, 900, 1800], $retry->backoff());
        self::assertSame(now()->addHours(24)->getTimestamp(), $retry->retryUntil()->getTimestamp());
        self::assertSame('default', $retry->queue);
        foreach ([GenerateSongJob::class, GenerateBedMusicJob::class, GenerateCoverImageJob::class, GenerateReelJob::class, RecordGenerationFailureJob::class] as $class) {
            self::assertGreaterThan((new \ReflectionClass($class))->getDefaultProperties()['timeout'], config('queue.connections.redis.retry_after'), $class);
        }
    }

    public function test_failure_that_can_neither_be_saved_nor_queued_is_logged_for_the_monitor(): void
    {
        [$job] = $this->fixture();
        DB::table('generation_jobs')->where('id', $job->id)->update(['status' => 'running', 'started_at' => now()]);
        $this->rejectFailureWrites();
        $dispatcher = \Mockery::mock(Dispatcher::class);
        $dispatcher->shouldReceive('dispatch')->andThrow(new \RuntimeException('Synthetic Redis unavailable'));
        $this->app->instance(Dispatcher::class, $dispatcher);
        Log::spy();
        app(GenerationTerminalService::class)->failOrDefer($job->id, 'queue_attempts_exhausted');
        self::assertSame('running', $job->fresh()->status);
        Log::shouldHaveReceived('error')->with('Generation terminal failure could not be recorded or deferred', \Mockery::type('array'))->once();
    }

    private function makeOverdue(GenerationJob $job, string $class, int $secondsEarly = 0): void
    {
        $timeout = (new \ReflectionClass($class))->getDefaultProperties()['timeout'];
        $started = now()->subSeconds($timeout + 30)->subMinutes(60)->addSeconds($secondsEarly);
        DB::table('generation_jobs')->where('id', $job->id)->update(['status' => 'running', 'created_at' => $started->copy()->subMinute(), 'started_at' => $started, 'updated_at' => $started]);
    }

    private function markAccountDeleting(User $user): void
    {
        if (! Schema::hasColumn('users', 'deletion_started_at')) {
            Schema::table('users', fn (Blueprint $table) => $table->timestamp('deletion_started_at')->nullable());
        }
        DB::table('users')->where('id', $user->id)->update(['deletion_started_at' => now()]);
    }

    /** Simulates the database refusing the terminal write, as with a full /tmp. */
    private function rejectFailureWrites(): void
    {
        DB::statement("CREATE TRIGGER reject_failure_writes BEFORE UPDATE OF status ON generation_jobs WHEN NEW.status = 'failed' BEGIN SELECT RAISE(ABORT, 'synthetic unavailable database'); END");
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
