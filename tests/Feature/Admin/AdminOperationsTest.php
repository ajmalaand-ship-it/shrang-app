<?php

namespace Tests\Feature\Admin;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateSongJob;
use App\Models\AiUsageLog;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AdminOperationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::dropAllTables();
        $this->createSchema();
    }

    public function test_jobs_filters_and_filtered_pagination_are_bounded_and_persisted(): void
    {
        $admin = $this->user('admin', 'Owner');
        $needle = $this->clip($admin, 'Needle Clip');
        foreach (range(1, 31) as $index) {
            $this->job($admin, $needle, GenerateSongJob::class, 'lyria', 'failed', now()->subMinutes($index));
        }
        $other = $this->clip($admin, 'Other Clip');
        $this->job($admin, $other, GenerateCoverImageJob::class, 'gemini', 'done', now());

        $response = $this->actingAs($admin)->get(route('admin.jobs.index', [
            'status' => 'failed', 'provider' => 'lyria', 'type' => 'song', 'search' => 'Needle',
        ]));

        $response->assertOk()->assertSee('Needle Clip')->assertDontSee('Other Clip');
        self::assertStringContainsString('page=2', $response->getContent());
        foreach (['status=failed', 'provider=lyria', 'type=song', 'search=Needle'] as $query) {
            self::assertStringContainsString($query, html_entity_decode($response->getContent()));
        }
        self::assertCount(30, $response->viewData('jobs')->items());
    }

    public function test_each_jobs_filter_and_id_or_clip_search_uses_existing_fields(): void
    {
        $admin = $this->user('admin', 'Owner');
        $songClip = $this->clip($admin, 'Song Needle');
        $song = $this->job($admin, $songClip, GenerateSongJob::class, 'lyria', 'done', now());
        $coverClip = $this->clip($admin, 'Cover Other');
        $this->job($admin, $coverClip, GenerateCoverImageJob::class, 'gemini', 'failed', now());

        $this->actingAs($admin)->get(route('admin.jobs.index', ['provider' => 'gemini']))->assertOk()->assertSee('Cover Other')->assertDontSee('Song Needle');
        $this->actingAs($admin)->get(route('admin.jobs.index', ['type' => 'song']))->assertOk()->assertSee('Song Needle')->assertDontSee('Cover Other');
        $this->actingAs($admin)->get(route('admin.jobs.index', ['search' => substr($song->id, 0, 12)]))->assertOk()->assertSee('Song Needle')->assertDontSee('Cover Other');
        $this->actingAs($admin)->get(route('admin.jobs.index', ['search' => $coverClip->id]))->assertOk()->assertSee('Cover Other')->assertDontSee('Song Needle');
    }

    public function test_failed_today_uses_failure_time_and_preserves_the_all_time_filter(): void
    {
        $this->travelTo(today()->addHours(12));
        $admin = $this->user('admin', 'Owner');
        $clip = $this->clip($admin, 'Job history');
        $recent = $this->job($admin, $clip, GenerateSongJob::class, 'lyria', 'failed', today()->subDay(), ['completed_at' => today()]);
        $old = $this->job($admin, $clip, GenerateSongJob::class, 'lyria', 'failed', today()->subDay());
        $other = $this->job($admin, $clip, GenerateSongJob::class, 'lyria', 'done', now());

        $this->actingAs($admin)->get(route('admin.jobs.index', ['section' => 'failed_today']))
            ->assertOk()->assertSee('job-'.$recent->id)->assertDontSee('job-'.$old->id)->assertDontSee('job-'.$other->id);
        $this->get(route('admin.jobs.index', ['status' => 'failed']))
            ->assertOk()->assertSee('job-'.$recent->id)->assertSee('job-'.$old->id)->assertDontSee('job-'.$other->id);
    }

    public function test_jobs_show_operational_fields_safe_links_and_only_allowlisted_errors(): void
    {
        $admin = $this->user('admin', 'Owner');
        $clip = $this->clip($admin, 'Operational Clip');
        $started = now()->subMinutes(3);
        $job = $this->job($admin, $clip, GenerateSongJob::class, 'lyria', 'failed', now()->subMinutes(4), [
            'attempts' => 3, 'started_at' => $started, 'completed_at' => $started->copy()->addSeconds(120),
            'error_message' => 'secret-token private payload provider HTTP 503',
        ]);
        $this->job($admin, $clip, GenerateSongJob::class, 'lyria', 'failed', now()->subMinutes(2), [
            'error_message' => 'secret-token ambiguous historical failure',
        ]);
        $this->job($admin, $clip, GenerateBedMusicJob::class, 'lyria', 'pending', now()->subDays(8));
        $this->job($admin, $clip, GenerateSongJob::class, 'lyria', 'running', now()->subHours(2), ['started_at' => now()->subHours(2)]);
        $this->job($admin, $clip, GenerateSongJob::class, 'lyria', 'done', now()->subMinute(), ['completed_at' => now()]);

        $response = $this->actingAs($admin)->get(route('admin.jobs.index'));
        $response->assertOk()
            ->assertSee('Job / Clip')->assertSee('Generation Type')->assertSee('Failure Reason')->assertSee('Action')
            ->assertSee('placeholder="Job ID or clip title"', false)
            ->assertSee('Song')->assertSee('Bed Music')->assertSee('Completed')->assertSee('Finished:')
            ->assertSee('120s')->assertSee('Provider unavailable / rate limited')
            ->assertSee('An unexpected generation error occurred')
            ->assertSee('Stale')->assertSee('Needs attention')
            ->assertSee(route('admin.users.show', $admin), false)->assertSee(route('studio.show', $clip), false)
            ->assertSee(route('admin.clips.index', ['title' => $clip->title]), false)
            ->assertSee('Retry not available')
            ->assertSee('This job cannot be safely retried because its original generation details are incomplete.')
            ->assertSee('<button type="button" class="sh-btn sh-btn--sm sh-btn--ghost" disabled>↺ Retry not available</button>', false)
            ->assertDontSee('/retry')->assertDontSee('Requeue')->assertDontSee('name="_method"', false)
            ->assertDontSee('secret-token')->assertDontSee('private payload')->assertDontSee('ambiguous historical failure');
        $jobsTable = Str::between($response->getContent(), '<table class="admin-table">', '</table>');
        self::assertStringNotContainsString('<form', $jobsTable);
    }

    public function test_jobs_page_has_constant_queries_without_per_row_relationship_lookups(): void
    {
        $admin = $this->user('admin', 'Owner');
        foreach (range(1, 35) as $index) {
            $clip = $this->clip($admin, 'Clip '.$index);
            $this->job($admin, $clip, GenerateSongJob::class, 'lyria', 'done', now()->subMinutes($index));
        }

        $measurement = $this->measure(fn () => $this->actingAs($admin)->get(route('admin.jobs.index'))->assertOk());
        self::assertSame(6, $measurement['selects']);
        self::assertSame([], $measurement['mutations']);
    }

    public function test_ai_usage_keeps_costs_but_excludes_attempt_errors_from_error_view(): void
    {
        $admin = $this->user('admin', 'Owner');
        $clip = $this->clip($admin, 'Usage Clip');
        $job = $this->job($admin, $clip, GenerateSongJob::class, 'lyria', 'done', now());
        $this->usage($admin, $job, 'lyria', 'song', 'success', null, now());
        $this->usage($admin, $job, 'lyria', 'song', 'error', 'RESOURCE_EXHAUSTED private-secret', now());
        $this->usage($admin, $job, 'lyria', 'bed', 'timeout', 'curl error 28 private-url', now());
        $this->usage($admin, $job, 'lyria', 'song', 'error', 'old private error', now()->subDays(8));

        $response = $this->actingAs($admin)->get(route('admin.ai-usage.index', ['exclude_admin_test' => 0]));
        $response->assertOk()->assertSee('data-admin-stat="real-job-errors"', false)
            ->assertSee('Total AI Calls')->assertSee('Real job errors')->assertSee('0')->assertSee('All time')
            ->assertSee('Provider Cost Data')->assertSee('Average Provider Response Time')
            ->assertSee("Today's Usage")->assertSee('3 AI calls')->assertSee("This Week's Usage")->assertSee('Cost: Not recorded')
            ->assertSee('Not recorded')->assertDontSee('$0.00')
            ->assertSee('No real job errors match these filters.')
            ->assertSee('Provider / Capability')->assertSee('Response Time / Output Length')
            ->assertSee('Failure Reason')->assertSee('Date / Time')
            ->assertDontSee('private-secret')->assertDontSee('private-url')
            ->assertDontSee('provider health')->assertDontSee('account health')->assertDontSee('quota estimate')
            ->assertDontSee('model history')->assertDontSee('reputation');
    }

    public function test_ai_usage_filters_and_date_range_are_validated_and_applied(): void
    {
        $admin = $this->user('admin', 'Owner');
        $job = $this->job($admin, $this->clip($admin, 'Usage Clip'), GenerateSongJob::class, 'lyria', 'done', now());
        $this->usage($admin, $job, 'lyria', 'song', 'success', null, now(), 101);
        $this->usage($admin, $job, 'gemini', 'cover', 'error', 'validation failed', now()->subDays(2), 202);

        $this->actingAs($admin)->get(route('admin.ai-usage.index', ['exclude_admin_test' => 0, 'provider' => 'gemini']))->assertOk()->assertDontSee('202ms')->assertDontSee('101ms');
        $this->actingAs($admin)->get(route('admin.ai-usage.index', ['exclude_admin_test' => 0, 'capability' => 'song']))->assertOk()->assertSee('101ms')->assertDontSee('202ms');
        $this->actingAs($admin)->get(route('admin.ai-usage.index', ['exclude_admin_test' => 0, 'status' => 'error']))->assertOk()->assertDontSee('202ms')->assertDontSee('101ms');
        $this->actingAs($admin)->get(route('admin.ai-usage.index', ['exclude_admin_test' => 0, 'date_from' => now()->format('Y-m-d'), 'date_to' => now()->format('Y-m-d')]))->assertOk()->assertSee('101ms')->assertDontSee('202ms');
        $this->actingAs($admin)->get(route('admin.ai-usage.index', ['exclude_admin_test' => 0, 'status' => 'invented']))->assertSessionHasErrors('status');
    }

    public function test_ai_usage_pagination_timestamp_safe_categories_and_relationship_links(): void
    {
        $admin = $this->user('admin', 'Owner');
        $clip = $this->clip($admin, 'Usage Clip');
        $job = $this->job($admin, $clip, GenerateBedMusicJob::class, 'lyria', 'done', now());
        foreach (range(1, 31) as $index) {
            $this->job($admin, $clip, GenerateBedMusicJob::class, 'lyria', 'failed', now()->subSeconds($index),
                ['error_message' => 'timeout', 'completed_at' => now()->subSeconds($index)]);
            $this->usage($admin, $job, 'lyria', 'bed', 'error', 'secret request timed out', now()->subSeconds($index), 300 + $index, 60);
        }

        $response = $this->actingAs($admin)->get(route('admin.ai-usage.index', ['exclude_admin_test' => 0, 'provider' => 'lyria', 'status' => 'error']));
        $response->assertOk()->assertSee('timed out')->assertDontSee('secret request')
            ->assertSee(now()->format('Y-m-d'))->assertDontSee('Output length: 60s');
        self::assertCount(30, $response->viewData('outcomes')->items());
        self::assertSame(31, $response->viewData('outcomes')->total());
        $html = html_entity_decode($response->getContent());
        self::assertStringContainsString('outcomes=2', $html);
        self::assertStringContainsString('provider=lyria', $html);
        self::assertStringContainsString('status=error', $html);
        $this->get(route('admin.jobs.index', ['search' => $job->id]))->assertOk()
            ->assertSee('Provider attempt notes (31)')->assertDontSee('secret request');
    }

    public function test_ai_usage_page_has_constant_bounded_queries_and_no_n_plus_one(): void
    {
        $admin = $this->user('admin', 'Owner');
        foreach (range(1, 35) as $index) {
            $clip = $this->clip($admin, 'Usage '.$index);
            $job = $this->job($admin, $clip, GenerateSongJob::class, 'lyria', 'done', now());
            $this->usage($admin, $job, 'lyria', 'song', 'success', null, now()->subMinutes($index));
        }

        $measurement = $this->measure(fn () => $this->actingAs($admin)->get(route('admin.ai-usage.index', ['exclude_admin_test' => 0]))->assertOk());
        self::assertLessThanOrEqual(11, $measurement['selects']);
        self::assertSame([], $measurement['mutations']);
    }

    private function measure(callable $request): array
    {
        $selects = 0;
        $mutations = [];
        $tracking = true;
        DB::listen(function (QueryExecuted $query) use (&$selects, &$mutations, &$tracking): void {
            if (! $tracking) {
                return;
            }
            if (preg_match('/^\s*select\b/i', $query->sql)) {
                $selects++;
            }
            if (preg_match('/^\s*(insert|update|delete|replace|alter|create|drop|truncate)\b/i', $query->sql)) {
                $mutations[] = $query->sql;
            }
        });
        $request();
        $tracking = false;

        return compact('selects', 'mutations');
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->boolean('is_active')->default(true);
            $table->integer('credit_balance')->default(0);
            $table->rememberToken();
            $table->timestamps();
        });
        (require database_path('migrations/2026_12_14_010000_create_music_lab_songs_table.php'))->up();
        Schema::create('clips', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('title')->nullable();
            $table->string('status');
            $table->string('visibility');
            $table->string('slug')->nullable();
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
            $table->string('ai_provider')->nullable();
            $table->string('status');
            $table->unsignedTinyInteger('progress_pct')->default(0);
            $table->string('progress_message')->nullable();
            $table->integer('credits_reserved')->default(0);
            $table->integer('credits_charged')->nullable();
            $table->string('provider_job_id')->nullable();
            $table->json('provider_response')->nullable();
            $table->json('request_metadata')->nullable();
            $table->text('error_message')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('ai_usage_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->nullable();
            $table->uuid('generation_job_id')->nullable();
            $table->string('provider');
            $table->string('capability');
            $table->integer('prompt_tokens')->nullable();
            $table->integer('output_tokens')->nullable();
            $table->integer('duration_seconds')->nullable();
            $table->decimal('provider_cost_usd', 10, 6)->nullable();
            $table->integer('latency_ms')->nullable();
            $table->string('status');
            $table->string('error_code')->nullable();
            $table->timestamp('created_at');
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

    private function user(string $role, string $name): User
    {
        return User::query()->create(['id' => (string) Str::uuid(), 'name' => $name, 'email' => Str::uuid().'@example.test', 'password' => 'not-used', 'role' => $role, 'is_active' => true, 'credit_balance' => 0]);
    }

    private function clip(User $user, string $title): Clip
    {
        return Clip::query()->create(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'title' => $title, 'status' => 'ready', 'visibility' => 'private', 'slug' => Str::slug($title).'-'.Str::lower(Str::random(4))]);
    }

    private function job(User $user, Clip $clip, string $class, string $provider, string $status, $createdAt, array $extra = []): GenerationJob
    {
        return GenerationJob::query()->forceCreate(array_merge(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => $class, 'ai_provider' => $provider, 'status' => $status, 'attempts' => 1, 'created_at' => $createdAt, 'updated_at' => $createdAt], $extra));
    }

    private function usage(User $user, GenerationJob $job, string $provider, string $capability, string $status, ?string $error, $createdAt, int $latency = 100, ?int $duration = null): AiUsageLog
    {
        return AiUsageLog::query()->create(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'generation_job_id' => $job->id, 'provider' => $provider, 'capability' => $capability, 'duration_seconds' => $duration, 'provider_cost_usd' => null, 'latency_ms' => $latency, 'status' => $status, 'error_code' => $error, 'created_at' => $createdAt]);
    }
}
