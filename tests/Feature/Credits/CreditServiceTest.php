<?php

namespace Tests\Feature\Credits;

use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\CreditService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Tests\TestCase;

class CreditServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('credit_transactions');
        Schema::dropIfExists('credit_reservations');
        Schema::dropIfExists('generation_jobs');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->integer('credit_balance')->default(0);
            $table->timestamps();
        });

        Schema::create('credit_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('generation_job_id');
            $table->integer('amount');
            $table->string('status')->default('held');
            $table->timestamp('expires_at');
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
            $table->timestamp('created_at');
        });

        Schema::create('generation_jobs', function (Blueprint $table): void {
            $table->uuid('parent_generation_job_id')->nullable();
            $table->timestamp('audio_saved_at')->nullable();
            $table->unsignedInteger('cover_sequence')->nullable();
            $table->string('progress_stage')->nullable();
            $table->text('retry_request')->nullable();
            $table->uuid('id')->primary();
            $table->string('job_class');
            $table->integer('credits_reserved')->default(0);
            $table->integer('credits_charged')->nullable();
            $table->timestamps();
        });
    }

    public function test_two_song_holds_cannot_spend_the_same_balance(): void
    {
        [$service, $user, $first] = $this->fixture();
        DB::table('users')->where('id', $user->id)->update(['credit_balance'=>10]);
        $second = (string) Str::uuid();
        DB::table('generation_jobs')->insert(['id'=>$second, 'job_class'=>\App\Jobs\GenerateSongJob::class]);
        self::assertTrue($service->checkAndReserve($user, 'song', $first));
        self::assertFalse($service->checkAndReserve($user, 'song', $second));
        self::assertSame(1, DB::table('credit_reservations')->count());
    }

    public function test_commit_debits_once_and_records_one_timestamped_ledger_entry(): void
    {
        [$service, $user, $jobId] = $this->fixture();

        self::assertTrue($service->checkAndReserve($user, 'song', $jobId));
        $service->commitReservation($jobId);
        $service->commitReservation($jobId);

        self::assertSame(90, (int) DB::table('users')->where('id', $user->id)->value('credit_balance'));
        self::assertSame('committed', DB::table('credit_reservations')->where('generation_job_id', $jobId)->value('status'));
        self::assertNotNull(DB::table('credit_reservations')->where('generation_job_id', $jobId)->value('committed_at'));
        self::assertSame(1, DB::table('credit_transactions')->where('reference_id', $jobId)->count());
        self::assertNotNull(DB::table('credit_transactions')->where('reference_id', $jobId)->value('created_at'));
        self::assertSame(10, (int) DB::table('generation_jobs')->where('id', $jobId)->value('credits_reserved'));
        self::assertSame(10, (int) DB::table('generation_jobs')->where('id', $jobId)->value('credits_charged'));
    }

    public function test_release_preserves_balance_and_prevents_later_commit(): void
    {
        [$service, $user, $jobId] = $this->fixture();

        self::assertTrue($service->checkAndReserve($user, 'song', $jobId));
        $service->releaseReservation($jobId);
        $service->commitReservation($jobId);

        self::assertSame(100, (int) DB::table('users')->where('id', $user->id)->value('credit_balance'));
        self::assertSame('released', DB::table('credit_reservations')->where('generation_job_id', $jobId)->value('status'));
        self::assertNotNull(DB::table('credit_reservations')->where('generation_job_id', $jobId)->value('released_at'));
        self::assertSame(0, DB::table('credit_transactions')->where('reference_id', $jobId)->count());
    }

    public function test_reservation_and_release_are_idempotent(): void
    {
        [$service, $user, $jobId] = $this->fixture();

        self::assertTrue($service->checkAndReserve($user, 'song', $jobId));
        self::assertTrue($service->checkAndReserve($user, 'song', $jobId));
        self::assertSame(1, DB::table('credit_reservations')->where('generation_job_id', $jobId)->count());
        $service->releaseReservation($jobId);
        $service->releaseReservation($jobId);
        self::assertSame('released', DB::table('credit_reservations')->where('generation_job_id', $jobId)->value('status'));
        self::assertFalse($service->checkAndReserve($user, 'song', $jobId));
    }

    private function fixture(): array
    {
        $userId = (string) Str::uuid();
        $jobId = (string) Str::uuid();
        DB::table('users')->insert(['id' => $userId, 'credit_balance' => 100]);
        DB::table('generation_jobs')->insert(['id' => $jobId, 'job_class' => 'App\\Jobs\\GenerateSongJob', 'credits_reserved' => 0]);

        $settings = $this->mock(AdminSettingsService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('creditCost')->with('song')->andReturn(10);
        });

        return [new CreditService($settings), User::findOrFail($userId), $jobId];
    }
}
