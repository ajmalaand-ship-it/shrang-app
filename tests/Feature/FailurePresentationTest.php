<?php

namespace Tests\Feature;

use App\Models\Clip;
use App\Models\GenerationJob;
use App\Services\FailurePresentationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class FailurePresentationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::dropAllTables();
        // Account-owned inserts lock the owning user; every clip and job has one in the real schema.
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->timestamp('deletion_started_at')->nullable();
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
            $table->timestamps();
        });
        Schema::create('ai_usage_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('generation_job_id')->nullable();
            $table->string('provider');
            $table->string('capability');
            $table->string('status');
            $table->string('error_code')->nullable();
            $table->timestamp('created_at');
        });
        Schema::create('credit_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('generation_job_id');
            $table->integer('amount');
            $table->string('status');
            $table->timestamp('expires_at');
            $table->timestamps();
        });
        Schema::create('credit_transactions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->string('type');
            $table->integer('amount');
            $table->string('reason');
            $table->uuid('reference_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function test_known_provider_failure_maps_without_exposing_raw_or_private_text(): void
    {
        [$clip, $job] = $this->fixture('Provider HTTP error 500. /home/private/secret lyrics-marker');

        $presentation = app(FailurePresentationService::class)->forClip($clip, $job);
        $message = __($presentation['reason_key']);

        self::assertSame('Song creation is paused for a few minutes. Please try again shortly.', $presentation['reason_key']);
        self::assertSame('Song creation is paused for a few minutes. Please try again shortly.', $message);
        self::assertStringNotContainsString('/home/', $message);
        self::assertStringNotContainsString('lyrics-marker', $message);
        self::assertStringNotContainsString('500', $message);
    }

    public function test_cover_and_reel_failures_name_the_right_output(): void
    {
        $presenter = app(FailurePresentationService::class);
        foreach (['cover' => \App\Jobs\GenerateCoverImageJob::class, 'reel' => \App\Jobs\GenerateReelJob::class] as $output => $class) {
            foreach (['provider_rejected', 'provider_unavailable', 'provider_credentials_unavailable', 'no_audio'] as $code) {
                [$clip, $job] = $this->fixture($code);
                $job->job_class = $class;
                $message = $presenter->forClip($clip, $job)['reason_key'];
                self::assertStringContainsString($output, strtolower($message));
                self::assertStringNotContainsString('music', strtolower($message));
            }
        }
    }

    public function test_song_storage_failure_has_a_retry_message(): void
    {
        $diagnostics = \App\Services\GenerationFailureDiagnostics::fromResult([], 'storage_error', 1);
        self::assertSame('storage_error', $diagnostics['error_code']);
        [$clip, $job] = $this->fixture($diagnostics['error_code']);
        $presentation = app(FailurePresentationService::class)->forClip($clip, $job);
        self::assertSame('We couldn\'t save your result. Please try again.', __($presentation['reason_key']));
    }

    public function test_existing_ai_usage_evidence_is_used_when_job_error_is_absent(): void
    {
        [$clip, $job] = $this->fixture(null);
        DB::table('ai_usage_logs')->insert([
            'id' => (string) Str::uuid(), 'generation_job_id' => $job->id,
            'provider' => 'lyria', 'capability' => 'song', 'status' => 'error',
            'error_code' => 'Provider returned no audio (prohibited_content).', 'created_at' => now(),
        ]);

        self::assertSame(
            'The music AI couldn\'t use these lyrics. This can happen when they look like an existing song or include words it doesn\'t allow. Change a few lines and try again.',
            app(FailurePresentationService::class)->forClip($clip, $job)['reason_key'],
        );
    }

    public function test_prohibited_content_and_other_rejections_show_the_specific_safe_hint(): void
    {
        foreach (['prohibited_content', 'provider_rejected'] as $code) {
            [$clip, $job] = $this->fixture($code);
            $presentation = app(FailurePresentationService::class)->forClip($clip, $job);
            self::assertSame('The music AI couldn\'t use these lyrics. This can happen when they look like an existing song or include words it doesn\'t allow. Change a few lines and try again.', $presentation['reason_key']);
            self::assertSame(
                'The music AI couldn\'t use these lyrics. This can happen when they look like an existing song or include words it doesn\'t allow. Change a few lines and try again.',
                __($presentation['reason_key']),
            );
        }
    }

    public function test_legacy_song_refusals_use_the_new_message_only_for_songs(): void
    {
        [$clip, $job] = $this->fixture('recitation_copyright');
        $presenter = app(FailurePresentationService::class);
        foreach (['recitation_copyright', 'Filtered due to existing copyrighted content'] as $error) {
            $job->setRawAttributes(['error_message' => $error] + $job->getAttributes());
            $presentation = $presenter->forClip($clip, $job);
            self::assertSame(__('known_work.message'), $presentation['reason_key']);
            self::assertSame($job->id, $presentation['known_work_job']);
        }
        $job->job_class = \App\Jobs\GenerateBedMusicJob::class;
        self::assertNull($presenter->forClip($clip, $job)['known_work_job']);
    }

    public function test_generic_terminal_failure_stays_truthful(): void
    {
        [$clip, $job] = $this->fixture('Generation ended before durable output was completed.');

        self::assertSame(
            'We couldn\'t finish this. Please try again.',
            app(FailurePresentationService::class)->forClip($clip, $job)['reason_key'],
        );
    }

    public function test_legacy_failure_has_generic_actionable_copy(): void
    {
        [$clip, $job] = $this->fixture(null, '2026-06-01 00:00:00');

        self::assertSame(
            'Something went wrong on our side. Please try again.',
            app(FailurePresentationService::class)->forClip($clip, $job)['reason_key'],
        );
    }

    public function test_release_wording_requires_released_reservation_and_no_debit(): void
    {
        [$clip, $job] = $this->fixture(null);
        DB::table('credit_reservations')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $job->user_id,
            'generation_job_id' => $job->id, 'amount' => 10, 'status' => 'released',
            'expires_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        self::assertSame(
            'Your credits were returned.',
            app(FailurePresentationService::class)->forClip($clip, $job)['billing_key'],
        );

        DB::table('credit_transactions')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $job->user_id, 'type' => 'debit',
            'amount' => 10, 'reason' => 'song_generation', 'reference_id' => $job->id,
            'created_at' => now(),
        ]);

        self::assertSame(
            '',
            app(FailurePresentationService::class)->forClip($clip, $job)['billing_key'],
        );
    }

    public function test_credit_copy_tracks_the_actual_hold(): void
    {
        [$clip, $job] = $this->fixture('timeout');
        $presenter = app(FailurePresentationService::class);
        self::assertSame('', $presenter->forClip($clip, $job)['billing_key']);

        DB::table('credit_reservations')->insert([
            'id' => (string) Str::uuid(), 'user_id' => $job->user_id,
            'generation_job_id' => $job->id, 'amount' => 10, 'status' => 'held',
            'expires_at' => now()->addHour(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        self::assertSame('Any held credits will be returned automatically.', $presenter->forClip($clip, $job)['billing_key']);

        DB::table('credit_reservations')->where('generation_job_id', $job->id)->update(['status' => 'released']);
        self::assertSame('Your credits were returned.', $presenter->forClip($clip, $job)['billing_key']);
    }

    public function test_unknown_billing_is_neutral_and_resolution_has_no_side_effects(): void
    {
        Queue::fake();
        [$clip, $job] = $this->fixture('cURL error 28: timed out with private prompt-marker');
        $before = [DB::table('credit_reservations')->count(), DB::table('credit_transactions')->count()];

        $presentation = app(FailurePresentationService::class)->forClip($clip, $job);

        self::assertSame('This took too long to finish. Please try again.', $presentation['reason_key']);
        self::assertSame('', $presentation['billing_key']);
        self::assertStringNotContainsString('returned', __($presentation['billing_key']));
        self::assertSame($before, [DB::table('credit_reservations')->count(), DB::table('credit_transactions')->count()]);
        Queue::assertNothingPushed();
    }

    public function test_failed_studio_template_keeps_actions_and_never_renders_raw_error_field(): void
    {
        $template = file_get_contents(resource_path('views/pages/studio/index.blade.php'));

        self::assertStringContainsString("route('create')", $template);
        self::assertStringContainsString("route('studio.delete', \$clip)", $template);
        self::assertStringContainsString("failurePresentation['reason_key']", $template);
        self::assertStringNotContainsString('Technical detail:', $template);
        self::assertStringNotContainsString('$latestJob->error_message', $template);
    }

    public function test_admin_retry_is_non_actionable_while_backend_safety_test_remains_authoritative(): void
    {
        $template = file_get_contents(resource_path('views/pages/admin/jobs/index.blade.php'));

        self::assertStringContainsString('Retry not available', $template);
        self::assertStringContainsString('disabled', $template);
        self::assertStringNotContainsString("route('admin.jobs.retry', \$job)", $template);
    }

    /** @return array{Clip, GenerationJob} */
    private function fixture(?string $error, string $createdAt = '2026-08-27 12:00:00'): array
    {
        $userId = (string) Str::uuid();
        DB::table('users')->insert(['id' => $userId]);
        $clip = Clip::query()->create([
            'id' => (string) Str::uuid(), 'user_id' => $userId, 'title' => 'Synthetic',
            'status' => 'failed',
        ]);
        $job = GenerationJob::query()->create([
            'id' => (string) Str::uuid(), 'user_id' => $userId, 'clip_id' => $clip->id,
            'job_class' => 'App\\Jobs\\GenerateSongJob', 'status' => 'failed',
            'error_message' => $error,
        ]);
        DB::table('clips')->where('id', $clip->id)->update(['created_at' => $createdAt, 'updated_at' => $createdAt]);
        DB::table('generation_jobs')->where('id', $job->id)->update(['created_at' => $createdAt, 'updated_at' => $createdAt]);

        return [$clip->fresh(), $job->fresh()];
    }
}
