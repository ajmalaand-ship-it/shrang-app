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
            ->assertSee('Google Analytics: collecting data')->assertSee('4.99 USD')->assertSee('66.7%');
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
    public function test_google_cards_use_requested_dates_top_five_and_one_hour_cache(int $days): void
    {
        $this->fakeGoogle($days);
        $admin = $this->user();
        $path = '/admin/analytics?days='.$days;
        $this->actingAs($admin)->get($path)->assertOk()->assertSee('Visitors')->assertSee('Sessions')
            ->assertSee('321')->assertSee('Previous: 101')->assertSee('United States')->assertSee('google / organic')
            ->assertSee('/create')->assertDontSee('Google Analytics: collecting data');
        $this->travel(59)->minutes();
        $this->get($path)->assertOk()->assertSee('321');
        Http::assertSentCount(2);
        $this->travel(2)->minutes();
        $this->get($path)->assertOk()->assertSee('321');
        Http::assertSentCount(4);
    }

    public function test_google_missing_access_and_empty_reports_keep_database_cards_visible(): void
    {
        $admin = $this->user();
        $this->fakeGoogle(7, 403);
        $this->actingAs($admin)->get('/admin/analytics')->assertOk()->assertSee('Google Analytics: collecting data')
            ->assertSee('New accounts')->assertSee('0.00 USD');
        $this->get('/admin/analytics')->assertOk();
        Http::assertSentCount(2);

        Cache::flush();
        $this->fakeGoogle(7, 200, empty: true);
        $this->get('/admin/analytics')->assertOk()->assertSee('Google Analytics: collecting data')->assertSee('Ads results');
    }

    private function fakeGoogle(int $days, int $status = 200, bool $empty = false): void
    {
        $file = tempnam(sys_get_temp_dir(), 'ga4-test-');
        $this->beforeApplicationDestroyed(fn () => unlink($file));
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);
        file_put_contents($file, json_encode(['private_key' => $pem, 'client_email' => 'ga-fixture@example.test']));
        config(['ai.vertex.key_path' => $file, 'analytics.ga4_property_id' => '123456789']);
        $metric = fn ($n) => ['value' => (string) $n];
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'synthetic', 'expires_in' => 3600]),
            'https://analyticsdata.googleapis.com/v1beta/properties/123456789:batchRunReports' => function ($request) use ($days, $status, $empty, $metric) {
                self::assertTrue($request->hasHeader('Authorization', 'Bearer synthetic'));
                $reports = $request['requests'];
                self::assertSame(['startDate' => $days.'daysAgo', 'endDate' => 'yesterday'], $reports[0]['dateRanges'][0]);
                self::assertSame(['startDate' => (2 * $days).'daysAgo', 'endDate' => ($days + 1).'daysAgo'], $reports[1]['dateRanges'][0]);
                self::assertSame(['country', 'sessionSourceMedium', 'landingPage'], array_map(fn ($report) => $report['dimensions'][0]['name'], array_slice($reports, 2)));
                self::assertSame([5, 5, 5], array_column(array_slice($reports, 2), 'limit'));
                return Http::response(['reports' => $empty ? array_fill(0, 5, []) : [
                    ['rows' => [['metricValues' => [$metric(321), $metric(450)]]]],
                    ['rows' => [['metricValues' => [$metric(101), $metric(125)]]]],
                    ...array_map(fn ($label) => ['rows' => [['dimensionValues' => [['value' => $label]], 'metricValues' => [$metric(55)]]]], ['United States', 'google / organic', '/create']),
                ]], $status);
            },
        ]);
    }
}
