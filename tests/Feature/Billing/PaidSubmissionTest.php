<?php

namespace Tests\Feature\Billing;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\AI\AIUsageTracker;
use App\Services\GenerationBillingService;
use App\Services\PronunciationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class PaidSubmissionTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->rebuildIsolatedMediaSchema();
        $this->useIsolatedMediaDisks();
        $this->addBillingSchema();
        DB::table('admin_settings')->insert(['key' => 'pashto_preparation_enabled', 'value' => '1', 'cast' => 'bool']); // Retained ON workflow.
        Bus::fake();
        Http::preventStrayRequests();
    }

    public static function actions(): array
    {
        return array_combine(['song', 'bed', 'song-regeneration', 'bed-regeneration', 'cover', 'reel'], array_map(fn ($s) => [$s], ['song', 'bed', 'song-regeneration', 'bed-regeneration', 'cover', 'reel']));
    }

    #[DataProvider('actions')]
    public function test_single_duplicate_and_completed_replay_reserve_dispatch_and_charge_once(string $action): void
    {
        [$user, $url, $input, $class, $mediaType] = $this->fixture($action);
        $first = $this->actingAs($user)->post($url, $input)->assertRedirect();
        $first->assertSessionHasNoErrors();
        $this->assertDatabaseCount('generation_jobs', 1);
        $this->assertDatabaseCount('credit_reservations', 1);
        $this->assertDatabaseCount('credit_transactions', 0);
        $this->post($url, $input)->assertRedirect($first->headers->get('Location'));
        $job = GenerationJob::firstOrFail();
        $cost = (int) $job->credits_reserved;
        if ($action==='reel') self::assertSame(0,$cost); else self::assertGreaterThan(0,$cost);
        $this->complete($job, $mediaType);
        // The duplicate receipt survives completion, cache eviction and metadata replacement.
        $job->refresh()->update(['request_metadata' => ['pronunciation_mode' => 'original']]);
        $this->post($url, $input)->assertRedirect($first->headers->get('Location'));
        $this->assertDatabaseCount('generation_jobs', 1);
        $this->assertDatabaseCount('credit_reservations', 1);
        $this->assertDatabaseCount('credit_transactions', 1);
        self::assertSame(200 - $cost, (int) $user->fresh()->credit_balance);
        Bus::assertDispatchedTimes($class, 1);
        Http::assertNothingSent();
    }

    #[DataProvider('actions')]
    public function test_overlapping_duplicate_before_first_reservation_cannot_dispatch_twice(string $action): void
    {
        [$user, $url, $input, $class] = $this->fixture($action);
        $realBilling = app(GenerationBillingService::class);
        $entered = false;
        $this->mock(GenerationBillingService::class, function ($mock) use ($url, $input, $realBilling, &$entered) {
            $mock->shouldReceive('checkAndReserve')->once()->andReturnUsing(function ($user, $type, $id) use ($url, $input, $realBilling, &$entered) {
                $entered = true;
                // First HTTP action is still running: second copy reaches the same endpoint.
                $this->post($url, $input)->assertRedirect();
                Bus::assertNothingDispatched();
                $this->assertDatabaseCount('credit_reservations', 0);

                return $realBilling->checkAndReserve($user, $type, $id);
            });
        });
        $this->actingAs($user)->post($url, $input)->assertRedirect()->assertSessionHasNoErrors();
        self::assertTrue($entered);
        $this->assertDatabaseCount('generation_jobs', 1);
        $this->assertDatabaseCount('credit_reservations', 1);
        Bus::assertDispatchedTimes($class, 1);
    }

    #[DataProvider('actions')]
    public function test_changed_request_and_fresh_action_remain_allowed(string $action): void
    {
        [$user, $url, $input, $class, $mediaType] = $this->fixture($action);
        $this->actingAs($user)->post($url, $input)->assertRedirect()->assertSessionHasNoErrors();
        // Studio retains its existing per-clip active-job limit; Create permits active distinct jobs.
        if (! in_array($action, ['song', 'bed'], true)) {
            $this->complete(GenerationJob::firstOrFail(), $mediaType);
        }
        $changed = $input;
        $changed[match ($action) {
            'reel' => 'template', 'cover' => 'style', default => 'title'
        }] = match ($action) {
            'reel' => 'now_playing', 'cover' => 'photo', default => 'Different synthetic request'
        };
        if (str_contains($action, 'regeneration')) {
            $changed['style'] = 'Different style';
        }
        $this->post($url, $changed)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('generation_jobs', 2);
        if (! in_array($action, ['song', 'bed'], true)) {
            $this->complete(GenerationJob::where('status', 'pending')->firstOrFail(), $mediaType);
        }
        $changed['submission_token'] = (string) Str::uuid();
        $this->post($url, $changed)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('generation_jobs', 3);
        $this->assertDatabaseCount('credit_reservations', 3);
        Bus::assertDispatchedTimes($class, 3);
    }

    public function test_missing_or_invalid_token_is_rejected_before_paid_work(): void
    {
        [$user, $url, $input] = $this->fixture('song');
        unset($input['submission_token']);
        $this->actingAs($user)->post($url, $input)->assertSessionHasErrors('submission_token');
        $input['submission_token'] = 'invalid';
        $this->post($url, $input)->assertSessionHasErrors('submission_token');
        $this->assertDatabaseCount('generation_jobs', 0);
        $this->assertDatabaseCount('credit_reservations', 0);
        Bus::assertNothingDispatched();
    }

    public function test_token_is_scoped_to_user_and_action_and_forms_supply_fresh_tokens(): void
    {
        [$user, $url, $input] = $this->fixture('song');
        $this->actingAs($user)->post($url, $input)->assertRedirect();
        $other = User::factory()->create(['credit_balance' => 200, 'is_active' => true]);
        $this->actingAs($other)->post($url, $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('create.bed'), $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('generation_jobs', 3);
        $html = $this->get(route('create'))->assertOk()->getContent();
        preg_match_all('/name="submission_token" value="([^"]+)"/', $html, $matches);
        self::assertCount(2, $matches[1]);
        self::assertNotSame($matches[1][0], $matches[1][1]);
        foreach ($matches[1] as $token) {
            self::assertTrue(Str::isUuid($token));
        }
    }

    public function test_failed_dispatch_replay_does_not_reserve_or_dispatch_again(): void
    {
        [$user, $url, $input] = $this->fixture('song');
        Bus::shouldReceive('dispatch')->once()->andThrow(new \RuntimeException('Synthetic dispatch failure'));
        $response = $this->actingAs($user)->post($url, $input)->assertRedirect();
        $response->assertRedirect(route('progress.show', GenerationJob::firstOrFail()));
        $this->post($url, $input)->assertRedirect();
        $this->assertDatabaseCount('generation_jobs', 1);
        $this->assertDatabaseHas('credit_reservations', ['status' => 'released']);
        $this->assertDatabaseCount('credit_transactions', 0);
    }

    public static function studioActions(): array
    {
        return array_intersect_key(self::actions(), array_flip(['song-regeneration', 'bed-regeneration', 'cover', 'reel']));
    }

    #[DataProvider('studioActions')]
    public function test_stale_studio_precheck_cannot_bypass_existing_active_clip_limit(string $action): void
    {
        [$user, $url, $input, $class] = $this->fixture($action);
        $interleaved = false;
        DB::listen(function ($query) use (&$interleaved, $url, $input) {
            if (! $interleaved && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'generation_jobs')) {
                $interleaved = true;
                // The outer request has read "no active job". Another action now wins creation.
                $input['submission_token'] = (string) Str::uuid();
                $this->post($url, $input)->assertRedirect()->assertSessionHasNoErrors();
            }
        });
        $this->actingAs($user)->post($url, $input)->assertRedirect()->assertSessionHasNoErrors();
        self::assertTrue($interleaved);
        $this->assertDatabaseCount('generation_jobs', 1);
        $this->assertDatabaseCount('credit_reservations', 1);
        Bus::assertDispatchedTimes($class, 1);
    }

    public function test_failed_claim_rolls_back_clip_and_can_be_resubmitted(): void
    {
        [$user, $url, $input] = $this->fixture('song');
        $failOnce = true;
        GenerationJob::creating(function () use (&$failOnce) {
            if ($failOnce) {
                $failOnce = false;
                throw new \RuntimeException('Synthetic insert failure');
            }
        });
        $this->actingAs($user)->post($url, $input)->assertStatus(500);
        $this->assertDatabaseCount('clips', 0);
        $this->assertDatabaseCount('generation_jobs', 0);
        $this->assertDatabaseCount('credit_reservations', 0);
        Bus::assertNothingDispatched();
        $this->post($url, $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('clips', 1);
        $this->assertDatabaseCount('generation_jobs', 1);
        Bus::assertDispatchedTimes(GenerateSongJob::class, 1);
    }

    public function test_pashto_original_manual_and_reviewed_automatic_submissions_preserve_text_without_worker_preparation(): void
    {
        $this->mock(PronunciationService::class)->shouldReceive('preparationGuidance')->andReturn([]);
        $this->mock(AIUsageTracker::class)->shouldReceive('track')->once();
        config(['ai.gemini.api_key' => 'synthetic-only']);
        Http::fake(['*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '{"edits":[],"reviewed_lines":[0,1],"final_review_complete":true}']]]]]])]);
        [$user,$url,$input] = $this->fixture('song');
        $source = "  مينه\r\nزړه\u{200C}  ";
        $manual = " مِينه\r\nزړه ";
        $this->actingAs($user)->postJson(route('create.pronunciation-preview'), ['lyrics' => $source, 'language' => 'ps'])->assertOk()->assertJsonPath('singing_version', $source);
        foreach (['original', 'manual', 'automatic'] as $mode) {
            $data = array_merge($input, ['submission_token' => (string) Str::uuid(), 'language' => 'ps', 'lyrics' => $source, 'pronunciation_mode' => $mode, 'singing_version' => $mode === 'manual' ? $manual : $source]);
            $this->actingAs($user)->post($url, $data)->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSame($source, Clip::latest()->first()->lyrics_input);
        }
        Bus::assertDispatched(GenerateSongJob::class, function ($job) use ($manual) {
            $p = (new \ReflectionProperty($job, 'params'))->getValue($job);

            return $p['pronunciation_mode'] === 'manual' && $p['singing_version'] === $manual;
        });
        Bus::assertDispatched(GenerateSongJob::class, function ($job) use ($source) {
            $p = (new \ReflectionProperty($job, 'params'))->getValue($job);

            if ($p['pronunciation_mode'] !== 'automatic') {
                return false;
            }
            self::assertSame('reviewed_ai_preparation', $p['preparation_evidence']['source']);
            self::assertSame(2, $p['preparation_evidence']['reviewed_nonempty_lines']);

            return $p['pronunciation_mode'] === 'automatic' && $p['singing_version'] === $source;
        });
        self::assertSame(3, Http::recorded()->filter(fn ($pair) => ($pair[0]['event'] ?? null) === 'song_submitted')->count());
    }

    public function test_unreviewed_or_stale_automatic_submission_is_rejected_before_credits_or_dispatch(): void
    {
        $this->mock(PronunciationService::class)->shouldReceive('preparationGuidance')->andReturn([]);
        [$user,$url,$input] = $this->fixture('song');
        $this->actingAs($user)->post($url, array_merge($input, ['language' => 'ps', 'pronunciation_mode' => 'automatic', 'singing_version' => 'unreviewed']))->assertSessionHasErrors('singing_version');
        $this->assertDatabaseCount('generation_jobs', 0);
        $this->assertDatabaseCount('credit_reservations', 0);
        Bus::assertNothingDispatched();
        Http::assertNothingSent();
    }

    public function test_regeneration_reuses_previous_manual_version_and_allows_explicit_original_override(): void
    {
        [$user,$url,$input] = $this->fixture('song-regeneration');
        $clip = Clip::firstOrFail();
        $clip->update(['language' => 'ps', 'lyrics_input' => 'مينه']);
        GenerationJob::create(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => GenerateSongJob::class, 'status' => 'done', 'request_metadata' => ['pronunciation_mode' => 'manual', 'singing_version' => 'مِينه']]);
        unset($input['lyrics']);
        $this->actingAs($user)->post($url, $input)->assertSessionHasNoErrors();
        Bus::assertDispatched(GenerateSongJob::class, function ($job) {
            $p = (new \ReflectionProperty($job, 'params'))->getValue($job);

            return $p['lyrics'] === 'مينه' && $p['singing_version'] === 'مِينه' && $p['pronunciation_mode'] === 'manual';
        });
        GenerationJob::where('status', 'pending')->update(['status' => 'done']);
        $input['submission_token'] = (string) Str::uuid();
        $input['pronunciation_mode'] = 'original';
        $this->post($url, $input)->assertSessionHasNoErrors();
        Bus::assertDispatched(GenerateSongJob::class, function ($job) {
            $p = (new \ReflectionProperty($job, 'params'))->getValue($job);

            return $p['lyrics'] === 'مينه' && $p['singing_version'] === null && $p['pronunciation_mode'] === 'original';
        });
        Http::assertNothingSent();
    }

    public function test_pashto_studio_restores_exact_selected_version_and_emits_private_browser_fixture(): void
    {
        [$user,$url,$input] = $this->fixture('song-regeneration');
        $clip = Clip::firstOrFail();
        $clip->update(['language' => 'ps', 'lyrics_input' => "مينه\nزړه"]);
        GenerationJob::create(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => GenerateSongJob::class, 'status' => 'done', 'request_metadata' => ['pronunciation_mode' => 'manual', 'singing_version' => "مِينه\nزړه"]]);
        $failed = GenerationJob::create(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => GenerateSongJob::class, 'status' => 'failed', 'created_at' => now()->addSecond(), 'request_metadata' => ['pronunciation_mode' => 'manual', 'singing_version' => "مِينه\nزړه", 'original_lyrics' => "مينه\nزړه"]]);
        $response = $this->actingAs($user)->get(route('studio.show', $clip))->assertOk();
        $response->assertSee('data-pashto-preparation', false)->assertSee('مِينه', false)->assertSee('data-prepare', false);
        $directory = getenv('SHRANG_BROWSER_EVIDENCE_DIR') ?: sys_get_temp_dir().'/shrang-pashto-fixtures';
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        $path = $directory.'/studio-synthetic.html';
        file_put_contents($path, $response->getContent());
        if (getenv('SHRANG_BROWSER_EVIDENCE_DIR')) {
            $source = (new Process(['git', 'show', 'HEAD:resources/views/pages/studio/index.blade.php'], base_path()))->mustRun()->getOutput();
            file_put_contents($directory.'/studio-baseline.html', Blade::render($source, $response->original->getData()));
        }

    }

    public function test_pashto_missing_mode_is_automatic_and_cannot_silently_bypass_preparation(): void
    {
        $this->mock(PronunciationService::class)->shouldReceive('preparationGuidance')->andReturn([]);
        [$user,$url,$input] = $this->fixture('song');
        $this->actingAs($user)->post($url, array_merge($input, ['language' => 'ps']))->assertSessionHasErrors('singing_version');
        $this->assertDatabaseCount('generation_jobs', 0);
        $this->assertDatabaseCount('credit_reservations', 0);
        Bus::assertNothingDispatched();
        Http::assertNothingSent();
    }

    public function test_legacy_original_regeneration_is_retained_while_new_pashto_forms_default_to_automatic(): void
    {
        [$user,$url,$input] = $this->fixture('song-regeneration');
        $clip = Clip::firstOrFail();
        $clip->update(['language' => 'ps', 'lyrics_input' => 'مينه']);
        $response = $this->actingAs($user)->get(route('studio.show', $clip))->assertOk();
        $response->assertSee('id="studio-pronunciation-mode" name="pronunciation_mode" value="automatic"', false);
        GenerationJob::create(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => GenerateSongJob::class, 'status' => 'done', 'request_metadata' => ['pronunciation_mode' => 'original', 'original_lyrics' => 'مينه', 'singing_version' => 'مينه']]);
        $this->get(route('studio.show', $clip))->assertOk()->assertSee('value="original"', false)->assertSee('data-original-bypass checked', false);
        unset($input['lyrics']);
        $this->post($url, $input)->assertSessionHasNoErrors();
        Bus::assertDispatched(GenerateSongJob::class, function ($job) {
            $params = (new \ReflectionProperty($job, 'params'))->getValue($job);

            return $params['pronunciation_mode'] === 'original' && $params['singing_version'] === null;
        });
        Http::assertNothingSent();
    }

    private function complete(GenerationJob $job, string $mediaType): void
    {
        $key = 'synthetic/'.$job->id;
        Storage::disk('media_private')->put($key, str_repeat('x', 64));
        MediaAsset::create(['user_id' => $job->user_id, 'clip_id' => $job->clip_id, 'generation_job_id' => $job->id, 'type' => $mediaType, 'storage_disk' => 'media_private', 'storage_key' => $key, 'file_size_bytes' => 64, 'is_temp' => false, 'lifecycle_status' => 'ready']);
        $billing = app(GenerationBillingService::class);
        $billing->completeAfterDurableOutput($job->id, $mediaType);
        $billing->completeAfterDurableOutput($job->id, $mediaType);
    }

    private function fixture(string $action): array
    {
        if ($action === 'reel') {
            foreach (['reel_vinyl_spin_enabled' => 'Vinyl Spin', 'reel_now_playing_enabled' => 'Now Playing'] as $key => $label) {
                DB::table('admin_settings')->updateOrInsert(['key' => $key], ['value' => '1', 'cast' => 'bool', 'label' => $label]);
            }
        }
        $user = User::factory()->create(['credit_balance' => 200, 'is_active' => true]);
        $input = ['submission_token' => (string) Str::uuid(), 'title' => 'Synthetic test', 'lyrics' => 'Synthetic test text', 'language' => 'en', 'legal' => '1'];
        $class = match ($action) {
            'bed', 'bed-regeneration' => GenerateBedMusicJob::class, 'cover' => GenerateCoverImageJob::class, 'reel' => GenerateReelJob::class, default => GenerateSongJob::class
        };
        $mediaType = match ($action) {
            'bed', 'bed-regeneration' => 'bed_audio', 'cover' => 'cover_image', 'reel' => 'reel_video', default => 'song_audio'
        };
        if (in_array($action, ['song', 'bed'], true)) {
            return [$user, route('create.'.$action), $input, $class, $mediaType];
        }
        $clip = Clip::create(['user_id' => $user->id, 'title' => 'Synthetic ready', 'lyrics_input' => 'Synthetic test text', 'language' => 'en', 'script_direction' => 'ltr', 'status' => 'ready', 'visibility' => 'private', 'slug' => (string) Str::uuid()]);
        Storage::disk('media_private')->put('synthetic/audio', 'synthetic audio fixture');
        MediaAsset::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'type' => $action === 'bed-regeneration' ? 'bed_audio' : 'song_audio', 'storage_disk' => 'media_private', 'storage_key' => 'synthetic/audio', 'duration_seconds'=>60, 'is_primary' => true, 'lifecycle_status' => 'ready']);
        $route = str_contains($action, 'regeneration') ? 'studio.audio.regenerate' : 'studio.'.$action;

        return [$user, route($route, $clip), $input, $class, $mediaType];
    }

    private function addBillingSchema(): void
    {
        Schema::table('generation_jobs', function (Blueprint $table): void {
            $table->string('ai_provider')->nullable();
            $table->integer('credits_reserved')->default(0);
            $table->integer('credits_charged')->nullable();
            $table->string('provider_job_id')->nullable();
            $table->json('provider_response')->nullable();
            $table->json('request_metadata')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('started_at')->nullable();
        });
        Schema::create('credit_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('generation_job_id')->unique();
            $table->integer('amount');
            $table->string('status');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('committed_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
        });
        Schema::create('credit_transactions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('payment_order_id')->nullable();
            $table->string('type');
            $table->integer('amount');
            $table->string('reason');
            $table->uuid('reference_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('ai_usage_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->nullable();
            $table->uuid('generation_job_id')->nullable();
            $table->string('provider');
            $table->string('capability');
            $table->decimal('provider_cost_usd', 10, 4)->nullable();
            $table->string('status')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }
}
