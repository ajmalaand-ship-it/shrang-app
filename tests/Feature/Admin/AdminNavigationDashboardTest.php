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
        foreach (['People', 'Content', 'Generation', 'Credits &amp; Payments', 'AI &amp; Providers', 'Operations', 'Settings'] as $label) {
            $response->assertSee($label, false);
        }
        $response->assertSee('Homepage / Discover');
        $response->assertSee('AI / Models');
        $response->assertSee('Jobs');
        $response->assertDontSee('Generation Jobs');
        $response->assertDontSee('AI Settings');

        preg_match('/<nav class="admin-sidebar__nav">(.*?)<\/nav>/s', $response->getContent(), $match);
        self::assertNotEmpty($match[1] ?? null);
        preg_match_all('/href="([^"]+)"/', $match[1], $links);

        $expectedRoutes = [
            'admin.dashboard',
            'admin.users.index',
            'admin.clips.index',
            'admin.moderation.index',
            'admin.discover.index',
            'admin.jobs.index',
            'admin.error-messages',
            'admin.voice-test.index',
            'admin.lyric-sync-test.index',
            'admin.packages.index',
            'admin.payments.index',
            'admin.ai-usage.index',
            'admin.ai.index',
            'admin.notes.index',
            'admin.analytics.index',
            'admin.audit-log.index',
            'admin.settings.index',
        ];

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
            $response->assertSeeTextInOrder([$code, $when, $user, $admin,
                $catalog::retryable($code) || $code === 'invalid_lyrics' ? 'Yes' : 'No']);
        }

        foreach (\App\Services\GenerationFailureDiagnostics::CODES as $code) {
            self::assertNotSame('', $catalog::user($code));
            self::assertNotSame('', $catalog::admin($code));
        }
    }

    public function test_voice_test_keeps_audio_and_votes_private_and_persists_owner_review(): void
    {
        $owner = $this->user('admin');
        $otherAdmin = $this->user('admin');
        $guest = $this->user('user');
        $directory = storage_path('framework/testing/voice-test-'.Str::uuid());
        mkdir($directory, 0700);
        try {
            file_put_contents($directory.'/manifest.json', json_encode([
                'owner_id' => $owner->id, 'cap' => 36, 'calls' => 2, 'takes' => [
                    'ps-male-1' => ['language' => 'ps', 'voice' => 'male', 'label' => 'Current male',
                        'description' => 'Voice: male singer', 'take' => 1, 'status' => 'ready'],
                    'ps-male-2' => ['language' => 'ps', 'voice' => 'male', 'label' => 'Current male',
                        'description' => 'Voice: male singer', 'take' => 2, 'status' => 'blocked', 'reason' => 'SAFETY'],
                ],
            ], JSON_THROW_ON_ERROR));
            file_put_contents($directory.'/ps-male-1.mp3', str_repeat('x', 1024));
            $this->app->instance(\App\Services\VoiceTestExperiment::class, new \App\Services\VoiceTestExperiment(
                new \App\Services\LyricSyncExperiment($directory), $directory,
            ));
            $index = route('admin.voice-test.index');
            $audio = route('admin.voice-test.audio', 'ps-male-1');
            $vote = route('admin.voice-test.vote', 'ps-male-1');
            $this->get($index)->assertRedirect(route('login'));
            $this->actingAs($guest)->get($audio)->assertForbidden();
            $this->actingAs($otherAdmin)->post($vote, ['rating' => 'right'])->assertForbidden();
            $this->actingAs($owner)->get($index)->assertOk()->assertSeeText('Voice: male singer')->assertSeeText('SAFETY');
            $this->get($audio, ['Range' => 'bytes=0-31'])->assertStatus(206)->assertHeader('Content-Type', 'audio/mpeg');
            $this->get(route('admin.voice-test.audio', 'ps-male-2'))->assertNotFound();
            $this->post($vote, ['rating' => 'invalid'])->assertSessionHasErrors('rating');
            $this->post($vote, ['rating' => 'wrong', 'note' => 'Synthetic listening note'])
                ->assertStatus(303)->assertRedirect($index.'#ps-male-1');
            $this->get($index)->assertOk()->assertSeeText('Synthetic listening note')
                ->assertSee('value="wrong" required checked', false);
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($directory);
        }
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

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSeeText('Total Users');
        $response->assertSeeText('Total Clips');
        $response->assertSeeInOrder(['Ready Clips', '2', 'Failed Clips', '1', 'Processing Clips', '1']);
        $response->assertSeeText('Pending: 1 · Running: 1');
        $response->assertSeeText('GenerateSongJob');
        $response->assertSeeText('Last Lyria success');
        $response->assertSeeInOrder(['Real job errors, 7 days', '1']);
        $response->assertSeeInOrder(['Flagged for review', '1']);
        $response->assertDontSee('private lyrics and raw provider failure');
        $response->assertDontSee('private-provider-detail');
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
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()->assertViewHas('stats', fn ($stats) => $stats['content_filter_today'] === 1
                && $stats['real_errors_today'] === 3 && $stats['experiment_jobs_today'] === 1);
    }

    public function test_retired_pronunciation_routes_and_menu_are_gone(): void
    {
        $this->actingAs($this->user('admin'))->get(route('admin.dashboard'))->assertOk()
            ->assertDontSee('Language Hints')->assertDontSee('Harakat dictionary');
        foreach (['/admin/language-hints', '/admin/harakat-dictionary', '/admin/pashto-pronunciation', '/admin/pashto-test'] as $path) {
            $this->get($path)->assertNotFound();
            $this->post($path, ['word' => 'شپه'])->assertNotFound();
        }
    }

    public function test_dashboard_truthfully_handles_missing_provider_and_payment_evidence(): void
    {
        $response = $this->actingAs($this->user('admin'))->get(route('admin.dashboard'));

        $response->assertOk();
        $response->assertSeeText('No success recorded');
        $response->assertSeeInOrder(['Real job errors, 7 days', '0']);
        $response->assertSeeInOrder(['Flagged for review', '0']);
    }

    public function test_dashboard_attention_has_bounded_queries_and_model_hydration(): void
    {
        $admin = $this->user('admin');
        foreach (range(1, 200) as $index) {
            $this->clip($admin, $index % 2 === 0 ? 'ready' : 'failed');
            $this->job($admin, 'failed', 'raw failure '.$index);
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
        app(DashboardController::class)->index(app(AdminSettingsService::class))->render();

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
            $table->boolean('is_active')->default(true);
            $table->integer('credit_balance')->default(0);
            $table->rememberToken();
            $table->timestamps();
        });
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
            $table->integer('amount_cents');
            $table->string('currency');
            $table->string('status');
            $table->string('refund_status')->nullable();
            $table->timestamps();
        });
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
