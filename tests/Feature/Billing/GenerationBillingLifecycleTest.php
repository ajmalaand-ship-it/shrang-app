<?php

namespace Tests\Feature\Billing;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\CreditService;
use App\Services\GenerationBillingService;
use App\Services\GenerationTerminalService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class GenerationBillingLifecycleTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['credit_transactions', 'credit_reservations', 'media_assets', 'generation_jobs', 'clips', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('users', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->integer('credit_balance')->default(0);
            $t->timestamps();
        });
        (require database_path('migrations/2026_12_14_010000_create_music_lab_songs_table.php'))->up();
        Schema::create('clips', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('user_id');
            $t->string('status');
            $t->string('cover_image_key')->nullable();
            $t->timestamps();
        });
        Schema::create('generation_jobs', function (Blueprint $t): void {
            $t->uuid('parent_generation_job_id')->nullable();
            $t->timestamp('audio_saved_at')->nullable();
            $t->unsignedInteger('cover_sequence')->nullable();
            $t->string('progress_stage')->nullable();
            $t->text('retry_request')->nullable();
            $t->uuid('id')->primary();
            $t->uuid('user_id');
            $t->uuid('clip_id')->nullable();
            $t->string('job_class');
            $t->string('status');
            $t->integer('progress_pct')->default(0);
            $t->integer('credits_reserved')->default(0);
            $t->integer('credits_charged')->nullable();
            $t->json('provider_response')->nullable();
            $t->json('request_metadata')->nullable();
            $t->text('error_message')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('media_assets', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('clip_id');
            $t->uuid('user_id');
            $t->uuid('generation_job_id')->nullable();
            $t->string('type');
            $t->string('storage_disk');
            $t->string('storage_key');
            $t->bigInteger('file_size_bytes');
            $t->string('checksum_sha256', 64)->nullable();
            $t->boolean('is_temp')->default(false);
            $t->string('lifecycle_status')->default('ready');
            $t->text('deletion_error')->nullable();
            $t->timestamps();
        });
        Schema::create('credit_reservations', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('user_id');
            $t->uuid('generation_job_id');
            $t->integer('amount');
            $t->string('status');
            $t->timestamp('expires_at');
            $t->timestamp('committed_at')->nullable();
            $t->timestamp('released_at')->nullable();
            $t->timestamps();
        });
        Schema::create('credit_transactions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('user_id');
            $t->uuid('payment_order_id')->nullable();
            $t->string('type');
            $t->integer('amount');
            $t->string('reason');
            $t->uuid('reference_id')->nullable();
            $t->timestamp('created_at');
        });
        $this->useIsolatedMediaDisks();
    }

    public function test_credit_reservation_needs_no_provider_spend_query_or_cap(): void
    {
        [$credits, $billing, $user, $job] = $this->fixture(GenerateSongJob::class, 'song', 10);
        // This isolated schema intentionally has no provider usage/cap tables.
        $result = $billing->checkAndReserve($user, 'song', $job->id);
        self::assertTrue($result['ok']);
        self::assertSame(10, $result['cost']);
        self::assertSame(1, DB::table('credit_reservations')->count());
        self::assertSame(0, DB::table('credit_transactions')->count());
    }

    #[DataProvider('generationTypes')]
    public function test_each_generation_type_charges_once_only_after_durable_output(string $jobClass, string $billingType, string $mediaType, int $cost): void
    {
        [$credits, $billing, $user, $job] = $this->fixture($jobClass, $billingType, $cost);
        self::assertTrue($credits->checkAndReserve($user, $billingType, $job->id));
        self::assertSame(0, DB::table('credit_transactions')->count());
        Storage::disk('public')->put("test/{$job->id}", str_repeat('x', 2048));
        MediaAsset::create(['clip_id' => $job->clip_id, 'user_id' => $user->id, 'generation_job_id' => $job->id, 'type' => $mediaType, 'storage_disk' => 'public', 'storage_key' => "test/{$job->id}", 'file_size_bytes' => 2048, 'is_temp' => false]);

        self::assertSame($cost, $billing->completeAfterDurableOutput($job->id, $mediaType, ['status' => 'ready']));
        self::assertSame($cost, $billing->completeAfterDurableOutput($job->id, $mediaType, ['status' => 'ready']));
        self::assertSame(100 - $cost, (int) DB::table('users')->where('id', $user->id)->value('credit_balance'));
        self::assertSame(1, DB::table('credit_transactions')->where('reference_id', $job->id)->where('type', 'debit')->count());
        self::assertSame('committed', DB::table('credit_reservations')->where('generation_job_id', $job->id)->value('status'));
        self::assertSame($cost, (int) DB::table('generation_jobs')->where('id', $job->id)->value('credits_reserved'));
        self::assertSame($cost, (int) DB::table('generation_jobs')->where('id', $job->id)->value('credits_charged'));
        self::assertSame('done', DB::table('generation_jobs')->where('id', $job->id)->value('status'));
    }

    public static function generationTypes(): array
    {
        return [
            'song' => [GenerateSongJob::class, 'song', 'song_audio', 10],
            'bed' => [GenerateBedMusicJob::class, 'bed', 'bed_audio', 5],
            'cover' => [GenerateCoverImageJob::class, 'cover', 'cover_image', 3],
            'reel' => [GenerateReelJob::class, 'reel', 'reel_video', 5],
        ];
    }

    public function test_retry_retains_one_reservation_and_terminal_failure_releases_once_without_debit(): void
    {
        [$credits, , $user, $job] = $this->fixture(GenerateSongJob::class, 'song', 10);
        self::assertTrue($credits->checkAndReserve($user, 'song', $job->id));
        self::assertTrue($credits->checkAndReserve($user, 'song', $job->id));
        self::assertSame('held', DB::table('credit_reservations')->where('generation_job_id', $job->id)->value('status'));
        self::assertSame(1, DB::table('credit_reservations')->where('generation_job_id', $job->id)->count());

        $terminal = new GenerationTerminalService($credits);
        self::assertTrue($terminal->fail($job->id, 'queue_attempts_exhausted', $credits));
        self::assertFalse($terminal->fail($job->id, 'queue_attempts_exhausted', $credits));
        self::assertSame('released', DB::table('credit_reservations')->where('generation_job_id', $job->id)->value('status'));
        self::assertSame(0, DB::table('credit_transactions')->where('reference_id', $job->id)->count());
        self::assertSame(100, (int) DB::table('users')->where('id', $user->id)->value('credit_balance'));
    }

    public function test_durable_media_is_required_before_charge(): void
    {
        [$credits, $billing, $user, $job] = $this->fixture(GenerateBedMusicJob::class, 'bed', 5);
        self::assertTrue($credits->checkAndReserve($user, 'bed', $job->id));
        $this->expectException(\RuntimeException::class);
        try {
            $billing->completeAfterDurableOutput($job->id, 'bed_audio');
        } finally {
            self::assertSame(100, (int) DB::table('users')->where('id', $user->id)->value('credit_balance'));
            self::assertSame(0, DB::table('credit_transactions')->count());
            self::assertSame('held', DB::table('credit_reservations')->where('generation_job_id', $job->id)->value('status'));
        }
    }

    public function test_expiry_command_preserves_active_retry_reservation(): void
    {
        [$credits, , $user, $job] = $this->fixture(GenerateSongJob::class, 'song', 10);
        self::assertTrue($credits->checkAndReserve($user, 'song', $job->id));
        DB::table('credit_reservations')->where('generation_job_id', $job->id)->update(['expires_at' => now()->subMinute()]);
        Artisan::call('credits:release-expired');
        self::assertSame('held', DB::table('credit_reservations')->where('generation_job_id', $job->id)->value('status'));
        DB::table('generation_jobs')->where('id', $job->id)->update(['status' => 'failed']);
        Artisan::call('credits:release-expired');
        self::assertSame('released', DB::table('credit_reservations')->where('generation_job_id', $job->id)->value('status'));
    }

    private function fixture(string $jobClass, string $billingType, int $cost): array
    {
        $userId = (string) Str::uuid();
        $clipId = (string) Str::uuid();
        $jobId = (string) Str::uuid();
        DB::table('users')->insert(['id' => $userId, 'credit_balance' => 100]);
        DB::table('clips')->insert(['id' => $clipId, 'user_id' => $userId, 'status' => 'processing']);
        DB::table('generation_jobs')->insert(['id' => $jobId, 'user_id' => $userId, 'clip_id' => $clipId, 'job_class' => $jobClass, 'status' => 'pending']);
        $settings = $this->mock(AdminSettingsService::class, function (MockInterface $mock) use ($billingType, $cost): void {
            $mock->shouldReceive('creditCost')->with($billingType)->andReturn($cost);
        });
        $credits = new CreditService($settings);

        return [$credits, new GenerationBillingService($settings, $credits), User::findOrFail($userId), GenerationJob::findOrFail($jobId)];
    }
}
