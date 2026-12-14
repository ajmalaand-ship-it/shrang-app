<?php

namespace Tests\Feature\Generation;

use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Models\GenerationJob;
use App\Services\StaleGenerationDryRunService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class StaleGenerationDryRunCommandTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private string $userId;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::dropAllTables();

        Schema::create('users', fn (Blueprint $t) => [$t->uuid('id')->primary(), $t->integer('credit_balance'), $t->timestamps()]);
        (require database_path('migrations/2026_12_14_010000_create_music_lab_songs_table.php'))->up();
        Schema::create('clips', fn (Blueprint $t) => [$t->uuid('id')->primary(), $t->uuid('user_id'), $t->string('status'), $t->timestamps()]);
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
            $t->integer('credits_reserved')->default(0);
            $t->integer('credits_charged')->nullable();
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
            $t->boolean('is_primary');
            $t->boolean('is_temp');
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
            $t->string('type');
            $t->integer('amount');
            $t->string('reason');
            $t->uuid('reference_id')->nullable();
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('payment_orders', fn (Blueprint $t) => [$t->uuid('id')->primary(), $t->string('status'), $t->timestamps()]);

        $this->userId = (string) Str::uuid();
        $now = now();
        DB::table('users')->insert(['id' => $this->userId, 'credit_balance' => 100, 'created_at' => $now, 'updated_at' => $now]);
        $this->useIsolatedMediaDisks();
    }

    public function test_synthetic_cases_cover_every_required_classification_and_evidence_state(): void
    {
        $cases = $this->syntheticCases();
        $service = app(StaleGenerationDryRunService::class);
        $reports = collect($cases)->mapWithKeys(fn (string $id, string $name): array => [
            $name => $service->classify(GenerationJob::findOrFail($id)),
        ]);

        $all = $reports->pluck('classifications')->flatten()->unique()->all();
        foreach (['safe terminal failure', 'maybe recoverable', 'needs manual review', 'billing-risk', 'media-exists-but-status-stale', 'orphan job'] as $classification) {
            self::assertContains($classification, $all);
        }

        self::assertTrue($reports['failed_released']['automatic_write_safe']);
        self::assertSame('mark_job_failed_preserve_clip', $reports['failed_released']['proposed_reconciliation_action']);
        self::assertSame('released_no_debit', $reports['processing_released']['billing_evidence']['state']);
        self::assertSame('committed_single_debit', $reports['reel_durable']['billing_evidence']['state']);
        self::assertContains('media-exists-but-status-stale', $reports['reel_durable']['classifications']);
        self::assertContains('billing-risk', $reports['billing_risk']['classifications']);
        self::assertContains('debited_without_durable_output', $reports['billing_risk']['billing_risk_reasons']);
        self::assertContains('needs manual review', $reports['draft']['classifications']);
        self::assertContains('orphan job', $reports['orphan']['classifications']);

        foreach ($reports as $report) {
            foreach (['current_job_state', 'clip_state', 'media_evidence', 'billing_evidence', 'proposed_reconciliation_action', 'reason', 'automatic_write_safe', 'decision'] as $field) {
                self::assertArrayHasKey($field, $report);
            }
        }
    }

    public function test_command_performs_only_selects_and_causes_zero_state_changes(): void
    {
        $ids = array_values($this->syntheticCases());
        $before = $this->stateSnapshot();
        $filesBefore = Storage::disk('public')->allFiles();
        $mutations = [];
        DB::listen(function ($query) use (&$mutations): void {
            if (preg_match('/^\s*(insert|update|delete|replace|alter|drop|create|truncate)\b/i', $query->sql)) {
                $mutations[] = $query->sql;
            }
        });
        Queue::fake();

        $exit = Artisan::call('generation:reconcile-stale-dry-run', ['--job-id' => $ids, '--json' => true]);

        self::assertSame(0, $exit, Artisan::output());
        self::assertSame([], $mutations, 'The dry-run issued a mutating SQL statement.');
        self::assertSame($before, $this->stateSnapshot());
        self::assertSame($filesBefore, Storage::disk('public')->allFiles());
        Queue::assertNothingPushed();
    }

    public function test_command_refuses_an_unscoped_run_without_changes(): void
    {
        $this->syntheticCases();
        $before = $this->stateSnapshot();

        self::assertSame(1, Artisan::call('generation:reconcile-stale-dry-run'));
        self::assertStringContainsString('requires at least one explicit --job-id', Artisan::output());
        self::assertSame($before, $this->stateSnapshot());
    }

    private function syntheticCases(): array
    {
        $processingHeld = $this->job('processing', 'pending');
        $this->reservation($processingHeld, 'held');
        $failedReleased = $this->job('failed', 'pending');
        $this->reservation($failedReleased, 'released');
        $draft = $this->job('draft', 'pending');
        $reelDurable = $this->job('ready', 'running', GenerateReelJob::class, 10);
        $this->reservation($reelDurable, 'committed');
        $this->debit($reelDurable);
        $this->media($reelDurable, 'reel_video');
        $reelMissing = $this->job('ready', 'running', GenerateReelJob::class);
        $billingRisk = $this->job('processing', 'pending', GenerateSongJob::class, 10);
        $this->reservation($billingRisk, 'committed');
        $this->debit($billingRisk);
        $processingReleased = $this->job('processing', 'pending');
        $this->reservation($processingReleased, 'released');
        $inconsistent = $this->job('processing', 'pending', GenerateSongJob::class, 10);
        $this->reservation($inconsistent, 'released');
        $this->debit($inconsistent);
        $orphan = $this->job(null, 'pending');

        return ['processing_held' => $processingHeld, 'failed_released' => $failedReleased, 'draft' => $draft, 'reel_durable' => $reelDurable, 'reel_missing' => $reelMissing, 'billing_risk' => $billingRisk, 'processing_released' => $processingReleased, 'inconsistent' => $inconsistent, 'orphan' => $orphan];
    }

    private function job(?string $clipStatus, string $jobStatus, string $jobClass = GenerateSongJob::class, ?int $charged = null): string
    {
        $now = now()->subDays(10);
        $clipId = $clipStatus === null ? null : (string) Str::uuid();
        if ($clipId) {
            DB::table('clips')->insert(['id' => $clipId, 'user_id' => $this->userId, 'status' => $clipStatus, 'created_at' => $now, 'updated_at' => $now]);
        }
        $jobId = (string) Str::uuid();
        DB::table('generation_jobs')->insert([
            'id' => $jobId, 'user_id' => $this->userId, 'clip_id' => $clipId, 'job_class' => $jobClass,
            'status' => $jobStatus, 'credits_reserved' => 10, 'credits_charged' => $charged,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        return $jobId;
    }

    private function reservation(string $jobId, string $status): void
    {
        $now = now()->subDays(10);
        DB::table('credit_reservations')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $this->userId, 'generation_job_id' => $jobId,
            'amount' => 10, 'status' => $status, 'expires_at' => $now,
            'committed_at' => $status === 'committed' ? $now : null,
            'released_at' => $status === 'released' ? $now : null,
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function debit(string $jobId): void
    {
        DB::table('credit_transactions')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $this->userId, 'type' => 'debit', 'amount' => 10,
            'reason' => 'synthetic dry-run fixture', 'reference_id' => $jobId, 'created_at' => now()->subDays(10),
        ]);
    }

    private function media(string $jobId, string $type): void
    {
        $job = DB::table('generation_jobs')->where('id', $jobId)->first();
        DB::table('media_assets')->insert([
            'id' => (string) Str::uuid(), 'clip_id' => $job->clip_id, 'user_id' => $this->userId,
            'generation_job_id' => $jobId, 'type' => $type, 'storage_disk' => 'public',
            'storage_key' => "synthetic/{$jobId}.bin", 'file_size_bytes' => 128,
            'is_primary' => true, 'is_temp' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Storage::disk('public')->put("synthetic/{$jobId}.bin", 'synthetic');
    }

    private function stateSnapshot(): array
    {
        return collect(['users', 'clips', 'generation_jobs', 'media_assets', 'credit_reservations', 'credit_transactions', 'payment_orders'])
            ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all()])
            ->all();
    }
}
