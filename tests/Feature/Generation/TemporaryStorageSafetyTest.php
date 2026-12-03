<?php

namespace Tests\Feature\Generation;

use App\Jobs\GenerateSongJob;
use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Models\User;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\CreditReservation;
use App\Services\CreditService;
use App\Services\GenerationTemporaryStorage;
use App\Services\OwnerStorageSignal;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

final class TemporaryStorageSafetyTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rebuildIsolatedMediaSchema();
        $this->useIsolatedMediaDisks();
        $this->addBillingSchema();
        Http::preventStrayRequests();
        Bus::fake();
    }

    public static function jobTypes(): array
    {
        return [[GenerateSongJob::class], [GenerateBedMusicJob::class], [GenerateCoverImageJob::class], [GenerateReelJob::class]];
    }

    private function fixture(string $class): array
    {
        $user = User::factory()->create(['credit_balance' => 20]);
        $clip = Clip::create(['user_id' => $user->id, 'title' => 'Synthetic temp fixture', 'status' => 'processing', 'visibility' => 'private']);
        $row = GenerationJob::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => $class, 'status' => 'pending', 'progress_stage' => 'queued']);
        $this->assertTrue(app(CreditService::class)->checkAndReserve($user, 'song', $row->id, 6));
        $params = ['user_id' => $user->id, 'generation_job_id' => $row->id];
        $instance = match ($class) {
            GenerateCoverImageJob::class => new $class($clip->id, $params),
            GenerateReelJob::class => new $class($clip->id, $row->id, $params),
            default => new $class($row->id, $params),
        };

        return [$instance, $row, $user];
    }

    #[DataProvider('jobTypes')]
    public function test_low_space_cleans_then_releases_without_provider_or_charge(string $class): void
    {
        [$instance, $row, $user] = $this->fixture($class);
        $temporary = Mockery::mock(GenerationTemporaryStorage::class);
        $temporary->shouldReceive('hasSpace')->twice()->andReturn(false);
        $temporary->shouldReceive('cleanup')->once();
        $temporary->shouldNotReceive('begin');
        $this->app->instance(GenerationTemporaryStorage::class, $temporary);
        $queue = Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
        $queue->shouldReceive('attempts')->andReturn(1);
        $queue->shouldReceive('release')->once()->with(180);
        $instance->setJob($queue);
        $this->app->call([$instance, 'handle']);
        $this->assertSame('pending', $row->fresh()->status);
        $this->assertSame('held', CreditReservation::where('generation_job_id', $row->id)->value('status'));
        $this->assertSame(20, $user->fresh()->credit_balance);
        $this->assertDatabaseCount('credit_transactions', 0);
        Http::assertNothingSent();
    }

    #[DataProvider('jobTypes')]
    public function test_only_exhausted_disk_retries_fail_and_release_the_real_reservation(string $class): void
    {
        [$instance, $row, $user] = $this->fixture($class);
        $temporary = Mockery::mock(GenerationTemporaryStorage::class);
        $temporary->shouldReceive('hasSpace')->twice()->andReturn(false);
        $temporary->shouldReceive('cleanup')->once();
        $temporary->shouldNotReceive('begin');
        $this->app->instance(GenerationTemporaryStorage::class, $temporary);
        $queue = Mockery::mock(\Illuminate\Contracts\Queue\Job::class);
        $queue->shouldReceive('attempts')->andReturn($instance->tries);
        $queue->shouldNotReceive('release');
        $instance->setJob($queue);
        $this->app->call([$instance, 'handle']);
        $this->assertSame('failed', $row->fresh()->status);
        $this->assertSame('storage_error', $row->fresh()->error_message);
        $this->assertSame('released', CreditReservation::where('generation_job_id', $row->id)->value('status'));
        $this->assertSame(20, $user->fresh()->credit_balance);
        $this->assertSame(20, app(CreditService::class)->spendableBalance($user->fresh()));
        $this->assertNull($row->fresh()->credits_charged);
        $this->assertDatabaseCount('credit_transactions', 0);
        Http::assertNothingSent();
    }

    public static function outcomes(): array { return [[false], [true]]; }

    #[DataProvider('outcomes')]
    public function test_attempt_scratch_and_environment_are_cleaned_on_success_and_exception(bool $fail): void
    {
        $root = sys_get_temp_dir().'/temp-safety-'.bin2hex(random_bytes(8));
        config(['temporary.root' => $root, 'temporary.minimum_free_bytes' => 1]);
        $old = getenv('TMPDIR');
        [, $row] = $this->fixture(GenerateSongJob::class);
        $attempt = null;
        $runner = new class {
            use \Illuminate\Queue\InteractsWithQueue;
            use \App\Jobs\Concerns\UsesGenerationTemporaryStorage;
            public int $tries = 3;
            public function run(string $id, \Closure $callback): void { $this->withTemporaryStorage($id, $callback); }
        };
        try {
            $runner->run($row->id, function () use (&$attempt, $fail) {
                $attempt = getenv('TMPDIR');
                $this->assertSame($attempt, getenv('MAGICK_TEMPORARY_PATH'));
                File::put($attempt.'/synthetic.bin', 'synthetic');
                if ($fail) { throw new \RuntimeException('synthetic failure'); }
            });
            $this->assertSame($fail ? 'failed' : 'pending', $row->fresh()->status);
            $this->assertDatabaseHas('credit_reservations', ['generation_job_id' => $row->id, 'status' => $fail ? 'released' : 'held']);
        } finally {
            $this->assertNotNull($attempt);
            $this->assertDirectoryDoesNotExist($attempt);
            $this->assertSame($old, getenv('TMPDIR'));
            File::deleteDirectory($root);
        }
    }

    public function test_capacity_check_fails_closed_when_disk_measurement_fails(): void
    {
        $service = new class extends GenerationTemporaryStorage {
            protected function freeBytes(string $path): float|false { return false; }
        };
        $this->assertFalse($service->hasSpace());
    }

    public function test_an_explicit_tmp_override_is_rejected_before_any_workspace_write(): void
    {
        config(['temporary.root' => '/tmp/should-not-be-created']);
        $this->expectException(\RuntimeException::class);
        app(GenerationTemporaryStorage::class)->begin('synthetic');
    }

    public function test_low_space_cleanup_requests_the_same_root_service_without_shell_privileges(): void
    {
        $root = sys_get_temp_dir().'/temp-request-'.bin2hex(random_bytes(8));
        File::makeDirectory($root, 0700);
        config(['temporary.root' => $root, 'temporary.system_timer' => true]);
        try {
            app(GenerationTemporaryStorage::class)->cleanup();
            $this->assertFileExists($root.'/.cleanup-request');
            $this->assertNotSame('', File::get($root.'/.cleanup-request'));
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_successful_cleanup_allows_work_to_continue_in_a_private_workspace(): void
    {
        $root = sys_get_temp_dir().'/temp-recovered-'.bin2hex(random_bytes(8));
        config(['temporary.root' => $root]);
        $temporary = Mockery::mock(GenerationTemporaryStorage::class)->makePartial();
        $temporary->shouldReceive('hasSpace')->twice()->andReturn(false, true);
        $temporary->shouldReceive('cleanup')->once();
        $this->app->instance(GenerationTemporaryStorage::class, $temporary);
        $runner = new class {
            use \Illuminate\Queue\InteractsWithQueue;
            use \App\Jobs\Concerns\UsesGenerationTemporaryStorage;
            public int $tries = 3;
            public function run(\Closure $callback): void { $this->withTemporaryStorage('synthetic', $callback); }
        };
        $called = false;
        try {
            $runner->run(function () use (&$called, $root) {
                $called = true;
                $this->assertStringStartsWith($root.'/', getenv('TMPDIR'));
            });
            $this->assertTrue($called);
            $this->assertSame([], File::directories($root));
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_existing_alert_thresholds_cover_each_home_temp_disk(): void
    {
        $service = new OwnerStorageSignal;
        foreach (OwnerStorageSignal::TEMP_PATHS as $path) {
            foreach ([79 => null, 80 => 'storage', 89 => 'storage', 90 => 'storage_critical'] as $percent => $area) {
                $lines = $service->collect([['mount' => $path, 'percent' => $percent, 'used' => $percent, 'size' => 100]]);
                $this->assertSame($area === 'storage', $lines['storage'] !== []);
                $this->assertSame($area === 'storage_critical', $lines['storage_critical'] !== []);
            }
        }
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
