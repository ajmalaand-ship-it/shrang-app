<?php

namespace Tests\Feature;

use App\Models\AiUsageLog;
use App\Models\GenerationJob;
use App\Models\WebhookEvent;
use App\Services\AI\AIUsageTracker;
use App\Services\AI\GeminiProvider;
use App\Services\FailurePresentationService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SensitiveDiagnosticSourcePreventionTest extends TestCase
{
    private const PRIVATE_TEXT = 'private-prompt lyrics Authorization: Bearer test-token /home/private/output provider-body';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        Schema::dropAllTables();

        // Generation job inserts lock the owning user; every job has one in the real schema.
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->timestamp('deletion_started_at')->nullable();
        });
        Schema::create('generation_jobs', function (Blueprint $table): void {
            $table->uuid('parent_generation_job_id')->nullable();
            $table->timestamp('audio_saved_at')->nullable();
            $table->unsignedInteger('cover_sequence')->nullable();
            $table->string('progress_stage')->nullable();
            $table->text('retry_request')->nullable();
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('job_class');
            $table->string('status');
            $table->json('provider_response')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
        Schema::create('ai_usage_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('provider');
            $table->string('capability');
            $table->string('status');
            $table->string('error_code')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
        Schema::create('webhook_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('source');
            $table->string('event_type');
            $table->string('idempotency_key')->unique();
            $table->json('payload');
            $table->boolean('signature_verified');
            $table->string('status');
            $table->text('error_message')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function test_new_generation_diagnostics_are_allowlisted_before_persistence(): void
    {
        $userId = (string) Str::uuid();
        DB::table('users')->insert(['id' => $userId]);
        $job = GenerationJob::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'job_class' => 'SyntheticJob',
            'status' => 'failed',
            'error_message' => 'FFmpeg failed at '.self::PRIVATE_TEXT,
            'provider_response' => [
                'status' => 'error',
                'provider' => 'synthetic',
                'model' => 'safe-model-v1',
                'prompt' => self::PRIVATE_TEXT,
                'body' => self::PRIVATE_TEXT,
                'audio_data' => str_repeat('A', 1000),
                'headers' => ['Authorization' => 'Bearer test-token'],
            ],
        ])->fresh();

        self::assertSame('media_processing_failure', $job->error_message);
        self::assertSame([
            'status' => 'error',
            'provider' => 'synthetic',
            'model' => 'safe-model-v1',
        ], $job->provider_response);
        self::assertStringNotContainsString(self::PRIVATE_TEXT, json_encode($job->getAttributes(), JSON_THROW_ON_ERROR));
    }

    public function test_new_ai_usage_and_webhook_errors_store_only_bounded_categories(): void
    {
        $usage = AiUsageLog::query()->create([
            'id' => (string) Str::uuid(),
            'provider' => 'synthetic',
            'capability' => 'song',
            'status' => 'error',
            'error_code' => 'HTTP 500 '.self::PRIVATE_TEXT,
            'created_at' => now(),
        ])->fresh();
        $event = WebhookEvent::query()->create([
            'id' => (string) Str::uuid(),
            'source' => 'stripe',
            'event_type' => 'synthetic.event',
            'idempotency_key' => 'synthetic-event',
            'payload' => ['preserved' => true],
            'signature_verified' => true,
            'status' => 'failed',
            'error_message' => self::PRIVATE_TEXT,
            'created_at' => now(),
        ])->fresh();

        self::assertSame('provider_unavailable', $usage->error_code);
        self::assertSame('media_processing_failure', $event->error_message);
        self::assertSame(['preserved' => true], $event->payload);
    }

    public function test_definite_rate_limit_usage_persists_only_the_new_safe_category(): void
    {
        $usage = AiUsageLog::query()->create([
            'id' => (string) Str::uuid(),
            'provider' => 'synthetic',
            'capability' => 'song',
            'status' => 'error',
            'error_code' => 'HTTP 429 '.self::PRIVATE_TEXT,
            'created_at' => now(),
        ])->fresh();
        AiUsageLog::query()->create([
            'id' => (string) Str::uuid(), 'provider' => 'synthetic', 'capability' => 'song',
            'status' => 'success', 'error_code' => 'HTTP 429 stale value', 'created_at' => now(),
        ]);
        AiUsageLog::query()->create([
            'id' => (string) Str::uuid(), 'provider' => 'synthetic', 'capability' => 'song',
            'status' => 'error', 'error_code' => 'provider_unavailable', 'created_at' => now(),
        ]);
        AiUsageLog::query()->create([
            'id' => (string) Str::uuid(), 'provider' => 'synthetic', 'capability' => 'song',
            'status' => 'timeout', 'error_code' => 'timeout', 'created_at' => now(),
        ]);
        DB::table('ai_usage_logs')->insert([
            ['id' => (string) Str::uuid(), 'provider' => 'legacy', 'capability' => 'song', 'status' => 'error', 'error_code' => 'HTTP 429 legacy-safe-marker', 'created_at' => now()],
            ['id' => (string) Str::uuid(), 'provider' => 'legacy', 'capability' => 'song', 'status' => 'error', 'error_code' => 'unrelated legacy text', 'created_at' => now()],
        ]);

        self::assertSame('provider_rate_limited', $usage->error_code);
        self::assertSame(2, AiUsageLog::query()->rateLimited()->count());
        self::assertStringNotContainsString(self::PRIVATE_TEXT, json_encode($usage->getAttributes(), JSON_THROW_ON_ERROR));
    }

    public function test_support_delivery_failure_logs_only_the_ticket_id_and_delivery_name(): void
    {
        \Illuminate\Support\Facades\Mail::shouldReceive('send')->twice()->andThrow(new \RuntimeException(self::PRIVATE_TEXT));
        $message = new \App\Models\SupportMessage([
            'name' => 'Private Person', 'email' => 'private@example.test',
            'subject' => 'Other', 'message' => self::PRIVATE_TEXT,
        ]);
        $message->id = (string) \Illuminate\Support\Str::uuid();
        foreach (['owner_mail_id', 'confirmation_mail_id'] as $delivery) {
            Log::shouldReceive('error')->once()->with('Support email delivery could not be confirmed.', [
                'support_message_id' => $message->id, 'delivery' => $delivery,
            ]);
        }
        app(\App\Services\SupportInbox::class)->notify($message);
    }

    public function test_provider_http_failure_logs_status_only_and_returns_safe_error(): void
    {
        config(['ai.gemini.api_key' => 'synthetic-key', 'ai.gemini.base_url' => 'https://provider.invalid']);
        Http::fake(['*' => Http::response(self::PRIVATE_TEXT, 500)]);
        Log::shouldReceive('error')->once()->with('GeminiProvider error', ['status' => 500]);

        $result = (new GeminiProvider)->processLyrics(['lyrics' => self::PRIVATE_TEXT]);

        self::assertSame('error', $result['status']);
        self::assertSame('provider_unavailable', $result['error']);
        self::assertStringNotContainsString(self::PRIVATE_TEXT, json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function test_usage_tracker_fallback_logs_only_exception_class_and_safe_code(): void
    {
        Schema::drop('ai_usage_logs');
        Log::shouldReceive('error')->once()->with('AIUsageTracker failed to write log', [
            'exception' => QueryException::class,
            'failure_code' => 'usage_persistence_failure',
        ]);

        (new AIUsageTracker)->track([
            'provider' => 'synthetic',
            'capability' => 'song',
            'status' => 'error',
            'error_code' => self::PRIVATE_TEXT,
            'prompt' => self::PRIVATE_TEXT,
        ]);
    }

    public function test_safe_categories_keep_existing_failure_presentation_useful(): void
    {
        $presenter = app(FailurePresentationService::class);

        self::assertSame('Provider unavailable / rate limited', $presenter->operationalReason('provider_unavailable'));
        self::assertSame('Provider rejected request', $presenter->operationalReason('provider_rejected'));
        self::assertSame('Generation failed', $presenter->jobOperationalReason('generation_lifecycle_failure'));
        self::assertSame('Audio or media processing failed', $presenter->jobOperationalReason('media_processing_failure'));
    }

    public function test_reel_and_payment_sources_have_no_raw_diagnostic_log_contexts(): void
    {
        $reel = file_get_contents(app_path('Jobs/GenerateReelJob.php'));
        $payment = file_get_contents(app_path('Services/PaymentService.php'));
        $webhook = file_get_contents(app_path('Jobs/ProcessWebhookJob.php'));

        foreach (['title_output', 'round_output', 'glow_output', "'image_path' => \$imagePath", "'audio_path' => \$audioPath", "'output' => \$ffmpegOutput"] as $unsafe) {
            self::assertStringNotContainsString($unsafe, $reel);
        }
        self::assertStringNotContainsString('["error" => $e->getMessage()]', $payment);
        self::assertStringNotContainsString("'error' => \$e->getMessage()", $webhook);
        self::assertStringContainsString("'failure_code' => 'webhook_processing_failure'", $webhook);
    }
}
