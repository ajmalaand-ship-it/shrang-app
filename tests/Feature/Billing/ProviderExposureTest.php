<?php

namespace Tests\Feature\Billing;

use App\Services\AdminSettingsService;
use App\Services\AI\AIService;
use App\Services\AI\AIUsageTracker;
use App\Services\AI\LyriaPricing;
use App\Services\AI\LyriaProvider;
use App\Services\AI\ProviderExposure;
use Carbon\Carbon;
use Illuminate\Database\Schema\Grammars\MySqlGrammar;
use Illuminate\Database\SQLiteConnection;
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
        $this->denied(fn () => $this->invoke());
        $this->assertDatabaseCount('provider_exposures', 1);
    }

    public function test_inflight_interleaving_cannot_take_same_remaining_budget(): void
    {
        $this->cap('0.04');
        $this->invoke(null, function () {
            $this->denied(fn () => $this->invoke(null, fn () => $this->fail('second provider cannot start')));

            return fn () => true;
        });
        $this->assertDatabaseCount('provider_exposures', 1);
    }

    public function test_larger_billable_count_is_reserved_in_full(): void
    {
        $this->cap('0.08');
        $this->denied(fn () => $this->invoke(null, fn () => $this->fail('over cap'), 3));
        $this->invoke(null, null, 2);
        $this->assertSame(80000, (int) DB::table('provider_exposures')->value('authorized_micro_usd'));
    }

    public function test_pre_provider_failure_releases_but_transport_or_downstream_failure_does_not(): void
    {
        $this->cap('0.04');
        $this->denied(fn () => $this->invoke(null, fn () => throw new RuntimeException('preparation failed')));
        $this->assertSame('released', DB::table('provider_exposures')->value('state'));
        $this->denied(fn () => $this->invoke(null, fn () => fn () => throw new RuntimeException('timeout or downstream failure')));
        $this->assertSame(1, DB::table('provider_exposures')->where('state', 'chargeable')->count());
        $this->denied(fn () => $this->invoke());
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
        $this->denied(fn () => $this->invoke());
        $this->travel(2)->seconds();
        $this->invoke();
        $this->assertSame(['2026-09-10', '2026-09-11'], DB::table('provider_exposures')->orderBy('utc_day')->pluck('utc_day')->all());
    }

    public function test_reservation_crossing_midnight_rechecks_and_counts_in_new_day(): void
    {
        $this->travelTo(Carbon::parse('2026-09-10 23:59:59', 'UTC'));
        $this->cap('0.04');
        $this->invoke(null, function () {
            $this->travel(2)->seconds();
            $this->denied(fn () => $this->invoke());

            return fn () => true;
        });
        $this->assertSame('2026-09-11', DB::table('provider_exposures')->value('utc_day'));
    }

    public function test_historical_unknown_is_preserved_and_today_unknown_denies(): void
    {
        $this->travelTo(Carbon::parse('2026-09-10 12:00:00', 'UTC'));
        $row = ['id' => (string) Str::uuid(), 'provider' => 'lyria', 'capability' => 'song', 'status' => 'success', 'created_at' => '2026-09-09 12:00:00'];
        DB::table('ai_usage_logs')->insert($row);
        $this->invoke();
        $this->assertNull(DB::table('ai_usage_logs')->value('provider_cost_usd'));
        DB::table('ai_usage_logs')->insert([...$row, 'id' => (string) Str::uuid(), 'created_at' => '2026-09-10 11:00:00']);
        $this->denied(fn () => $this->invoke());
        $this->assertDatabaseCount('ai_usage_logs', 2);
    }

    public function test_settled_cost_above_authorization_is_counted_conservatively(): void
    {
        $this->cap('0.12');
        $this->invoke();
        DB::table('provider_exposures')->update(['settled_cost_usd' => '0.10']);
        $this->denied(fn () => $this->invoke());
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
        $this->denied(fn () => $this->invoke());
        $this->assertSame(2, DB::table('provider_exposures')->count());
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
        $this->assertSame('error', $provider->generateMusic(['generation_job_id' => (string) Str::uuid()])['status']);
        Http::assertSentCount(1);
    }
}
