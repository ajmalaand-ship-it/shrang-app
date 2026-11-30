<?php

namespace Tests\Feature\Admin;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Models\GenerationJob;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AdminJobRetrySafetyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::dropAllTables();
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('user');
            $table->boolean('is_active')->default(true);
            $table->integer('credit_balance')->default(0);
            $table->rememberToken();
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
            $table->string('job_class');
            $table->string('status');
            $table->unsignedTinyInteger('progress_pct')->default(0);
            $table->string('progress_message')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->integer('credits_reserved')->default(0);
            $table->integer('credits_charged')->nullable();
            $table->timestamps();
        });
    }

    public static function unsafeJobTypes(): array
    {
        return [
            'song' => [GenerateSongJob::class],
            'bed' => [GenerateBedMusicJob::class],
            'cover' => [GenerateCoverImageJob::class],
            'reel' => [GenerateReelJob::class],
        ];
    }

    #[DataProvider('unsafeJobTypes')]
    public function test_admin_retry_fails_closed_without_dispatch_or_state_or_credit_mutation(string $jobClass): void
    {
        Queue::fake();
        $admin = $this->user('admin');
        $job = $this->failedJob($admin, $jobClass);
        $beforeBalance = $admin->credit_balance;

        $response = $this->actingAs($admin)->from('/admin/jobs')->post(route('admin.jobs.retry', $job));

        $response->assertRedirect('/admin/jobs');
        $response->assertSessionHas('error', 'This job cannot be safely retried because the complete original generation parameters are unavailable.');
        Queue::assertNothingPushed();
        $job->refresh();
        self::assertSame('failed', $job->status);
        self::assertSame(3, $job->attempts);
        self::assertSame(10, $job->credits_reserved);
        self::assertNull($job->credits_charged);
        self::assertSame($beforeBalance, $admin->fresh()->credit_balance);
    }

    public function test_non_admin_remains_forbidden(): void
    {
        Queue::fake();
        $user = $this->user('user');
        $job = $this->failedJob($user, GenerateSongJob::class);

        $this->actingAs($user)->post(route('admin.jobs.retry', $job))->assertForbidden();

        Queue::assertNothingPushed();
        self::assertSame('failed', $job->fresh()->status);
    }

    private function user(string $role): User
    {
        return User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Test User',
            'email' => Str::uuid().'@example.test',
            'password' => 'not-used',
            'role' => $role,
            'is_active' => true,
            'credit_balance' => 100,
        ]);
    }

    private function failedJob(User $user, string $jobClass): GenerationJob
    {
        return GenerationJob::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'job_class' => $jobClass,
            'status' => 'failed',
            'progress_pct' => 40,
            'attempts' => 3,
            'credits_reserved' => 10,
            'credits_charged' => null,
        ]);
    }
}
