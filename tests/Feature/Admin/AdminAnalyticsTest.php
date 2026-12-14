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
            $t->boolean('is_test')->default(false);
            $t->string('preferred_language')->default('en');
            $t->string('interface_language')->nullable();
            $t->string('signup_interface_language')->nullable();
            $t->json('first_campaign')->nullable();
            $t->boolean('is_active');
            $t->integer('credit_balance')->default(0);
            $t->rememberToken();
            $t->timestamps();
        });
        (require database_path('migrations/2026_12_14_010000_create_music_lab_songs_table.php'))->up();
        Schema::create('clips', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('language');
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
        return [[7], [30], [90]];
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

        Schema::create('credit_gifts', function (Blueprint $t) {
            $t->uuid('buyer_id');
            $t->timestamp('confirmed_at');
        });
        DB::table('credit_gifts')->insert(['buyer_id' => $newUser->id, 'confirmed_at' => now()->subHour()]);
        DB::table('users')->where('id', $newUser->id)->update(['interface_language' => 'ar']);
        DB::table('clips')->insert(['id' => 'recovered-song', 'language' => 'ps']);
        $response = $this->actingAs($admin)->get('/admin/analytics?section=overview&load=1&days='.$days)->assertOk()
            ->assertSee('Collecting data')->assertSee('4.99 USD')->assertSee('66.7%');
        $this->get('/admin/analytics?section=traffic&load=1&days='.$days)->assertViewHas('campaigns', [['campaign' => 'launch', 'signups' => 1, 'purchases' => 2, 'cents' => 499]]);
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

        Cache::flush();
        $this->fakeGoogle($days);
        $pages = [];
        foreach (self::SECTIONS as $section) {
            $pages[] = $this->get("/admin/analytics?days=$days&section=$section&load=1&exclude=0")->assertOk()->getContent();
        }
        $baseline = json_decode(file_get_contents(base_path('tests/Support/admin-reports.json')), true);
        self::assertSame($baseline[$days], \Tests\Support\ReportInventory::snapshot($pages));
    }

    private const SECTIONS = ['now', 'overview', 'countries', 'languages', 'traffic', 'pages', 'journey', 'by-language'];

    #[DataProvider('periods')]
    public function test_google_cards_use_the_selected_period_and_both_cache_lifetimes(int $days): void
    {
        $this->fakeGoogle($days);
        $path = '/admin/analytics?days='.$days;
        $this->actingAs($this->user())->get($path)->assertOk()->assertSee('report-fallback');
        Http::assertNothingSent();
        $report = fn ($section) => $this->get("$path&load=1&section=$section")->assertOk()->assertDontSee('Collecting data');
        $now = $report('now')->assertSee('Visitors right now')->assertSee('United States')->assertDontSee('Journey funnel');
        self::assertSame(['visitors' => 11, 'countries' => [['United States', 7]]], $now->viewData('analytics')['realtime']);
        Http::assertSentCount(3);
        $this->travel(59)->seconds();
        $this->get($path)->assertOk()->assertSee('United States');
        Http::assertSentCount(3);
        $this->travel(2)->seconds();
        $report('now');
        self::assertCount(4, Http::recorded(fn ($request) => str_ends_with($request->url(), ':runRealtimeReport')));
        $response = $report('overview')->assertSeeInOrder(['New accounts', 'Visitors (Google Analytics)'])
            ->assertSee('Previous: 101')->assertSee('1:00');
        self::assertCount($days, $response->viewData('analytics')['daily']);
        $report('countries')->assertSee('United States');
        $report('languages')->assertSee('Arabic')->assertSee('75.0%');
        $traffic = $report('traffic')->assertSee('google / organic')->assertSee('Launch')->assertSee('12.50 USD')
            ->assertSee('3.25 USD')->assertSee('Ads results');
        self::assertSame(3, $traffic->viewData('analytics')['campaigns'][0]['sign_up']);
        self::assertSame(1, $traffic->viewData('analytics')['campaigns'][0]['purchase']);
        $report('pages')->assertSee('/create');
        $report('journey')->assertSee('Journey funnel')->assertSee('40.0% of the previous step');
        $batches = fn () => Http::recorded(fn ($request) => str_ends_with($request->url(), ':batchRunReports'));
        self::assertCount(5, $batches());
        $this->travel(14)->minutes();
        $report('countries');
        self::assertCount(5, $batches());
        $this->travel(1)->minute();
        $report('countries');
        self::assertCount(6, $batches());
        $this->get("$path&section=countries&refresh=1&load=1")->assertOk()->assertSee('United States');
        self::assertCount(7, $batches());
    }

    public function test_language_table_splits_persian_locales_and_refreshes_local_totals_without_google(): void
    {
        $this->fakeGoogle(90);
        $admin = $this->user();
        $buyer = $this->user('user');
        $test = $this->user('user');
        DB::table('users')->where('id', $test->id)->update(['is_test' => true]);
        DB::table('users')->where('id', $buyer->id)->update(['signup_interface_language' => 'ps', 'interface_language' => 'ar']);
        DB::table('users')->update(['created_at' => now()->subDays(50)]);
        foreach ([$admin, $test, $buyer] as $user) {
            DB::table('payment_orders')->insert(['user_id' => $user->id, 'status' => 'paid', 'paid_at' => now()->subDay(), 'currency' => 'USD', 'amount_cents' => 799, 'purchased_credits' => 150]);
            DB::table('clips')->insert(['id' => $user->id, 'language' => 'fa_ir']);
            foreach ([1, 2] as $i) {
                DB::table('generation_jobs')->insert(['id' => Uuid::uuid7()->toString(), 'user_id' => $user->id, 'clip_id' => $user->id, 'job_class' => GenerateSongJob::class, 'status' => 'done', 'completed_at' => now()->subDay(), 'created_at' => now()->subDay()]);
            }
        }
        $path = '/admin/analytics?days=90&section=by-language&load=1';
        $response = $this->actingAs($admin)->get($path)->assertOk()->assertSee('By language')->assertSee('$7.99');
        $rows = $response->viewData('byLanguage')['rows'];
        self::assertCount(13, $rows);
        self::assertSame('ps', array_key_first($rows));
        self::assertSame(1, $rows['ps']['signups']);
        self::assertSame(799, $rows['ar']['cents']);
        self::assertSame(1, $rows['fa-ir']['songs']);
        foreach (['payments', 'songs', 'signups'] as $column) {
            self::assertSame(1, array_sum(array_column($rows, $column)));
        }
        self::assertSame(21, $rows['ps']['visitors']);
        self::assertSame(42, $rows['ps']['views']);
        self::assertSame(6, $rows['en']['clicks']);
        self::assertSame(2, $rows['fa']['impressions']);
        self::assertSame(9, $rows['fa-ir']['impressions']);
        self::assertSame(2, substr_count($response->getContent(), 'class="language-best"'));
        DB::table('users')->where('id', $buyer->id)->update(['interface_language' => 'ja']);
        self::assertSame(799, $this->get($path)->viewData('byLanguage')['rows']['ja']['cents']);
        Http::assertSentCount(7);
        $this->travel(14)->minutes();
        $this->get($path)->assertOk();
        self::assertCount(1, Http::recorded(fn ($request) => str_ends_with($request->url(), '/searchAnalytics/query')));
        $this->travel(2)->minutes();
        $this->get($path)->assertOk();
        self::assertCount(2, Http::recorded(fn ($request) => str_ends_with($request->url(), '/searchAnalytics/query')));
    }

    public function test_google_errors_and_empty_reports_have_nine_independent_fallbacks(): void
    {
        $admin = $this->user();
        foreach ([403, 200] as $status) {
            Cache::flush();
            $this->fakeGoogle(7, $status, empty: true);
            $this->actingAs($admin);
            $responses = $this->reports();
            $responses['overview']->assertSee('New accounts')->assertSee('0.00 USD');
            $responses['traffic']->assertSee('Ads results')->assertSee('Link Google Ads to see cost');
            if ($status === 403) {
                $responses['by-language']->assertSee('Not connected')->assertSee('ga-fixture@example.test');
                self::assertNull($responses['by-language']->viewData('byLanguage')['rows']['en']['clicks']);
            }
            self::assertSame(9, $responses->sum(fn ($r) => substr_count($r->getContent(), 'Collecting data')));
        }
    }

    private function reports()
    {
        return collect(self::SECTIONS)->mapWithKeys(fn ($section) => [
            $section => $this->get("/admin/analytics?section=$section&load=1")->assertOk(),
        ]);
    }

    public function test_realtime_stays_visible_when_historical_reports_fail(): void
    {
        $this->fakeGoogle(7, historicalStatus: 403);
        $this->actingAs($this->user());
        $responses = $this->reports();
        $responses['now']->assertSee('United States');
        self::assertSame(8, $responses->sum(fn ($r) => substr_count($r->getContent(), 'Collecting data')));
        self::assertSame(11, $responses['now']->viewData('analytics')['realtime']['visitors']);
    }

    public function test_exclusion_covers_admin_owner_and_tagged_accounts_and_preserves_unattributed_orders(): void
    {
        $admin = $this->user();
        $people = [$admin, $this->user('user'), $this->user('user')];
        DB::table('users')->where('id', $people[1]->id)->update(['is_test' => true]);
        foreach (['editor@hindara.com', 'AJMALAAND@gmail.com', 'aandwawrina@gmail.com'] as $email) {
            $owner = $this->user('user');
            DB::table('users')->where('id', $owner->id)->update(['email' => $email]);
            $people[] = $owner;
        }
        Schema::create('credit_gifts', function (Blueprint $t) {
            $t->uuid('buyer_id');
            $t->timestamp('confirmed_at');
        });
        DB::table('users')->update(['first_campaign' => json_encode(['utm_campaign' => 'launch']), 'created_at' => now()->subHour()]);
        foreach ($people as $i => $user) {
            DB::table('credit_gifts')->insert(['buyer_id' => $user->id, 'confirmed_at' => now()->subHour()]);
            DB::table('clips')->insert(['id' => $user->id, 'language' => 'ps']);
            DB::table('generation_jobs')->insert(['id' => "job-$i", 'clip_id' => $user->id, 'user_id' => $user->id,
                'job_class' => GenerateSongJob::class, 'status' => 'done', 'created_at' => now()->subHour(), 'completed_at' => now()->subHour()]);
            DB::table('payment_orders')->insert(['user_id' => $user->id, 'paid_at' => now()->subHour(), 'status' => 'paid',
                'amount_cents' => 500, 'currency' => 'USD', 'purchased_credits' => 50]);
        }
        DB::table('payment_orders')->insert(['user_id' => null, 'paid_at' => now()->subHour(), 'status' => 'paid',
            'amount_cents' => 100, 'currency' => 'USD', 'purchased_credits' => 10]);
        $this->actingAs($admin);
        foreach ([['', 1], ['&exclude=0', 6], ['&exclude=1', 1]] as [$query, $count]) {
            $overview = $this->get('/admin/analytics?section=overview&load=1'.$query)->assertOk();
            $totals = $overview->viewData('totals')['current'];
            self::assertSame($count, $totals['accounts']);
            self::assertSame($count, $totals['successful_songs']);
            self::assertSame($count + 1, $totals['purchases']);
            self::assertSame($count, $overview->viewData('giftCount'));
            $this->get('/admin/analytics?section=traffic&load=1')->assertOk()->assertViewHas('campaigns', [
                ['campaign' => 'launch', 'signups' => $count, 'purchases' => $count, 'cents' => $count * 500],
            ]);
            $rows = $this->get('/admin/analytics?section=by-language&load=1')->assertOk()->viewData('byLanguage')['rows'];
            foreach (['signups', 'payments', 'songs'] as $column) {
                self::assertSame($count === 1 ? 1 : 4, array_sum(array_column($rows, $column)));
            }
        }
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
            'https://www.googleapis.com/webmasters/v3/sites' => Http::response(['siteEntry' => [
                ['siteUrl' => 'https://shrang.com/', 'permissionLevel' => 'siteRestrictedUser'],
            ]], $status),
            'https://www.googleapis.com/webmasters/v3/sites/*' => Http::response(['rows' => [
                ['keys' => ['https://shrang.com/fa'], 'clicks' => 1, 'impressions' => 2],
                ['keys' => ['https://shrang.com/fa-ir/create'], 'clicks' => 3, 'impressions' => 9],
                ['keys' => ['https://shrang.com/pricing'], 'clicks' => 4, 'impressions' => 11],
                ['keys' => ['https://shrang.com/en'], 'clicks' => 2, 'impressions' => 12],
            ]]),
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
                    if (isset($requests[0]['dimensionFilter'])) {
                        $reports = [];
                        foreach ($requests as $query) {
                            $filter = $query['dimensionFilter']['filter']['stringFilter']['value'] ?? '';
                            $reports[] = $report($row([], [$filter === '^/ps(/|$)' ? 21 : 2, 42]));
                        }

                        return Http::response(['reports' => $reports]);
                    }
                    self::assertLessThanOrEqual(3, count($requests));
                    self::assertSame(['startDate' => $days.'daysAgo', 'endDate' => 'yesterday'], $requests[0]['dateRanges'][0]);
                    if (! isset($requests[0]['dimensions'])) {
                        self::assertSame(['startDate' => 2 * $days.'daysAgo', 'endDate' => ($days + 1).'daysAgo'], $requests[1]['dateRanges'][0]);
                    }
                    $reports = [];
                    foreach ($requests as $i => $query) {
                        $reports[] = $empty ? [] : match ($query['dimensions'][0]['name'] ?? 'summary') {
                            'summary' => $report($row([], $i ? [101, 42, 125, 1200, 40] : [321, 180, 450, 6000, 100])),
                            'date' => $report($row(['20260914'], [321])),
                            'country' => $report($row(['United States'], [301])),
                            'sessionSourceMedium' => $report($row(['google / organic'], [100])),
                            'pagePath' => $query['limit'] === '10000'
                                ? $report($row(['/ar/create'], [31]), $row(['/ar'], [4]), $row(['/create'], [10]))
                                : $report($row(['/create'], [11])),
                            'deviceCategory' => $report($row(['mobile'], [75]), $row(['desktop'], [20]), $row(['tablet'], [5])),
                            'landingPage' => $report($row(['/'], [44])),
                            'sessionCampaignName' => $report($row(['Launch'], [101, 12.5])),
                        };
                    }

                    return Http::response(['reports' => $reports]);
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
