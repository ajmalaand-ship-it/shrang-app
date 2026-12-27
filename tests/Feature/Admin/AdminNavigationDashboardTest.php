<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Admin\DashboardController;
use App\Jobs\GenerateSongJob;
use App\Models\AiUsageLog;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\AdminSettingsService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AdminNavigationDashboardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::dropAllTables();
        $this->createSchema();
        (require database_path('migrations/2026_11_30_100000_add_signup_bonus_protection.php'))->up();
        Cache::clear();
    }

    public function test_admin_navigation_groups_every_existing_destination_once_with_approved_labels(): void
    {
        $admin = $this->user('admin');

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        foreach (['Overview', 'People', 'Songs', 'Money', 'AI &amp; Languages', 'Communication', 'Settings'] as $label) {
            $response->assertSee($label, false);
        }
        $response->assertSee('Showcase');
        $response->assertSee('AI models');
        $response->assertSee('Jobs');
        $response->assertDontSee('Generation Jobs');
        $response->assertDontSee('AI Settings');
        $response->assertDontSee('Voice test');
        $response->assertDontSee('Lyric sync test');

        preg_match('/<nav class="admin-sidebar__nav">(.*?)<\/nav>/s', $response->getContent(), $match);
        self::assertNotEmpty($match[1] ?? null);
        preg_match_all('/href="([^"]+)"/', $match[1], $links);

        $expectedRoutes = [
            'admin.dashboard', 'admin.analytics.index', 'admin.notes.index', 'admin.users.index',
            'admin.user-songs.index', 'admin.discover.index', 'admin.jobs.index',
            'admin.payments.index', 'admin.packages.index', 'admin.song-controls', 'admin.ai.index', 'admin.library', 'admin.music-lab.index',
            'admin.interface-languages', 'admin.pashto-pronunciation.index', 'admin.email',
            'admin.support.messages.index', 'admin.help.articles.index', 'admin.settings.index', 'admin.audit-log.index',
        ];
        self::assertSame(array_map(fn ($name) => route($name), $expectedRoutes), $links[1]);
        self::assertCount(count($expectedRoutes), $links[1]);
        self::assertCount(count($links[1]), array_unique($links[1]));
        foreach ($expectedRoutes as $routeName) {
            self::assertTrue(Route::has($routeName));
            self::assertContains(route($routeName), $links[1]);
        }
    }

    public function test_error_messages_catalog_is_admin_only_and_lists_every_code(): void
    {
        $url = route('admin.error-messages');
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->user('user'))->get($url)->assertForbidden();
        $response = $this->actingAs($this->user('admin'))->get($url)->assertOk();

        $catalog = \App\Services\GenerationErrorCatalog::class;
        foreach ($catalog::MESSAGES as $code => [$user, $admin, $when]) {
            foreach ([$user, $admin, $when] as $message) {
                self::assertNotSame('', trim($message));
            }
            $response->assertSeeTextInOrder([$code, $when, $catalog::user($code), $admin,
                $catalog::retryable($code) || $code === 'invalid_lyrics' ? 'Yes' : 'No']);
        }

        foreach (\App\Services\GenerationFailureDiagnostics::CODES as $code) {
            self::assertNotSame('', $catalog::user($code));
            self::assertNotSame('', $catalog::admin($code));
        }
    }

    public function test_retired_admin_experiment_entry_points_return_404(): void
    {
        $this->actingAs($this->user('admin'));
        foreach ([
            '/admin/voice-test',
            '/admin/voice-test/ps-male-1/audio',
            '/admin/lyric-sync-test',
            '/admin/lyric-sync-test/song-1/audio',
            '/admin/lyric-sync-test/reel-proof/chromium',
            '/admin/lyric-sync-test/lyric-wave/song-1',
            '/admin/lyric-sync-test/templates/song-1/lyric_wave',
            '/admin/lyric-sync-test/legacy-comparison/before',
            '/admin/lyric-sync-test/design-stills/cinematic-fonts',
            '/admin/lyric-sync-test/watermark-preview/brand',
        ] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post('/admin/voice-test/ps-male-1/vote', ['rating' => 'right'])->assertNotFound();
        $this->post('/admin/lyric-sync-test/song-1/vote', ['method' => 'A'])->assertNotFound();
    }

    public function test_three_minute_language_setting_defaults_to_all_and_accepts_explicit_empty_list(): void
    {
        $settings = app(AdminSettingsService::class);
        self::assertSame(\App\Services\LanguageService::SUPPORTED, $settings->threeMinuteLanguages());
        self::assertTrue($settings->threeMinuteAllowed('ps'));
        $route = route('admin.ai.update');
        $key = AdminSettingsService::THREE_MINUTE_LANGUAGES;
        $this->actingAs($this->user('user'))->post($route, ['key' => $key, 'languages' => []])->assertForbidden();
        $this->actingAs($this->user('admin'))->post($route, ['key' => $key, 'languages' => ['ps', 'en']])
            ->assertRedirect(route('admin.ai.index'));
        self::assertTrue($settings->threeMinuteAllowed('ps'));
        self::assertFalse($settings->threeMinuteAllowed('fr'));
        $this->post($route, ['key' => $key])->assertRedirect(route('admin.ai.index'));
        self::assertSame([], $settings->threeMinuteLanguages());
    }

    public function test_non_admin_cannot_access_admin_dashboard(): void
    {
        $this->actingAs($this->user('user'))
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    public function test_dashboard_preserves_totals_and_renders_truthful_attention_from_existing_evidence(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-09-15T12:00:00Z'));
        $admin = $this->user('admin');
        $this->clip($admin, 'ready');
        $this->clip($admin, 'ready');
        $this->clip($admin, 'failed');
        $this->clip($admin, 'processing');
        $this->job($admin, 'pending');
        $this->job($admin, 'running');
        $this->job($admin, 'failed', 'private lyrics and raw provider failure');

        AiUsageLog::query()->create([
            'id' => (string) Str::uuid(),
            'provider' => 'lyria',
            'capability' => 'song',
            'status' => 'success',
            'provider_cost_usd' => 0.25,
            'created_at' => now()->subHour(),
        ]);
        AiUsageLog::query()->create([
            'id' => (string) Str::uuid(),
            'provider' => 'lyria',
            'capability' => 'song',
            'status' => 'error',
            'error_code' => 'RESOURCE_EXHAUSTED private-provider-detail',
            'provider_cost_usd' => 0,
            'created_at' => now()->subMinutes(30),
        ]);
        PaymentOrder::query()->create($this->paymentAttributes($admin, 'manual_review'));

        $this->actingAs($admin);
        $activity = $this->get('/admin?section=activity&exclude=0')->assertOk()
            ->assertSeeText('Total Users')->assertSeeText('Total Clips')
            ->assertSeeInOrder(['Ready Clips', '2', 'Failed Clips', '1', 'Processing Clips', '1']);
        $failures = $this->get('/admin?section=failures')->assertOk()
            ->assertSeeText('Pending: 1 · Running: 1')->assertSeeText('GenerateSongJob')
            ->assertSeeText('Last Lyria success')->assertSeeInOrder(['Real job errors, 7 days', '1'])
            ->assertSeeInOrder(['Flagged for review', '1'])
            ->assertDontSee('private lyrics and raw provider failure')->assertDontSee('private-provider-detail');
        $shortcuts = $this->get('/admin?section=shortcuts')->assertOk();
        $baseline = json_decode(file_get_contents(base_path('tests/Support/admin-reports.json')), true);
        self::assertSame($baseline['dashboard'], \Tests\Support\ReportInventory::snapshot([
            $activity->getContent(), $failures->getContent(), $shortcuts->getContent(),
        ], true));
    }

    public function test_failure_alert_counts_terminal_time_beyond_recent_list_and_reads_watcher_alerts(): void
    {
        $this->travelTo(today()->addHours(12));
        $admin = $this->user('admin');
        $user = $this->user('user');
        $state = new \App\Services\OwnerAlertState(storage_path('framework/testing/alerts-'.Str::uuid()));
        $this->app->instance(\App\Services\OwnerAlertState::class, $state);
        $state->write('cooldown.json', ['schedule-reminders:queue' => now()->subHour()->timestamp]);
        for ($i = 0; $i < 7; $i++) {
            $this->job($user, 'failed')->update(['completed_at' => now()->subMinutes($i)]);
        }
        $this->job($user, 'failed')->forceFill(['created_at' => now()->subDay(), 'completed_at' => today()])->save();
        $this->job($user, 'failed')->update(['completed_at' => today()->subSecond()]);
        $this->job($user, 'failed')->update(['request_metadata' => ['source' => 'admin_experiment']]);
        $this->job($admin, 'failed');
        $this->actingAs($admin)->get('/admin')->assertOk()->assertViewHas('failedToday', 8)
            ->assertSeeText('Missed run in the past 6 hours · reminders:queue');
        $this->get('/admin?exclude=0')->assertViewHas('failedToday', 9);
        $this->get('/admin?section=failures')->assertViewHas('attention', fn ($attention) => $attention['recent_failed_jobs']->count() === 5);
    }

    public function test_summary_uses_analytics_periods_and_shared_switch_without_dismissing_alerts(): void
    {
        $this->travelTo(today()->addHours(12));
        $admin = $this->user('admin');
        $person = $this->user('user');
        $other = $this->user('user');
        $test = $this->user('user');
        $owner = $this->user('user');
        DB::table('users')->where('id', $test->id)->update(['is_test' => true]);
        DB::table('users')->where('id', $owner->id)->update(['email' => 'editor@hindara.com']);
        DB::table('users')->update(['created_at' => now()->subHour()]);
        foreach ([$admin, $person, $other, $test, $owner] as $user) {
            $at = $user === $other ? now()->subDays(2) : now()->subHour();
            DB::table('users')->where('id', $user->id)->update(['created_at' => $at]);
            $this->job($user, 'done')->update(['completed_at' => $at]);
            DB::table('payment_orders')->insert($this->paymentAttributes($user, 'manual_review') + ['paid_at' => $at]);
        }
        $this->job($person, 'failed')->update(['completed_at' => now()->subMinute()]);
        Cache::put('reminder-alert:first_song', 1, 60);
        $summary = $this->actingAs($admin)->get('/admin')->assertOk()
            ->assertSeeText('Failed jobs today')->assertSeeText('Delivery alert in the past 24 hours')
            ->assertDontSeeText('Total Clips')->assertDontSeeText('GenerateSongJob');
        self::assertSame(2, $summary->viewData('attention')['payments_needing_review']);
        foreach (['today' => 1, 'week' => 2] as $period => $count) {
            $values = $summary->viewData($period);
            self::assertSame($count, $values['accounts']);
            self::assertSame($count, $values['successful_songs']);
            self::assertSame($count, $values['purchases']);
            self::assertSame($count === 1 ? '5.00 USD' : '10.00 USD', $values['amount']);
            self::assertSame($count === 1 ? '50.0%' : '66.7%', $values['success_rate']);
        }
        $this->get('/admin/analytics?exclude=0')->assertOk();
        $full = $this->get('/admin')->assertOk();
        self::assertSame(5, $full->viewData('week')['accounts']);
        self::assertSame(5, $full->viewData('attention')['payments_needing_review']);
        $this->get('/admin?exclude=1')->assertOk();
        $this->get('/admin/analytics')->assertViewHas('accounts', fn ($accounts) => $accounts->exclude);
        self::assertTrue(Cache::has('reminder-alert:first_song'));
    }

    public function test_pronunciation_alert_counts_each_affected_song_once_today(): void
    {
        $admin = $this->user('admin');
        $metadata = ['pronunciation' => ['partial' => 1, 'issues' => ['openai timeout', 'gemini missing key']]];
        $this->job($admin, 'done')->update(['request_metadata' => $metadata]);
        $this->travel(-1)->days();
        $this->job($admin, 'done')->update(['request_metadata' => $metadata]);
        $this->travelBack();
        $this->job($admin, 'done')->update(['request_metadata' => ['pronunciation' => ['partial' => 0]]]);
        $this->actingAs($admin)->get('/admin?section=activity&exclude=0')->assertOk()->assertSee('Pronunciation skipped today: 1');
        $this->get(route('admin.jobs.index'))->assertOk()->assertSee('openai timeout')->assertSee('gemini missing key');
    }

    public function test_daily_errors_count_terminal_or_low_coverage_live_jobs_once(): void
    {
        $this->travelTo(today()->addHours(12));
        foreach ([
            ['lyria', 'song', 'error', 'provider_rejected', null, now()],
            ['gemini', 'cover', 'error', 'provider_rejected', null, now()],
            ['gemini', 'lyrics', 'timeout', 'timeout', null, now()],
            ['gemini', 'lyrics', 'error', 'provider_rejected', (string) Str::uuid(), now()],
            ['gemini', 'cover', 'error', 'no_image', null, today()->subSecond()],
        ] as [$provider, $capability, $status, $code, $jobId, $createdAt]) {
            AiUsageLog::query()->create([
                'provider' => $provider, 'capability' => $capability, 'status' => $status,
                'error_code' => $code, 'generation_job_id' => $jobId, 'created_at' => $createdAt,
            ]);
        }
        $admin = $this->user('admin');
        $this->job($admin, 'failed', 'provider_rejected')->update(['completed_at' => now()]);
        $this->job($admin, 'failed', 'timeout')->update(['completed_at' => now()]);
        $this->job($admin, 'failed', 'timeout')->update(['completed_at' => now(),
            'request_metadata' => ['source' => \App\Services\GenerationOutcome::EXPERIMENT]]);
        $metadata = ['language' => 'ps', 'requested_duration' => 60,
            'music_generation_attempts' => [['requested_model_id' => 'lyria-3.5', 'reported_model_identity' => 'lyria-3.5']],
            'pashto_singing' => ['marking' => ['eligible_letters' => 10, 'vocalized_letters' => 7]]];
        $this->job($admin, 'done')->update(['completed_at' => now(), 'request_metadata' => $metadata]);
        $metadata['pashto_singing']['marking']['vocalized_letters'] = 8;
        $this->job($admin, 'done')->update(['completed_at' => now(), 'request_metadata' => $metadata]);
        $this->actingAs($admin)->get('/admin?section=activity&exclude=0')
            ->assertOk()->assertViewHas('stats', fn ($stats) => $stats['content_filter_today'] === 1
                && $stats['real_errors_today'] === 3 && $stats['experiment_jobs_today'] === 1);
    }

    public function test_retired_pronunciation_routes_and_menu_are_gone(): void
    {
        $this->actingAs($this->user('admin'))->get(route('admin.dashboard'))->assertOk()
            ->assertSee('Pronunciation')->assertSee(route('admin.pashto-pronunciation.index'))->assertDontSee('Language Hints')->assertDontSee('Harakat dictionary');
        foreach (['/admin/language-hints', '/admin/harakat-dictionary', '/admin/pashto-test'] as $path) {
            $this->get($path)->assertNotFound();
            $this->post($path, ['word' => 'شپه'])->assertNotFound();
        }
    }

    public function test_jobs_show_the_exact_recorded_lyrics_sent_to_lyria(): void
    {
        $admin = $this->user('admin');
        $urdu = "[Verse]\nدِل\u{200C}دار\n\n[Chorus]\nیاد";
        $this->job($admin, 'done')->update(['request_metadata' => ['language' => 'ur', 'lyrics_sent_to_lyria' => $urdu]]);
        $this->job($admin, 'done')->update(['request_metadata' => [
            'lyrics_sent_to_lyria' => "[Verse]\nهَر",
            'pashto_singing' => ['original' => 'هـــر', 'lyrics' => "[Verse]\nهَـــر",
                'marking' => ['completeness' => 100, 'chunks' => []]],
        ]]);

        $this->actingAs($admin)->get(route('admin.jobs.index'))->assertOk()
            ->assertSee('Lyrics sent to Lyria')->assertSee($urdu)
            ->assertSee('هـــر')->assertSee("[Verse]\nهَر")->assertDontSee("[Verse]\nهَـــر");
    }

    public function test_dashboard_truthfully_handles_missing_provider_and_payment_evidence(): void
    {
        $response = $this->actingAs($this->user('admin'))->get('/admin?section=failures');

        $response->assertOk();
        $response->assertSeeText('No success recorded');
        $response->assertSeeInOrder(['Real job errors, 7 days', '0']);
        $response->assertSeeInOrder(['Flagged for review', '0']);
    }

    public function test_dashboard_attention_has_bounded_queries_and_model_hydration(): void
    {
        $admin = $this->user('admin');
        $owner = $this->user('user');
        foreach (range(1, 200) as $index) {
            $this->clip($owner, $index % 2 === 0 ? 'ready' : 'failed');
            $this->job($owner, 'failed', 'raw failure '.$index);
        }

        Cache::clear();
        $queries = 0;
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries++;
        });
        $retrieved = ['clips' => 0, 'jobs' => 0, 'usage' => 0, 'payments' => 0, 'users' => 0];
        Event::listen('eloquent.retrieved: '.Clip::class, function () use (&$retrieved): void { $retrieved['clips']++; });
        Event::listen('eloquent.retrieved: '.GenerationJob::class, function () use (&$retrieved): void { $retrieved['jobs']++; });
        Event::listen('eloquent.retrieved: '.AiUsageLog::class, function () use (&$retrieved): void { $retrieved['usage']++; });
        Event::listen('eloquent.retrieved: '.PaymentOrder::class, function () use (&$retrieved): void { $retrieved['payments']++; });
        Event::listen('eloquent.retrieved: '.User::class, function () use (&$retrieved): void { $retrieved['users']++; });

        $this->actingAs($admin);
        request()->query->set('section', 'failures');
        app(DashboardController::class)->index()->render();

        // One indexed aggregate for the requested bonus-blocked card.
        self::assertLessThanOrEqual(11, $queries);
        self::assertSame(0, $retrieved['clips']);
        self::assertSame(5, $retrieved['jobs']);
        self::assertLessThanOrEqual(1, $retrieved['usage']);
        self::assertSame(0, $retrieved['payments']);
        self::assertSame(0, $retrieved['users']);
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role')->default('user');
            $table->boolean('is_test')->default(false);
            $table->boolean('is_active')->default(true);
            $table->integer('credit_balance')->default(0);
            $table->rememberToken();
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_14_010000_create_music_lab_songs_table.php'))->up();
        Schema::create('clips', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('title');
            $table->string('status');
            $table->timestamps();
        });
        Schema::create('generation_jobs', function (Blueprint $table): void {
            $table->uuid('parent_generation_job_id')->nullable();
            $table->timestamp('audio_saved_at')->nullable();
            $table->unsignedInteger('cover_sequence')->nullable();
            $table->string('progress_stage')->nullable();
            $table->text('retry_request')->nullable();
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('clip_id')->nullable();
            $table->string('job_class');
            $table->string('status');
            $table->text('error_message')->nullable();
            $table->json('request_metadata')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('ai_usage_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->nullable();
            $table->string('provider');
            $table->string('capability');
            $table->decimal('provider_cost_usd', 10, 6)->nullable();
            $table->string('status');
            $table->string('error_code')->nullable();
            $table->string('finish_reason')->nullable();
            $table->uuid('generation_job_id')->nullable();
            $table->integer('latency_ms')->nullable();
            $table->timestamp('created_at');
        });
        Schema::create('payment_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->timestamp('paid_at')->nullable();
            $table->integer('purchased_credits')->default(0);
            $table->integer('amount_cents');
            $table->string('currency');
            $table->string('status');
            $table->string('refund_status')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2026_05_24_133600_create_credit_reservations_table.php'))->up();
        Schema::create('admin_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('cast')->default('string');
            $table->string('group')->default('general');
            $table->string('label');
            $table->boolean('is_public')->default(false);
            $table->uuid('updated_by')->nullable();
            $table->timestamp('updated_at')->nullable();
        });
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->string('target_type')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->id();
            $table->uuid('actor_id')->nullable();
            $table->string('actor_type');
            $table->string('action');
            $table->string('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    private function user(string $role): User
    {
        return User::query()->create([
            'id' => (string) Str::uuid(),
            'name' => 'Admin Test',
            'email' => Str::uuid().'@example.test',
            'password' => 'not-used',
            'role' => $role,
            'is_active' => true,
            'credit_balance' => 0,
        ]);
    }

    private function clip(User $user, string $status): Clip
    {
        return Clip::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'title' => 'Test Clip',
            'status' => $status,
        ]);
    }

    private function job(User $user, string $status, ?string $error = null): GenerationJob
    {
        return GenerationJob::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'job_class' => GenerateSongJob::class,
            'status' => $status,
            'error_message' => $error,
        ]);
    }

    private function paymentAttributes(User $user, ?string $refundStatus): array
    {
        return [
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'amount_cents' => 500,
            'currency' => 'USD',
            'status' => 'paid',
            'refund_status' => $refundStatus,
        ];
    }
}
