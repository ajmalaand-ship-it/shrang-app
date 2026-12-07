<?php

namespace Tests\Feature\Analytics;

use App\Http\Controllers\Auth\RegisterController;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\User;
use App\Services\AccountWriteGuard;
use App\Services\EmailVerificationPolicy;
use App\Services\GenerationTerminalService;
use App\Services\ProductAnalytics;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Billing\GenerationBillingLifecycleTest;

class ProductGenerationAnalyticsTest extends GenerationBillingLifecycleTest
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['analytics.posthog_token' => 'synthetic-project', 'analytics.posthog_host' => 'https://analytics.test']);
        Http::preventStrayRequests();
        (require base_path('database/migrations/2026_05_24_133852_create_admin_settings_table.php'))->up();
        Http::fake(['analytics.test/*' => Http::response(['status' => 1])]);
        Schema::table('generation_jobs', function (Blueprint $t) {
            $t->timestamp('started_at')->nullable();
            $t->integer('attempts')->default(0);
        });
        Schema::table('clips', function (Blueprint $t) {
            $t->string('visibility')->default('private');
        });
    }

    #[DataProvider('generationTypes')]
    public function test_each_generation_type_charges_once_only_after_durable_output(string $jobClass, string $billingType, string $mediaType, int $cost): void
    {
        parent::test_each_generation_type_charges_once_only_after_durable_output($jobClass, $billingType, $mediaType, $cost);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['event'] === $billingType.'_generation_succeeded' && $r['properties']['credits_used'] === $cost && $r['properties']['platform'] === 'web');
    }

    #[DataProvider('generationTypes')]
    public function test_terminal_failure_and_retry_emit_one_logical_outcome(string $class, string $type, string $media, int $cost): void
    {
        $u = User::create(['credit_balance' => 100]);
        Http::fake(['analytics.test/*' => Http::response(['status' => 1])]);
        $j = GenerationJob::create(['user_id' => $u->id, 'job_class' => $class, 'status' => 'pending']);
        AccountWriteGuard::startGeneration($j->id);
        AccountWriteGuard::startGeneration($j->id);
        app(GenerationTerminalService::class)->fail($j->id, 'queue_attempts_exhausted');
        app(GenerationTerminalService::class)->fail($j->id, 'queue_attempts_exhausted');
        $events = Http::recorded()->map(fn ($x) => $x[0]['event'])->all();
        self::assertSame(1, count(array_filter($events, fn ($e) => $e === $type.'_generation_failed')));
        self::assertSame(in_array($type, ['song', 'bed']) ? 1 : 0, count(array_filter($events, fn ($e) => $e === $type.'_generation_started')));
        self::assertSame('failed', $j->fresh()->status);
        self::assertSame(100, $u->fresh()->credit_balance);
    }

    public function test_rollback_emits_nothing_and_commit_sends_after_locks_release(): void
    {
        DB::beginTransaction();
        User::create(['credit_balance' => 0]);
        Http::assertNothingSent();
        DB::rollBack();
        Http::assertNothingSent();
        Http::fake(function ($r) {
            self::assertSame(0, DB::transactionLevel());

            return Http::response(['status' => 1]);
        });
        DB::transaction(fn () => User::create(['credit_balance' => 0]));
        Http::assertSentCount(1);
    }

    public function test_deduplication_and_payload_allowlist(): void
    {
        $a = app(ProductAnalytics::class);
        $time = '2026-09-15T00:00:00Z';
        $props = ['lyrics' => 'PRIVATE', 'email' => 'PRIVATE', 'prompt' => 'PRIVATE', 'card' => 'PRIVATE', 'amount_cents' => 500];
        $a->capture('credit_purchase_completed', 'internal-user', 'payment:immutable:completed', $time, $props);
        $a->capture('credit_purchase_completed', 'internal-user', 'payment:immutable:completed', $time, $props);
        $requests = Http::recorded();
        self::assertSame($requests[0][0]->data(), $requests[1][0]->data());
        self::assertStringNotContainsString('PRIVATE', json_encode($requests[0][0]->data()));
        self::assertSame('internal-user', $requests[0][0]['properties']['distinct_id']);
    }

    public function test_outage_does_not_fail_success_or_credits(): void
    {
        Http::fake(fn () => throw new ConnectionException('PRIVATE'));
        parent::test_each_generation_type_charges_once_only_after_durable_output(GenerateSongJob::class, 'song', 'song_audio', 10);
    }

    public function test_publish_and_account_creation_survive_rejection(): void
    {
        Http::fake(['analytics.test/*' => Http::response([], 503)]);
        $u = User::create(['credit_balance' => 0]);
        $u->update(['credit_balance' => 1]);
        $clip = Clip::create(['user_id' => $u->id, 'status' => 'ready', 'visibility' => 'private']);
        DB::transaction(fn () => $clip->update(['visibility' => 'public']));
        $clip->update(['visibility' => 'public']);
        Http::assertSentCount(2);
        self::assertSame('public', $clip->fresh()->visibility);
    }

    public function test_real_registration_path_emits_once_even_during_outage(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('name');
            $t->string('email');
            $t->string('password');
            $t->string('preferred_language')->nullable();
            $t->string('role');
            $t->boolean('is_active');
        });
        Mail::fake();
        (require base_path('database/migrations/2026_11_30_100000_add_signup_bonus_protection.php'))->up();
        (require base_path('database/migrations/2026_11_30_110000_track_google_password_setup.php'))->up();
        $this->mock(\App\Services\TurnstileVerifier::class)->shouldReceive('passes')->once()->andReturn(true);
        $this->mock(EmailVerificationPolicy::class, fn ($m) => $m->shouldReceive('enabled')->andReturn(false));
        Http::fake(fn () => throw new ConnectionException('PRIVATE'));
        $request = Request::create('/register', 'POST', ['name' => 'PRIVATE_NAME', 'email' => 'private@example.test', 'password' => 'PRIVATE_PASSWORD', 'password_confirmation' => 'PRIVATE_PASSWORD']);
        $response = app(RegisterController::class)->store($request);
        self::assertSame(302, $response->getStatusCode());
        self::assertSame(1, User::count());
        self::assertNotNull(auth()->id());
        // Connection exceptions are swallowed; retrying unrelated profile updates creates no new account event.
        Http::fake(['analytics.test/*' => Http::response(['status' => 1])]);
        User::first()->update(['credit_balance' => 30]);
        Http::assertNothingSent();
    }

    public function test_registration_success_and_private_fields_excluded(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('name');
            $t->string('email');
            $t->string('password');
            $t->string('preferred_language')->nullable();
            $t->string('role');
            $t->boolean('is_active');
        });
        Mail::fake();
        (require base_path('database/migrations/2026_11_30_100000_add_signup_bonus_protection.php'))->up();
        (require base_path('database/migrations/2026_11_30_110000_track_google_password_setup.php'))->up();
        $this->mock(\App\Services\TurnstileVerifier::class)->shouldReceive('passes')->once()->andReturn(true);
        $this->mock(EmailVerificationPolicy::class, fn ($m) => $m->shouldReceive('enabled')->andReturn(false));
        $request = Request::create('/register', 'POST', ['name' => 'PRIVATE_NAME', 'email' => 'private@example.test', 'password' => 'PRIVATE_PASSWORD', 'password_confirmation' => 'PRIVATE_PASSWORD']);
        app(RegisterController::class)->store($request);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['event'] === 'account_created' && $r['properties']['distinct_id'] === (string) auth()->id());
        $body = json_encode(Http::recorded()[0][0]->data());
        self::assertStringNotContainsString('PRIVATE', $body);
        self::assertStringNotContainsString('private@example.test', $body);
    }

    public function test_initial_public_clip_emits_once(): void
    {
        $u = User::create(['credit_balance' => 0]);
        Http::fake(['analytics.test/*' => Http::response(['status' => 1])]);
        $c = Clip::create(['user_id' => $u->id, 'status' => 'processing', 'visibility' => 'public']);
        $c->update(['status' => 'ready']);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['event'] === 'clip_published_public');
    }

    public function test_nested_rollback_discards_only_rolled_back_events(): void
    {
        DB::beginTransaction();
        DB::beginTransaction();
        User::create(['credit_balance' => 0]);
        DB::rollBack();
        User::create(['credit_balance' => 1]);
        Http::assertNothingSent();
        DB::commit();
        Http::assertSentCount(1);
    }
}
