<?php

namespace Tests\Feature\Admin;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateSongJob;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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
        config(['cache.default' => 'array', 'ai.vertex.key_path' => '']);
        Cache::flush();
        Http::preventStrayRequests();
        Schema::create('users', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('name');
            $t->string('email');
            $t->string('password');
            $t->string('role');
            $t->json('first_campaign')->nullable();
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
            $t->uuid('user_id')->nullable();
            $t->string('status');
            $t->integer('amount_cents');
            $t->string('currency');
            $t->integer('purchased_credits');
            $t->timestamp('paid_at')->nullable();
        });
        $this->travelTo(Carbon::parse('2026-09-15T12:00:00Z'));
    }

    private function user(string $role = 'admin'): User
    {
        return User::create(['name' => 'Synthetic', 'email' => uniqid().'@example.test', 'password' => 'password', 'role' => $role, 'is_active' => true]);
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
    public function test_database_cards_use_period_boundaries_and_count_each_failed_song_once(int $days): void
    {
        $admin = $this->user();
        $newUser = $this->user('user');
        $start = now()->subDays($days);
        DB::table('users')->where('id', $newUser->id)->update(['created_at' => $start, 'first_campaign' => json_encode(['utm_campaign' => 'launch'])]);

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
            ['user_id' => $newUser->id, 'status' => 'refunded', 'paid_at' => $start, 'currency' => 'usd', 'amount_cents' => 499, 'purchased_credits' => 50],
            ['user_id' => $newUser->id, 'status' => 'paid', 'paid_at' => $start, 'currency' => 'EUR', 'amount_cents' => 799, 'purchased_credits' => 80],
            ['user_id' => $newUser->id, 'status' => 'paid', 'paid_at' => $start->copy()->subSecond(), 'currency' => 'USD', 'amount_cents' => 299, 'purchased_credits' => 25],
            ['user_id' => $newUser->id, 'status' => 'pending', 'paid_at' => null, 'currency' => 'USD', 'amount_cents' => 999, 'purchased_credits' => 100],
        ]);

        $response = $this->actingAs($admin)->get('/admin/analytics?days='.$days)->assertOk()
            ->assertSee('Collecting data')->assertSee('4.99 USD')->assertSee('66.7%');
        $response->assertViewHas('campaigns', [['campaign' => 'launch', 'signups' => 1, 'purchases' => 2, 'cents' => 499]]);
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
    public function test_google_cards_use_the_selected_period_and_both_cache_lifetimes(int $days): void
    {
        $this->fakeGoogle($days);
        $path = '/admin/analytics?days='.$days;
        $response = $this->actingAs($this->user())->get($path)->assertOk();
        $response->assertSeeInOrder(['New accounts', 'Visitors (Google Analytics)', 'Visitors right now', 'Journey funnel', 'Ads results'])
            ->assertSee('Previous: 101')->assertSee('1:00')->assertSee('United States')->assertSee('Arabic')
            ->assertSee('75.0%')->assertSee('google / organic')->assertSee('Launch')->assertSee('12.50 USD')
            ->assertSee('3.25 USD')->assertSee('/create')->assertSee('40.0% of the previous step')
            ->assertDontSee('Collecting data');
        self::assertCount($days, $response->viewData('analytics')['daily']);
        self::assertSame(['visitors' => 11, 'countries' => [['United States', 7]]], $response->viewData('analytics')['realtime']);
        self::assertSame(3, $response->viewData('analytics')['campaigns'][0]['sign_up']);
        self::assertSame(1, $response->viewData('analytics')['campaigns'][0]['purchase']);
        Http::assertSentCount(8);

        $this->travel(59)->seconds();
        $this->get($path)->assertOk();
        Http::assertSentCount(8);
        $this->travel(2)->seconds();
        $this->get($path)->assertOk();
        self::assertCount(4, Http::recorded(fn ($request) => str_ends_with($request->url(), ':runRealtimeReport')));
        self::assertCount(2, Http::recorded(fn ($request) => str_ends_with($request->url(), ':batchRunReports')));
        $this->travel(60)->minutes();
        $this->get($path)->assertOk();
        self::assertCount(4, Http::recorded(fn ($request) => str_ends_with($request->url(), ':batchRunReports')));
    }

    public function test_google_errors_and_empty_reports_have_nine_independent_fallbacks(): void
    {
        $admin = $this->user();
        foreach ([403, 200] as $status) {
            Cache::flush();
            $this->fakeGoogle(7, $status, empty: true);
            $response = $this->actingAs($admin)->get('/admin/analytics')->assertOk()
                ->assertSee('New accounts')->assertSee('0.00 USD')->assertSee('Ads results')
                ->assertSee('Link Google Ads to see cost');
            self::assertSame(9, substr_count($response->getContent(), 'Collecting data'));
        }
    }

    public function test_realtime_stays_visible_when_historical_reports_fail(): void
    {
        $this->fakeGoogle(7, historicalStatus: 403);
        $response = $this->actingAs($this->user())->get('/admin/analytics')->assertOk()->assertSee('United States');
        self::assertSame(8, substr_count($response->getContent(), 'Collecting data'));
        self::assertSame(11, $response->viewData('analytics')['realtime']['visitors']);
    }

    private function fakeGoogle(int $days, int $status = 200, bool $empty = false, int $historicalStatus = 200): void
    {
        $file = tempnam(sys_get_temp_dir(), 'ga4-test-');
        $this->beforeApplicationDestroyed(fn () => unlink($file));
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        file_put_contents($file, json_encode(['private_key' => $pem, 'client_email' => 'ga-fixture@example.test']));
        config(['ai.vertex.key_path' => $file, 'analytics.ga4_property_id' => '123456789']);
        $row = fn (array $labels, array $numbers) => [
            'dimensionValues' => array_map(fn ($label) => ['value' => $label], $labels),
            'metricValues' => array_map(fn ($n) => ['value' => (string) $n], $numbers),
        ];
        $report = fn (...$rows) => ['rows' => $rows];
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'synthetic', 'expires_in' => 3600]),
            'https://analyticsdata.googleapis.com/*/properties/123456789:*' => function ($request) use ($days, $status, $empty, $historicalStatus, $row, $report) {
                self::assertTrue($request->hasHeader('Authorization', 'Bearer synthetic'));
                $method = str($request->url())->afterLast(':')->toString();
                if ($status !== 200 || ($method !== 'runRealtimeReport' && $historicalStatus !== 200)) {
                    return Http::response([], $status !== 200 ? $status : $historicalStatus);
                }
                if ($method === 'runRealtimeReport') {
                    return Http::response($empty ? [] : (isset($request['dimensions']) ? $report($row(['United States'], [7])) : $report($row([], [11]))));
                }
                if ($method === 'batchRunReports') {
                    $requests = $request['requests'];
                    self::assertCount(5, $requests);
                    self::assertSame(['startDate' => $days.'daysAgo', 'endDate' => 'yesterday'], $requests[0]['dateRanges'][0]);
                    if (! isset($requests[0]['dimensions'])) {
                        self::assertSame(['startDate' => 2 * $days.'daysAgo', 'endDate' => ($days + 1).'daysAgo'], $requests[1]['dateRanges'][0]);
                        $reports = [
                            $report($row([], [321, 180, 450, 6000, 100])),
                            $report($row([], [101, 42, 125, 1200, 40])),
                            $report($row(['20260914'], [321])),
                            $report($row(['United States'], [301])),
                            $report($row(['google / organic'], [100])),
                        ];
                    } else {
                        $reports = [
                            $report($row(['/ar/create'], [31]), $row(['/ar'], [4]), $row(['/create'], [10])),
                            $report($row(['mobile'], [75]), $row(['desktop'], [20]), $row(['tablet'], [5])),
                            $report($row(['/create'], [11])),
                            $report($row(['/'], [44])),
                            $report($row(['Launch'], [101, 12.5])),
                        ];
                    }
                    return Http::response(['reports' => $empty ? array_fill(0, 5, []) : $reports]);
                }
                if ($method === 'runFunnelReport') {
                    $steps = $request['funnel']['steps'];
                    self::assertSame('session_start', $steps[0]['filterExpression']['funnelEventFilter']['eventName']);
                    self::assertSame('page_location', $steps[1]['filterExpression']['funnelEventFilter']['funnelParameterFilterExpression']['funnelParameterFilter']['eventParameterName']);
                    return Http::response($empty ? [] : ['funnelTable' => $report(
                        $row(['1. visitors'], [100]), $row(['2. create'], [40]),
                        $row(['3. sign_up'], [4]), $row(['4. purchase'], [1]),
                    )]);
                }

                return Http::response(isset($request['dimensions'][1])
                    ? $report($row(['Launch', 'sign_up'], [3]), $row(['Launch', 'purchase'], [1]))
                    : $report($row(['Launch'], [3.25])));
            },
        ]);
    }
}
