<?php

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\AI\AIService;
use App\Services\AI\AIUsageTracker;
use App\Services\AI\LyriaPricing;
use App\Services\AI\LyriaProvider;
use App\Services\AI\ProviderExposure;
use App\Services\RateLimiterService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Grammars\MySqlGrammar;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\BuildsProviderExposureSchema;
use Tests\TestCase;

class ProviderExposureTest extends TestCase
{
    use BuildsProviderExposureSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildProviderExposureSchema();
        Http::preventStrayRequests();
    }

    private function key(): string
    {
        return hash('sha256', (string) Str::uuid());
    }

    private function cap(string $amount): void
    {
        DB::table('admin_settings')->updateOrInsert(['key' => 'daily_spend_cap_usd'], ['value' => $amount]);
    }

    private function invoke(?string $key = null, ?\Closure $prepare = null, int $count = 1): mixed
    {
        return app(ProviderExposure::class)->invoke($key ?? $this->key(), 'developer', 'lyria-3-clip-preview', $count, $prepare ?? fn () => fn () => true);
    }

    private function denied(\Closure $call): void
    {
        try {
            $call();
            $this->fail('Must deny unsafe provider authorization.');
        } catch (RuntimeException $e) {
            $this->assertNotSame('', $e->getMessage());
        }
    }

    public function test_verified_prices_and_billable_counts_use_exact_money(): void
    {
        $p = app(LyriaPricing::class);
        $this->assertSame(120000, $p->quote('developer', 'lyria-3-clip-preview', 3)['micro_usd']);
        $this->assertSame(80000, $p->quote('developer', 'lyria-3-pro-preview', 1)['micro_usd']);
        $this->assertStringContainsString('2026-09-09', $p->quote('developer', 'lyria-3-clip-preview', 1)['reference']);
        $this->assertSame(50000000, ProviderExposure::microUsd('50'));
        $this->assertSame(1, ProviderExposure::microUsd('0.000001'));
        $this->denied(fn () => ProviderExposure::microUsd(0.04));
        $this->denied(fn () => $p->quote('vertex', 'lyria-002', 1));
    }

    public function test_unknown_price_or_missing_identity_never_reaches_provider(): void
    {
        $this->denied(fn () => app(ProviderExposure::class)->invoke($this->key(), 'unknown', 'unknown', 1, fn () => $this->fail('must not prepare')));
        $this->denied(fn () => app(ProviderExposure::class)->invoke('', 'developer', 'lyria-3-clip-preview', 1, fn () => $this->fail('must not prepare')));
        $this->assertDatabaseCount('provider_exposures', 0);
        Http::assertNothingSent();
    }

    public function test_reservation_is_committed_before_provider_and_null_settled_counts(): void
    {
        $this->cap('0.04');
        $key = $this->key();
        $this->invoke($key, function () {
            $this->assertSame(0, DB::transactionLevel());
            $this->assertSame('reserved', DB::table('provider_exposures')->value('state'));

            return function () {
                $this->assertSame(0, DB::transactionLevel());
                $this->assertSame('chargeable', DB::table('provider_exposures')->value('state'));

                return true;
            };
        });
        $this->assertNull(DB::table('provider_exposures')->value('settled_cost_usd'));
        $this->assertTrue($this->invoke());
        $this->assertDatabaseCount('provider_exposures', 2);
    }

    public function test_distinct_inflight_requests_are_not_subject_to_money_cap(): void
    {
        $this->cap('0.04');
        $this->invoke(null, function () {
            $this->assertTrue($this->invoke());

            return fn () => true;
        });
        $this->assertDatabaseCount('provider_exposures', 2);
    }

    public function test_larger_billable_count_is_reserved_in_full(): void
    {
        $this->cap('0.08');
        $this->invoke(null, null, 3);
        $this->assertSame(120000, (int) DB::table('provider_exposures')->value('authorized_micro_usd'));
    }

    public function test_pre_provider_failure_releases_but_transport_or_downstream_failure_does_not(): void
    {
        $this->cap('0.04');
        $this->denied(fn () => $this->invoke(null, fn () => throw new RuntimeException('preparation failed')));
        $this->assertSame('released', DB::table('provider_exposures')->value('state'));
        $this->denied(fn () => $this->invoke(null, fn () => fn () => throw new RuntimeException('timeout or downstream failure')));
        $this->assertSame(1, DB::table('provider_exposures')->where('state', 'chargeable')->count());
        $this->assertTrue($this->invoke());
    }

    public function test_duplicate_does_not_make_second_paid_request_even_after_rollover(): void
    {
        $key = $this->key();
        $this->invoke($key);
        $this->travel(1)->days();
        $this->denied(fn () => $this->invoke($key));
        $this->assertDatabaseCount('provider_exposures', 1);
    }

    public function test_utc_midnight_resets_day_without_using_application_timezone(): void
    {
        config(['app.timezone' => 'Pacific/Honolulu']);
        $this->travelTo(Carbon::parse('2026-09-10 23:59:59', 'UTC'));
        $this->cap('0.04');
        $this->invoke();
        $this->assertTrue($this->invoke());
        $this->travel(2)->seconds();
        $this->invoke();
        $this->assertSame(['2026-09-10', '2026-09-10', '2026-09-11'], DB::table('provider_exposures')->orderBy('utc_day')->pluck('utc_day')->all());
    }

    public function test_reservation_crossing_midnight_rechecks_and_counts_in_new_day(): void
    {
        $this->travelTo(Carbon::parse('2026-09-10 23:59:59', 'UTC'));
        $this->cap('0.04');
        $this->invoke(null, function () {
            $this->travel(2)->seconds();
            $this->assertTrue($this->invoke());

            return fn () => true;
        });
        $this->assertSame('2026-09-11', DB::table('provider_exposures')->value('utc_day'));
    }

    public function test_historical_and_current_unknown_costs_are_preserved_without_blocking(): void
    {
        $this->travelTo(Carbon::parse('2026-09-10 12:00:00', 'UTC'));
        $row = ['id' => (string) Str::uuid(), 'provider' => 'lyria', 'capability' => 'song', 'status' => 'success', 'created_at' => '2026-09-09 12:00:00'];
        DB::table('ai_usage_logs')->insert($row);
        $this->invoke();
        $this->assertNull(DB::table('ai_usage_logs')->value('provider_cost_usd'));
        DB::table('ai_usage_logs')->insert([...$row, 'id' => (string) Str::uuid(), 'created_at' => '2026-09-10 11:00:00']);
        $this->assertTrue($this->invoke());
        $this->assertDatabaseCount('ai_usage_logs', 2);
    }

    public function test_settled_cost_does_not_block_dispatch(): void
    {
        $this->cap('0.12');
        $this->invoke();
        DB::table('provider_exposures')->update(['settled_cost_usd' => '0.10']);
        $this->assertTrue($this->invoke());
    }

    public function test_outer_transaction_cannot_allow_uncommitted_authorization(): void
    {
        DB::beginTransaction();
        $this->denied(fn () => $this->invoke());
        DB::rollBack();
        $this->assertDatabaseCount('provider_exposures', 0);
    }

    public function test_usage_link_prevents_double_counting_but_actual_known_legacy_cost_counts(): void
    {
        $this->cap('0.12');
        $key = $this->key();
        $this->invoke($key);
        DB::table('provider_exposures')->update(['settled_cost_usd' => '0.05']);
        $row = ['id' => (string) Str::uuid(), 'provider' => 'lyria', 'capability' => 'song', 'status' => 'success', 'created_at' => now('UTC')];
        DB::table('ai_usage_logs')->insert([...$row, 'provider_exposure_key' => $key]);
        $this->assertTrue($this->invoke());
        DB::table('ai_usage_logs')->insert([...$row, 'id' => (string) Str::uuid(), 'provider_cost_usd' => '0.02']);
        $this->assertTrue($this->invoke());
        $this->assertSame(3, DB::table('provider_exposures')->count());
    }

    public function test_additive_mysql_migration_sql_and_existing_rows_are_preserved(): void
    {
        $connection = DB::connection();
        $original = $connection->getSchemaGrammar();
        SQLiteConnection::macro('isMaria', fn () => true);
        try {
            $connection->setSchemaGrammar(new MySqlGrammar($connection));
            $queries = $connection->pretend(fn () => (require base_path('database/migrations/2026_09_09_120000_add_provider_exposure_accounting.php'))->up());
            $sql = implode(";\n", array_column($queries, 'query'));
            $this->assertStringContainsString('create table `provider_exposures`', $sql);
            $this->assertStringContainsString('alter table `ai_usage_logs` add', $sql);
            $this->assertDoesNotMatchRegularExpression('/\b(drop|delete|update|truncate)\b/i', $sql);
            file_put_contents(storage_path('framework/testing/g2-migration-mysql.sql'), $sql);
        } finally {
            $connection->setSchemaGrammar($original);
        }
    }

    public function test_service_usage_tracks_exposure_without_synthesizing_settled_cost(): void
    {
        $settings = \Mockery::mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->andReturn('dev_clip_30');
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['inlineData' => ['data' => base64_encode('synthetic')]]]]]]])]);
        $service = new AIService(new LyriaProvider($settings), new AIUsageTracker);
        $this->assertSame('done', $service->generateMusic(['generation_job_id' => (string) Str::uuid()])['status']);
        $this->assertSame(DB::table('provider_exposures')->value('request_key'), DB::table('ai_usage_logs')->value('provider_exposure_key'));
        $this->assertNull(DB::table('ai_usage_logs')->value('provider_cost_usd'));
        $this->assertTrue($this->invoke());
    }

    public function test_real_lyria_adapter_is_guarded_and_retry_does_not_repeat_http(): void
    {
        $settings = \Mockery::mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->andReturn('dev_clip_30');
        $this->cap('0.04');
        $provider = new LyriaProvider($settings);
        $id = (string) Str::uuid();
        Http::fake(function ($request) {
            $this->assertSame('chargeable', DB::table('provider_exposures')->value('state'));
            $this->assertSame(1, (int) DB::table('provider_exposures')->value('billable_count'));
            $this->assertArrayNotHasKey('candidateCount', $request->data()['generationConfig']);

            return Http::response(['candidates' => [['content' => ['parts' => [['inlineData' => ['data' => base64_encode('synthetic')]]]]]]]);
        });
        $this->assertSame('done', $provider->generateMusic(['generation_job_id' => $id])['status']);
        $this->assertSame('error', $provider->generateMusic(['generation_job_id' => $id])['status']);
        $this->assertSame('done', $provider->generateMusic(['generation_job_id' => (string) Str::uuid()])['status']);
        Http::assertSentCount(2);
    }

    public function test_above_fifty_and_one_hundred_dollars_never_blocks_real_adapter(): void
    {
        $settings = \Mockery::mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->andReturn('dev_clip_30');
        $provider = new LyriaProvider($settings);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['inlineData' => ['data' => base64_encode('synthetic')]]]]]]])]);
        $this->invoke();
        foreach (['50.01', '100.01', '999999.99'] as $amount) {
            DB::table('provider_exposures')->update(['authorized_micro_usd' => ProviderExposure::microUsd($amount), 'settled_cost_usd' => $amount]);
            foreach (['0', '1', '50', 'invalid'] as $obsoleteSetting) {
                $this->cap($obsoleteSetting);
                $this->assertSame('done', $provider->generateMusic(['generation_job_id' => (string) Str::uuid()])['status']);
            }
        }
        Http::assertSentCount(12);
        $this->assertDatabaseCount('provider_exposures', 13);
    }

    public function test_provider_quota_failure_is_safe_terminal_and_duplicate_never_dispatches_again(): void
    {
        $settings = \Mockery::mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->andReturn('dev_clip_30');
        $provider = new LyriaProvider($settings);
        Http::fake(['*' => Http::response(['error' => ['message' => 'private provider detail']], 429)]);
        $id = (string) Str::uuid();
        $result = $provider->generateMusic(['generation_job_id' => $id]);
        $this->assertSame('error', $result['status']);
        $this->assertFalse($result['retryable']);
        $this->assertSame('provider_rate_limited', $result['error_category']);
        $this->assertSame('AI generation is temporarily unavailable. Please try again later.', $result['error']);
        $this->assertStringNotContainsString('private provider detail', json_encode($result));
        $provider->generateMusic(['generation_job_id' => $id]);
        Http::assertSentCount(1);
        $this->assertSame('chargeable', DB::table('provider_exposures')->value('state'));
    }

    public function test_guest_user_and_abuse_limits_remain_independent_of_money(): void
    {
        $limits = app(RateLimiterService::class);
        foreach ([null, (new User)->forceFill(['id' => (string) Str::uuid()])] as $user) {
            $request = Request::create('/generate');
            $request->setUserResolver(fn () => $user);
            $maximum = $user ? 20 : 3;
            for ($i = 0; $i < $maximum; $i++) {
                $this->assertFalse($limits->tooManyGenerationAttempts($request));
                $limits->hitGenerationLimit($request);
            }
            $this->assertTrue($limits->tooManyGenerationAttempts($request));
            for ($i = 0; $i < 10; $i++) {
                $this->assertFalse($limits->tooManyLikeAttempts($request));
                $limits->hitLikeLimit($request);
            }
            $this->assertTrue($limits->tooManyLikeAttempts($request));
        }
    }
}
