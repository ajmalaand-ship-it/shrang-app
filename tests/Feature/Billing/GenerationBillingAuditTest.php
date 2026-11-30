<?php

namespace Tests\Feature\Billing;

use App\Services\GenerationBillingAuditService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class GenerationBillingAuditTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['credit_transactions', 'credit_reservations', 'generation_jobs'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('generation_jobs', function (Blueprint $t): void {
            $t->uuid('parent_generation_job_id')->nullable();
            $t->timestamp('audio_saved_at')->nullable();
            $t->unsignedInteger('cover_sequence')->nullable();
            $t->string('progress_stage')->nullable();
            $t->text('retry_request')->nullable();
            $t->uuid('id')->primary();
            $t->integer('credits_reserved')->default(0);
            $t->integer('credits_charged')->nullable();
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
    }

    public function test_five_known_patterns_are_classified_deterministically_and_command_is_read_only(): void
    {
        $user = (string) Str::uuid();
        $committed = $this->job(10, 0);
        $this->reservation($user, $committed, 'committed', 10);
        $this->debit($user, $committed, 10);
        $declaredOnly = $this->job(10, null);
        $released = $this->job(10, 0);
        $this->reservation($user, $released, 'released', 10);
        $releasedStale = $this->job(10, 10);
        $this->reservation($user, $releasedStale, 'released', 10);
        $none = $this->job(0, null);
        $ids = [$committed, $declaredOnly, $released, $releasedStale, $none];

        $report = (new GenerationBillingAuditService)->audit($ids);
        self::assertSame(['safe correction', 'unknown/unrecoverable', 'safe correction', 'safe correction', 'unknown/unrecoverable'], array_column($report, 'classification'));
        self::assertSame([false, true, false, false, true], array_column($report, 'manual_review'));
        self::assertStringContainsString('metadata', $report[0]['contradiction']);
        self::assertStringContainsString('without reservation', $report[1]['contradiction']);
        self::assertSame('none', $report[2]['contradiction']);
        self::assertStringContainsString('stale charged metadata', $report[3]['contradiction']);
        self::assertStringContainsString('No reservation', $report[4]['contradiction']);

        $mutations = [];
        DB::listen(function ($query) use (&$mutations): void {
            if (preg_match('/^\s*(insert|update|delete|replace|alter|drop|create|truncate)\b/i', $query->sql)) {
                $mutations[] = $query->sql;
            }
        });
        self::assertSame(0, Artisan::call('generation:audit-billing', ['--job-id' => $ids, '--json' => true]));
        $commandReport = json_decode(Artisan::output(), true);
        self::assertTrue($commandReport['read_only']);
        self::assertCount(5, $commandReport['jobs']);
        self::assertSame([], $mutations);
        self::assertArrayNotHasKey('user_id', $commandReport['jobs'][0]);
    }

    public function test_command_requires_explicit_valid_ids(): void
    {
        self::assertSame(2, Artisan::call('generation:audit-billing', ['--json' => true]));
        self::assertSame(2, Artisan::call('generation:audit-billing', ['--job-id' => ['not-an-id'], '--json' => true]));
    }

    private function job(int $reserved, ?int $charged): string
    {
        $id = (string) Str::uuid();
        DB::table('generation_jobs')->insert(['id' => $id, 'credits_reserved' => $reserved, 'credits_charged' => $charged]);

        return $id;
    }

    private function reservation(string $user, string $job, string $status, int $amount): void
    {
        DB::table('credit_reservations')->insert(['id' => (string) Str::uuid(), 'user_id' => $user, 'generation_job_id' => $job, 'amount' => $amount, 'status' => $status, 'expires_at' => now()->addHour()]);
    }

    private function debit(string $user, string $job, int $amount): void
    {
        DB::table('credit_transactions')->insert(['id' => (string) Str::uuid(), 'user_id' => $user, 'type' => 'debit', 'amount' => $amount, 'reason' => 'song_generation', 'reference_id' => $job, 'created_at' => now()]);
    }
}
