<?php

namespace Tests\Feature\Admin;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateSongJob;
use App\Models\User;
use App\Services\AdminAnalyticsQueries;
use App\Services\AdminAnalyticsService;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Ramsey\Uuid\Uuid;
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
        Schema::create('generation_jobs', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('clip_id')->nullable();
            $t->uuid('user_id');
            $t->text('retry_request')->nullable();
            $t->timestamp('created_at');
            $t->string('job_class');
            $t->string('status');
            $t->timestamp('completed_at');
        });
        Schema::create('payment_orders', function (Blueprint $t) {
            $t->id();
            $t->string('status');
            $t->integer('amount_cents');
            $t->string('currency');
            $t->integer('purchased_credits');
            $t->timestamp('paid_at')->nullable();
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
            'traffic' => [['audience', 'current', 20, 15, 100], ['audience', 'previous', 10, 9, 50], ['page', 'Home', 70, 0, 0], ['page', 'Studio', 30, 0, 0]],
            'breakdown' => [['language', 'ps', 5], ['language', 'fa', 3], ['platform', 'web', 20]],
            'funnel' => [['account', 10], ['song', 5], ['purchase', 2]],
        };
    }

    private function fake(?callable $alter = null): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function ($request) use ($alter) {
            $section = explode(' ', $request['name'])[2];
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

    public static function periods(): array
    {
        return [[7], [30]];
    }

    #[DataProvider('periods')]
    public function test_cached_period_metrics_render_without_network(int $days): void
    {
        self::assertSame([7 => true, 30 => true], app(AdminAnalyticsService::class)->refresh());
        Http::assertSentCount(8);
        Http::assertSent(fn ($q) => $q->hasHeader('Authorization', 'Bearer SYNTHETIC_PRIVATE_KEY')
            && $q['refresh'] === 'blocking' && str_starts_with($q['name'], 'Shrang Admin '));
        // Any network call during rendering would fail the test, even with a stale snapshot.
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $this->travel(2)->days();
        $response = $this->actingAs($this->user())->get('/admin/analytics?days='.$days)->assertOk();
        foreach (['Last '.$days.' days', 'Visitors (estimate)', '0.00 USD', 'Pashto: 5', 'web: 20', 'android: 0', 'ios: 0', 'Account created: 10', 'First successful Song after signup: 5', 'Credit purchase after that Song: 2', 'Pageviews: 100', 'Visitors: 15', 'Home: 70', 'Last updated: 2026-09-15 12:00:00 UTC'] as $text) {
            $response->assertSee($text);
        }
        $response->assertDontSee('SYNTHETIC_PRIVATE_KEY')->assertDontSee('Live refresh is temporarily delayed.');
        Http::assertNothingSent();
    }

    public function test_empty_cache_page_never_queries_posthog(): void
    {
        $this->actingAs($this->user())->get('/admin/analytics')->assertOk()->assertSee('Visitor estimates and detailed reports are temporarily unavailable.');
        Http::assertNothingSent();
    }

    #[DataProvider('periods')]
    public function test_database_cards_use_period_boundaries_and_count_each_failed_song_once(int $days): void
    {
        $admin = $this->user();
        $newUser = $this->user('user');
        $start = now()->subDays($days);
        DB::table('users')->where('id', $newUser->id)->update(['created_at' => $start]);

        foreach ([
            ['failed-song', 'failed', $start, GenerateSongJob::class],
            ['failed-song', 'failed', now()->subHour(), GenerateSongJob::class],
            ['recovered-song', 'failed', $start, GenerateSongJob::class],
            ['recovered-song', 'done', now()->subHour(), GenerateSongJob::class],
            ['previous-song', 'done', $start->copy()->subSecond(), GenerateSongJob::class],
            ['future-song', 'failed', now(), GenerateSongJob::class],
            ['bed', 'done', $start, GenerateBedMusicJob::class],
        ] as $index => [$clip, $status, $completed, $class]) {
            DB::table('generation_jobs')->insert([
                'id' => 'job-'.$index, 'clip_id' => $clip, 'job_class' => $class,
                'status' => $status, 'completed_at' => $completed,
                'user_id' => $newUser->id, 'created_at' => $completed,
            ]);
        }

        $input = ['language' => 'en', 'lyrics' => 'Synthetic retry'];
        foreach (['job-0' => 'failed', 'job-2' => 'done'] as $parent => $status) {
            $token = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, 'shrang:progress-retry:'.$parent);
            $id = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, json_encode([
                $newUser->id, 'create/song', $token, $input,
            ], JSON_THROW_ON_ERROR));
            $retry = new \App\Models\GenerationJob(['retry_request' => ['route' => 'create.song', 'input' => $input]]);
            DB::table('generation_jobs')->insert([
                'id' => $id, 'clip_id' => 'retry-'.$parent, 'job_class' => GenerateSongJob::class,
                'user_id' => $newUser->id, 'created_at' => now()->subMinutes(30),
                'status' => $status, 'completed_at' => now()->subMinutes(20),
                'retry_request' => $retry->getAttributes()['retry_request'],
            ]);
        }

        DB::table('payment_orders')->insert([
            ['status' => 'refunded', 'paid_at' => $start, 'currency' => 'usd', 'amount_cents' => 499, 'purchased_credits' => 50],
            ['status' => 'paid', 'paid_at' => $start, 'currency' => 'EUR', 'amount_cents' => 799, 'purchased_credits' => 80],
            ['status' => 'paid', 'paid_at' => $start->copy()->subSecond(), 'currency' => 'USD', 'amount_cents' => 299, 'purchased_credits' => 25],
            ['status' => 'pending', 'paid_at' => null, 'currency' => 'USD', 'amount_cents' => 999, 'purchased_credits' => 100],
        ]);

        $response = $this->actingAs($admin)->get('/admin/analytics?days='.$days)->assertOk()
            ->assertSee('Visitors (estimate)')->assertSee('4.99 USD')->assertSee('66.7%');
        $totals = $response->viewData('totals');
        self::assertSame([
            'accounts' => 1, 'successful_songs' => 1, 'failed_songs' => 1, 'success_rate' => '66.7%',
            'purchases' => 2, 'amount' => '4.99 USD', 'credits' => 130,
        ], $totals['current']);
        self::assertSame([
            'accounts' => 0, 'successful_songs' => 1, 'failed_songs' => 0, 'success_rate' => '100.0%',
            'purchases' => 1, 'amount' => '2.99 USD', 'credits' => 25,
        ], $totals['previous']);
        Http::assertNothingSent();
    }

    #[DataProvider('periods')]
    public function test_successful_refresh_atomically_replaces_snapshot(int $days): void
    {
        $service = app(AdminAnalyticsService::class);
        $service->refresh();
        $old = $service->dashboard($days);
        $this->travel(5)->minutes();
        $this->fake(fn ($section, $rows) => $section === 'traffic' ? [['audience', 'current', 30, 25, 150]] : $rows);
        self::assertSame([7 => true, 30 => true], $service->refresh());
        $new = $service->dashboard($days);
        self::assertSame([30, 25, 150], $new['audience']['current']);
        self::assertNotSame($old['refreshed_at'], $new['refreshed_at']);
        self::assertSame($old['events'], $new['events']);
        self::assertSame($old['rate'], $new['rate']);
        self::assertSame($old['money'], $new['money']);
    }

    public static function failures(): array
    {
        return [['timeout'], ['401'], ['403'], ['429'], ['500'], ['malformed'], ['incomplete'], ['null_metric'], ['partial_funnel'], ['private_page']];
    }

    private function fakeFailure(string $failure): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function ($request) use ($failure) {
            if ($failure === 'timeout') {
                throw new ConnectionException('SYNTHETIC_PRIVATE_KEY RAW_PRIVATE_ERROR');
            }
            $section = explode(' ', $request['name'])[2];

            return match ($failure) {
                'malformed' => Http::response(['results' => null]),
                'incomplete' => Http::response(['results' => $this->rows($section), 'query_status' => ['complete' => false]]),
                'null_metric' => Http::response(['results' => $section === 'metrics' ? [['current', 'account_created', 1, null, 0]] : $this->rows($section)]),
                'partial_funnel' => Http::response(['results' => $section === 'funnel' ? [['account', 1]] : $this->rows($section)]),
                'private_page' => Http::response(['results' => $section === 'traffic' ? [['page', 'https://private.test/PRIVATE', 1, 0, 0]] : $this->rows($section)]),
                default => Http::response(['detail' => 'SYNTHETIC_PRIVATE_KEY RAW_PRIVATE_ERROR'], (int) $failure),
            };
        });
    }

    #[DataProvider('failures')]
    public function test_failed_refresh_preserves_both_snapshots_and_logs_only_safe_fields(string $failure): void
    {
        $service = app(AdminAnalyticsService::class);
        $service->refresh();
        $good = [7 => $service->dashboard(7), 30 => $service->dashboard(30)];
        $this->travel(2)->days();
        $this->fakeFailure($failure);
        Log::spy();
        self::assertSame([7 => false, 30 => false], $service->refresh());
        foreach ([7, 30] as $days) {
            $expected = array_merge($good[$days], ['refresh_delayed' => true]);
            self::assertSame($expected, $service->dashboard($days));
            Log::shouldHaveReceived('warning')->with('Admin analytics background refresh failed; last successful snapshot retained.', ['period_days' => $days])->once();
            $this->actingAs($this->user())->get('/admin/analytics?days='.$days)->assertOk()
                ->assertSee('Showing the latest available analytics data. Live refresh is temporarily delayed.')
                ->assertSee($good[$days]['refreshed_at'])->assertSee('0.00 USD')
                ->assertDontSee('SYNTHETIC_PRIVATE_KEY')->assertDontSee('RAW_PRIVATE_ERROR')->assertDontSee('private.test');
        }
        Log::shouldNotHaveReceived('error');
        $this->fake();
        self::assertSame([7 => true, 30 => true], $service->refresh());
        self::assertFalse($service->dashboard(7)['refresh_delayed']);
    }

    public function test_first_ever_failure_is_unavailable_and_command_reports_failure(): void
    {
        $this->fakeFailure('401');
        $this->artisan('analytics:refresh')->assertExitCode(1);
        foreach ([7, 30] as $days) {
            self::assertNull(app(AdminAnalyticsService::class)->dashboard($days));
            $this->actingAs($this->user())->get('/admin/analytics?days='.$days)->assertOk()->assertSee('Visitor estimates and detailed reports are temporarily unavailable.');
        }
    }

    #[DataProvider('periods')]
    public function test_zero_events_and_empty_groups_are_truthful(int $days): void
    {
        $this->fake(fn ($section, $rows) => $section === 'funnel' ? [['account', 0], ['song', 0], ['purchase', 0]] : []);
        self::assertSame([7 => true, 30 => true], app(AdminAnalyticsService::class)->refresh());
        $data = app(AdminAnalyticsService::class)->dashboard($days);
        self::assertSame('0.00 USD', $data['money']['current']);
        self::assertSame('—', $data['rate']['current']);
        self::assertSame([0, 0, 0], $data['audience']['current']);
        self::assertSame([], $data['pages']);
        self::assertSame([], $data['languages']);
        self::assertSame(0, $data['platforms']['android']);
        $this->actingAs($this->user())->get('/admin/analytics?days='.$days)->assertOk()->assertSee('Pageviews: 0')->assertSee('Visitors: 0')->assertSee('0.00 USD');
    }

    public function test_period_failures_are_independent(): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(fn ($q) => Http::response(['results' => str_ends_with($q['name'], '7d') ? null : $this->rows(explode(' ', $q['name'])[2])]));
        self::assertSame([7 => false, 30 => true], app(AdminAnalyticsService::class)->refresh());
        self::assertNull(app(AdminAnalyticsService::class)->dashboard(7));
        self::assertNotNull(app(AdminAnalyticsService::class)->dashboard(30));
    }

    public function test_invalid_credentials_do_not_hide_snapshot_or_send_network(): void
    {
        $service = app(AdminAnalyticsService::class);
        $service->refresh();
        foreach (['personal_api_key' => null, 'app_host' => 'https://invalid.test'] as $field => $value) {
            $old = config('analytics.'.$field);
            config(['analytics.'.$field => $value]);
            $this->fake();
            self::assertSame([7 => false, 30 => false], $service->refresh());
            self::assertSame('10.01 USD', $service->dashboard(7)['money']['current']);
            Http::assertNothingSent();
            config(['analytics.'.$field => $old]);
        }
    }

    public function test_queries_preserve_windows_funnel_and_zero_safe_sums(): void
    {
        $q = (new AdminAnalyticsQueries)->build(30, '2026-09-15T12:00:00Z');
        self::assertCount(4, $q);
        self::assertStringContainsString('2026-07-17T12:00:00Z', $q['metrics']);
        self::assertStringContainsString('2026-08-16T12:00:00Z', $q['funnel']);
        self::assertStringContainsString('e.timestamp >= a.registered', $q['funnel']);
        self::assertStringContainsString('e.timestamp >= s.succeeded', $q['funnel']);
        self::assertStringContainsString("properties.event_source = 'server'", $q['metrics']);
        self::assertStringContainsString("coalesce(sumIf(toIntOrZero(toString(properties.amount_cents)), event = 'credit_purchase_completed' AND properties.currency = 'USD'), 0)", $q['metrics']);
        self::assertStringContainsString("coalesce(sumIf(toIntOrZero(toString(properties.credits_purchased)), event = 'credit_purchase_completed'), 0)", $q['metrics']);
        self::assertStringContainsString("uniqExactIf(person_id, event = '\$pageview' AND properties.platform = 'web')", $q['traffic']);
        foreach ($q as $sql) {
            self::assertStringContainsString('LIMIT', $sql);
            self::assertStringNotContainsString('SELECT *', $sql);
            self::assertStringNotContainsString('properties.$current_url', $sql);
        }
    }

    public function test_manual_and_scheduled_refreshes_share_non_overlapping_lock(): void
    {
        $lock = Cache::lock('admin-posthog:refresh:609911', 900);
        self::assertTrue($lock->get());
        $this->artisan('analytics:refresh')->expectsOutput('Analytics refresh already running; skipped.')->assertExitCode(0);
        Http::assertNothingSent();
        $lock->release();
        $this->artisan('analytics:refresh')->assertExitCode(0);
        Http::assertSentCount(8);
        Artisan::all();
        $events = app(Schedule::class)->events();
        $events = array_values(array_filter($events, fn ($e) => str_contains($e->command ?? '', 'analytics:refresh')));
        self::assertCount(1, $events);
        self::assertSame('*/5 * * * *', $events[0]->expression);
        self::assertTrue($events[0]->withoutOverlapping);
        self::assertTrue($events[0]->runInBackground);
        self::assertSame(15, $events[0]->expiresAt);
    }

    public function test_partial_refresh_keeps_old_snapshot_visible_until_all_sections_succeed(): void
    {
        $service = app(AdminAnalyticsService::class);
        $service->refresh();
        $old = $service->dashboard(7);
        $this->travel(5)->minutes();
        $this->fake(function ($section, $rows) use ($service, $old) {
            self::assertSame($old['events'], $service->dashboard(7)['events']);
            self::assertSame($old['refreshed_at'], $service->dashboard(7)['refreshed_at']);
            self::assertSame([], $service->refresh());
            if ($section === 'funnel') {
                throw new ConnectionException('timeout');
            }

            return $rows;
        });
        $service->refresh();
        self::assertSame($old['refreshed_at'], $service->dashboard(7)['refreshed_at']);
    }

    public function test_cache_and_logging_failures_are_contained(): void
    {
        Cache::shouldReceive('get')->andThrow(new \RuntimeException('PRIVATE_CACHE_ERROR'));
        Cache::shouldReceive('lock')->andThrow(new \RuntimeException('PRIVATE_CACHE_ERROR'));
        Log::shouldReceive('warning')->andThrow(new \RuntimeException('PRIVATE_LOG_ERROR'));
        self::assertNull(app(AdminAnalyticsService::class)->dashboard(7));
        self::assertSame([7 => false, 30 => false], app(AdminAnalyticsService::class)->refresh());
        Http::assertNothingSent();
    }
}
