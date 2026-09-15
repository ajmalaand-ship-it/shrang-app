<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\AdminAnalyticsQueries;
use App\Services\AdminAnalyticsService;
use Carbon\Carbon;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class AdminAnalyticsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        config(['cache.default' => 'array', 'analytics.personal_api_key' => 'SYNTHETIC_PRIVATE_KEY', 'analytics.project_id' => '609911', 'analytics.app_host' => 'https://us.posthog.com', 'analytics.posthog_token' => null]);
        Cache::flush();
        Http::preventStrayRequests();
        Schema::create('users', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name');
            $t->string('email');
            $t->string('password');
            $t->string('role');
            $t->boolean('is_active');
            $t->integer('credit_balance')->default(0);
            $t->rememberToken();
            $t->timestamps();
        });
        $this->travelTo(Carbon::parse('2026-09-15T12:00:00Z'));
        $this->fake();
    }

    private function user(string $role = 'admin'): User
    {
        return User::create(['name' => 'Synthetic', 'email' => uniqid().'@example.test', 'password' => 'password', 'role' => $role, 'is_active' => true]);
    }

    private function rows(string $section): array
    {
        return match ($section) {
            'metrics' => [['current', 'account_created', 10, 0, 0], ['current', 'song_generation_started', 12, 0, 0], ['current', 'song_generation_succeeded', 6, 0, 0], ['current', 'song_generation_failed', 2, 0, 0], ['current', 'bed_generation_started', 4, 0, 0], ['current', 'bed_generation_succeeded', 2, 0, 0], ['current', 'bed_generation_failed', 0, 0, 0], ['current', 'cover_generation_succeeded', 3, 0, 0], ['current', 'cover_generation_failed', 1, 0, 0], ['current', 'reel_generation_succeeded', 1, 0, 0], ['current', 'reel_generation_failed', 1, 0, 0], ['current', 'credit_purchase_completed', 3, '1001', '90'], ['previous', 'credit_purchase_completed', 1, '299', '25'], ['current', 'clip_published_public', 7, 0, 0]],
            'audience' => [['current', 20, 15, 100], ['previous', 10, 9, 50]],
            'breakdown' => [['language', 'ps', 5], ['language', 'fa', 3], ['platform', 'web', 20]],
            'pages' => [['Home', 70], ['Studio', 30]],
            'funnel' => [['account', 10], ['song', 5], ['purchase', 2]],
        };
    }

    private function fake(?callable $alter = null): void
    {
        $queries = (new AdminAnalyticsQueries)->build(7, '2026-09-15T12:00:00Z');
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function ($request) use ($alter) {
            $sql = $request['query']['query'];
            $section = str_contains($sql, 'WITH bounded') ? 'funnel' : (str_contains($sql, 'AS cents') ? 'metrics' : (str_contains($sql, 'AS active_users') ? 'audience' : (str_contains($sql, "'language' AS kind") ? 'breakdown' : 'pages')));
            $rows = $this->rows($section);
            if ($alter) {
                $rows = $alter($section, $rows);
            }

            return Http::response(['results' => $rows]);
        });
    }

    public function test_guest_and_normal_user_are_denied_without_query(): void
    {
        $this->get('/admin/analytics')->assertRedirect('/login');
        $this->actingAs($this->user('user'))->get('/admin/analytics')->assertForbidden();
        Http::assertNothingSent();
    }

    #[DataProvider('periods')]
    public function test_admin_period_metrics_and_funnel_render(int $days): void
    {
        $response = $this->actingAs($this->user())->get('/admin/analytics?days='.$days)->assertOk();
        foreach (['Last '.$days.' days', '75.0%', '10.01 USD', '2.99 USD', 'Pashto: 5', 'web: 20', 'android: 0', 'ios: 0', 'Account created: 10', 'First successful Song after signup: 5', 'Credit purchase after that Song: 2', 'Pageviews: 100', 'Visitors: 15', 'Home: 70', 'Open PostHog'] as $text) {
            $response->assertSee($text);
        }
        $response->assertDontSee('SYNTHETIC_PRIVATE_KEY')->assertDontSee('Live refresh is temporarily delayed.');
        Http::assertSentCount(5);
        Http::assertSent(fn ($q) => $q->url() === 'https://us.posthog.com/api/projects/609911/query/' && $q->hasHeader('Authorization', 'Bearer SYNTHETIC_PRIVATE_KEY') && $q['query']['kind'] === 'HogQLQuery');
    }

    public static function periods(): array
    {
        return [[7], [30]];
    }

    public function test_exact_money_and_outcome_totals(): void
    {
        $d = app(AdminAnalyticsService::class)->dashboard(7);
        self::assertSame('10.01 USD', $d['money']['current']);
        self::assertSame(90, $d['events']['current']['credit_purchase_completed'][2]);
        self::assertSame('75.0%', $d['rate']['current']);
        self::assertSame(7, $d['events']['current']['clip_published_public'][0]);
    }

    public function test_empty_period_has_zero_counts_and_no_misleading_rate(): void
    {
        $this->fake(fn ($s, $rows) => $s === 'funnel' ? [['account', 0], ['song', 0], ['purchase', 0]] : []);
        $d = app(AdminAnalyticsService::class)->dashboard(7);
        self::assertSame('—', $d['rate']['current']);
        self::assertSame('0.00 USD', $d['money']['current']);
        self::assertSame(0, $d['platforms']['android']);
    }

    public function test_results_are_cached_for_five_minutes_and_periods_are_separate(): void
    {
        $a = app(AdminAnalyticsService::class);
        $a->dashboard(7);
        $a->dashboard(7);
        Http::assertSentCount(5);
        $a->dashboard(30);
        Http::assertSentCount(10);
        $this->travel(301)->seconds();
        $a->dashboard(7);
        Http::assertSentCount(15);
    }

    #[DataProvider('failures')]
    public function test_errors_are_safe_and_not_cached(string $failure): void
    {
        Log::spy();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake($failure === 'timeout' ? fn () => throw new ConnectionException('SYNTHETIC_PRIVATE_KEY RAW_PRIVATE_ERROR') : fn () => Http::response(['detail' => 'SYNTHETIC_PRIVATE_KEY RAW_PRIVATE_ERROR'], (int) $failure));
        $this->actingAs($this->user())->get('/admin/analytics')->assertOk()->assertSee('Analytics is temporarily unavailable.')->assertDontSee('SYNTHETIC_PRIVATE_KEY')->assertDontSee('RAW_PRIVATE_ERROR');
        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('warning');
        Log::shouldNotHaveReceived('notice');
        $this->fake();
        self::assertNotNull(app(AdminAnalyticsService::class)->dashboard(7));
    }

    public static function failures(): array
    {
        return [['timeout'], ['401'], ['403'], ['429'], ['500']];
    }

    public function test_missing_key_requires_no_network(): void
    {
        config(['analytics.personal_api_key' => null]);
        self::assertNull(app(AdminAnalyticsService::class)->dashboard(7));
        Http::assertNothingSent();
    }

    public function test_untrusted_host_cannot_receive_key(): void
    {
        config(['analytics.app_host' => 'https://evil.test']);
        self::assertNull(app(AdminAnalyticsService::class)->dashboard(7));
        Http::assertNothingSent();
    }

    public function test_raw_rows_and_private_strings_are_rejected(): void
    {
        $this->fake(fn ($s, $rows) => $s === 'pages' ? [['https://private.test/token/PRIVATE', 3]] : $rows);
        $this->actingAs($this->user())->get('/admin/analytics')->assertSee('Analytics is temporarily unavailable.')->assertDontSee('private.test');
    }

    public function test_malformed_or_incomplete_response_fails_safely(): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(fn () => Http::response(['results' => null]));
        self::assertNull(app(AdminAnalyticsService::class)->dashboard(7));
    }

    public function test_invalid_period_is_bounded_and_queries_only_aggregate(): void
    {
        $this->actingAs($this->user())->get('/admin/analytics?days=999')->assertOk()->assertSee('Last 7 days');
        foreach (Http::recorded() as [$q]) {
            self::assertStringContainsString('LIMIT', $q['query']['query']);
            self::assertStringNotContainsString('999', $q['query']['query']);
            self::assertStringNotContainsString('SELECT *', $q['query']['query']);
        }
        $q = (new AdminAnalyticsQueries)->build(30, '2026-09-15T12:00:00Z');
        self::assertStringContainsString('2026-07-17T12:00:00Z', $q['metrics']);
        self::assertStringContainsString('2026-08-16T12:00:00Z', $q['funnel']);
        self::assertStringContainsString('e.timestamp >= a.registered', $q['funnel']);
        self::assertStringContainsString('e.timestamp >= s.succeeded', $q['funnel']);
        self::assertStringContainsString("properties.event_source = 'server'", $q['metrics']);
        self::assertStringNotContainsString('properties.$current_url', $q['pages']);
    }

    public function test_mobile_platform_counts_and_cache_contain_only_safe_aggregates(): void
    {
        $this->fake(fn ($section, $rows) => $section === 'breakdown' ? [['language', 'en', 2], ['language', 'ps', 8], ['platform', 'web', 12], ['platform', 'android', 4], ['platform', 'ios', 3]] : $rows);
        $data = app(AdminAnalyticsService::class)->dashboard(7);
        self::assertSame(['ps', 'en'], array_keys($data['languages']));
        self::assertSame(4, $data['platforms']['android']);
        self::assertSame(3, $data['platforms']['ios']);
        $cached = json_encode(Cache::get('admin-posthog:v1:609911:7'));
        foreach (['SYNTHETIC_PRIVATE_KEY', 'distinct_id', 'person_id', 'Authorization', 'email', 'lyrics'] as $private) {
            self::assertStringNotContainsString($private, $cached);
        }
    }

    public function test_partial_funnel_is_unavailable_instead_of_false_zero(): void
    {
        $this->fake(fn ($section, $rows) => $section === 'funnel' ? [['account', 10]] : $rows);
        self::assertNull(app(AdminAnalyticsService::class)->dashboard(7));
        self::assertNull(Cache::get('admin-posthog:v1:609911:7'));
    }

    #[DataProvider('periods')]
    public function test_timeout_preserves_metrics_and_shows_dated_notice(int $days): void
    {
        $service = app(AdminAnalyticsService::class);
        $good = $service->dashboard($days);
        $this->travel(301)->seconds();
        Http::swap(new Factory);
        Http::fake(fn () => throw new ConnectionException('SYNTHETIC_PRIVATE_KEY RAW_PRIVATE_ERROR'));
        Log::spy();
        $stale = $service->dashboard($days);
        self::assertTrue($stale['refresh_delayed']);
        unset($stale['refresh_delayed']);
        self::assertSame($good, $stale);
        $this->actingAs($this->user())->get('/admin/analytics?days='.$days)->assertOk()
            ->assertSee('Showing the latest available analytics data. Live refresh is temporarily delayed.')
            ->assertSee($good['refreshed_at'])->assertSee('75.0%')->assertSee('10.01 USD')
            ->assertDontSee('SYNTHETIC_PRIVATE_KEY')->assertDontSee('RAW_PRIVATE_ERROR');
        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('warning');
        Log::shouldNotHaveReceived('notice');
        self::assertNull(Cache::get('admin-posthog:v1:609911:'.$days));
        self::assertSame($good, Cache::get('admin-posthog:v1:609911:'.$days.':last-success'));
        self::assertNull($service->dashboard($days === 7 ? 30 : 7));
        $this->fake();
        self::assertArrayNotHasKey('refresh_delayed', $service->dashboard($days));
    }

    public function test_failed_queries_use_last_success_and_invalid_configuration_is_refused(): void
    {
        $service = app(AdminAnalyticsService::class);
        $service->dashboard(7);
        $this->travel(301)->seconds();
        foreach ([408, 429, 500, 502, 503, 504, 400, 401, 403, 404] as $status) {
            Http::swap(new Factory);
            Http::fake(fn () => Http::response(['detail' => 'SYNTHETIC_PRIVATE_KEY'], $status));
            $data = $service->dashboard(7);
            self::assertTrue($data['refresh_delayed']);
            self::assertSame('10.01 USD', $data['money']['current']);
        }
        foreach (['personal_api_key' => null, 'app_host' => 'https://invalid.test', 'project_id' => 'invalid'] as $name => $value) {
            $old = config('analytics.'.$name);
            config(['analytics.'.$name => $value]);
            self::assertNull($service->dashboard(7));
            config(['analytics.'.$name => $old]);
        }
    }

    public function test_last_success_survives_prolonged_outage_without_being_overwritten(): void
    {
        $service = app(AdminAnalyticsService::class);
        $service->dashboard(7);
        $this->travel(301)->seconds();
        Http::swap(new Factory);
        Http::fake(fn () => throw new ConnectionException('timeout'));
        self::assertTrue($service->dashboard(7)['refresh_delayed']);
        $this->travel(86400)->seconds();
        $last = Cache::get('admin-posthog:v1:609911:7:last-success');
        self::assertTrue($service->dashboard(7)['refresh_delayed']);
        self::assertSame($last, Cache::get('admin-posthog:v1:609911:7:last-success'));
        $this->fake(fn ($section, $rows) => $section === 'funnel' ? [] : $rows);
        self::assertTrue($service->dashboard(7)['refresh_delayed']);
        self::assertSame($last, Cache::get('admin-posthog:v1:609911:7:last-success'));
    }

    public function test_partial_refresh_does_not_replace_last_success(): void
    {
        $service = app(AdminAnalyticsService::class);
        $good = $service->dashboard(7);
        $this->travel(301)->seconds();
        $this->fake(function ($section, $rows) {
            if ($section === 'funnel') {
                throw new ConnectionException('timeout');
            }

            return $section === 'metrics' ? [] : $rows;
        });
        $fallback = $service->dashboard(7);
        self::assertSame($good['events'], $fallback['events']);
        self::assertSame($good, Cache::get('admin-posthog:v1:609911:7:last-success'));
    }

    public function test_real_transport_accepts_six_second_response_with_fifteen_second_timeout(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        self::assertNotFalse($socket);
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $router = tempnam(sys_get_temp_dir(), 'analytics-router-');
        $fixtures = [];
        foreach (['metrics', 'audience', 'breakdown', 'pages', 'funnel'] as $section) {
            $fixtures[$section] = $this->rows($section);
        }
        file_put_contents($router, '<?php $q=json_decode(file_get_contents("php://input"),true)["query"]["query"];'
            .'$s=str_contains($q,"WITH bounded")?"funnel":(str_contains($q,"AS cents")?"metrics":(str_contains($q,"AS active_users")?"audience":(str_contains($q,"AS kind")?"breakdown":"pages")));'
            .'if($s==="metrics")usleep(6000000);header("Content-Type: application/json");'
            .'$rows='.var_export($fixtures, true).';echo json_encode(["results"=>$rows[$s]]);');
        $process = proc_open([PHP_BINARY, '-S', $address, $router], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        try {
            for ($i = 0; $i < 100; $i++) {
                $ready = @stream_socket_client('tcp://'.$address, $errno, $error, 0.05);
                if ($ready) {
                    fclose($ready);
                    break;
                }
                usleep(10000);
            }
            self::assertIsResource($process);
            Http::swap(new Factory);
            Http::globalMiddleware(function ($handler) use ($address) {
                return function ($request, $options) use ($handler, $address) {
                    self::assertSame(15, $options['timeout']);
                    self::assertSame(2, $options['connect_timeout']);
                    self::assertFalse($options['allow_redirects']);
                    self::assertSame('us.posthog.com', $request->getUri()->getHost());

                    return $handler($request->withUri(new Uri('http://'.$address)), $options);
                };
            });
            $started = microtime(true);
            $data = app(AdminAnalyticsService::class)->dashboard(7);
            $elapsed = microtime(true) - $started;
            self::assertGreaterThan(5, $elapsed);
            self::assertLessThan(15, $elapsed);
            self::assertNotNull($data);
            self::assertSame('75.0%', $data['rate']['current']);
            self::assertArrayNotHasKey('refresh_delayed', $data);
        } finally {
            if (is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }
            unlink($router);
        }
    }

    public function test_cache_outage_is_contained(): void
    {
        Cache::shouldReceive('remember')->andThrow(new \RuntimeException('PRIVATE_CACHE_ERROR'));
        self::assertNull(app(AdminAnalyticsService::class)->dashboard(7));
        Http::assertNothingSent();
    }
}
