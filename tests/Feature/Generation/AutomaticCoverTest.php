<?php

namespace Tests\Feature\Generation;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\AI\GeminiProvider;
use App\Services\CoverSelectionService;
use App\Services\GenerationProgressService;
use App\Services\GenerationTerminalService;
use App\Services\PromptService;
use App\Services\SongCoverService;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class AutomaticCoverTest extends TestCase
{
    public function test_retry_copies_completed_included_picture_without_painting_again(): void
    {
        $this->enable();
        [$user,$url,$input] = $this->fixture('song');
        $this->actingAs($user)->post($url, $input);
        $first = GenerationJob::whereJobClass(GenerateSongJob::class)->sole();
        $first->update(['status'=>'running','started_at'=>now()->subSeconds(6)]);
        $old = app(SongCoverService::class)->start($first,$input);
        $key = 'test/previous.png';
        $path = Storage::disk('media_private')->path($key);
        if (!is_dir(dirname($path))) mkdir(dirname($path),0700,true);
        (new Process(['/usr/bin/convert','-size','512x512','xc:orange',$path]))->mustRun();
        $sum = hash_file('sha256',$path);
        MediaAsset::create(['user_id'=>$user->id,'clip_id'=>$first->clip_id,'generation_job_id'=>$old->id,
            'type'=>'cover_image','storage_disk'=>'media_private','storage_key'=>$key,'mime_type'=>'image/png',
            'is_primary'=>false,'lifecycle_status'=>'retired','checksum_sha256'=>$sum,'metadata'=>['cover_version'=>true]]);
        $old->update(['status'=>'done']);
        app(GenerationTerminalService::class)->fail($first->id,'terminal_provider_or_output_failure');
        $input['submission_token']=(string) \Illuminate\Support\Str::uuid();
        $this->post($url,$input)->assertSessionHasNoErrors();
        $next = GenerationJob::whereJobClass(GenerateSongJob::class)->whereStatus('pending')->sole();
        $next->update(['request_metadata'=>[...$next->request_metadata,'cover_retry_of'=>$first->id]]);
        $cover=$this->completeAudio($next,$input);
        app()->call([Bus::dispatched(GenerateCoverImageJob::class)->last(), 'handle']);
        $copy = MediaAsset::whereGenerationJobId($cover->id)->sole();
        self::assertSame($sum,$copy->checksum_sha256);
        self::assertNotSame($key,$copy->storage_key);
        self::assertTrue($copy->is_primary);
        Http::assertNothingSent();
    }

    public function test_early_failure_and_duplicate_cover_wakeups(): void
    {
        $this->enable();
        [$user,$url,$input] = $this->fixture('song');
        $this->actingAs($user)->post($url, $input);
        $audio = GenerationJob::whereJobClass(GenerateSongJob::class)->sole();
        $wake = new \App\Jobs\StartIncludedCover($audio->id, $input);
        $audio->update(['started_at'=>now(), 'status'=>'running']);
        $wake->withFakeQueueInteractions();
        $wake->handle(app(SongCoverService::class));
        $wake->assertReleased(1);
        $audio->update(['status'=>'failed']);
        $this->travel(6)->seconds();
        $wake->handle(app(SongCoverService::class));
        Bus::assertNotDispatched(GenerateCoverImageJob::class);
        $audio->update(['status'=>'running']);
        $wake->handle(app(SongCoverService::class));
        $wake->handle(app(SongCoverService::class));
        Bus::assertDispatchedTimes(GenerateCoverImageJob::class, 1);
        $this->completeAudio($audio, $input);
        Bus::assertDispatchedTimes(GenerateCoverImageJob::class, 1);
    }

    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->rebuildIsolatedMediaSchema();
        $this->useIsolatedMediaDisks();
        $this->addBillingSchema();
        (require database_path('migrations/2026_05_24_133957_create_audit_logs_table.php'))->up();
        Schema::table('ai_usage_logs', fn (Blueprint $t) => $t->string('error_code')->nullable());
        DB::table('admin_settings')->insert(['key' => 'create_v2_enabled', 'value' => '1', 'cast' => 'bool']);
        Http::preventStrayRequests();
        Bus::fake();
    }

    private function enable(): void
    {
        DB::table('admin_settings')->where('key', 'auto_cover_enabled')->update(['value' => '1']);
        Cache::flush();
    }

    public function test_pending_song_has_no_cover_and_completion_fallback_is_idempotent(): void
    {
        DB::table('admin_settings')->where('key', 'auto_cover_enabled')->delete();
        Cache::flush();
        $this->assertTrue(app(AdminSettingsService::class)->autoCoverEnabled());
        [$user,$url,$input] = $this->fixture('song');
        $this->actingAs($user)->post($url, $input)->assertSessionHasNoErrors();
        $audio = GenerationJob::where('job_class', GenerateSongJob::class)->firstOrFail();
        Bus::assertNotDispatched(GenerateCoverImageJob::class);
        $this->assertNull(app(SongCoverService::class)->start($audio, $input));
        $cover = $this->completeAudio($audio, $input);
        $this->assertTrue(app(SongCoverService::class)->isIncluded($cover));
        $this->assertSame(0, $cover->credits_reserved);
        $this->assertDatabaseCount('credit_reservations', 1);
        Bus::assertDispatched(GenerateCoverImageJob::class, fn ($job) => $job->queue === 'cover-generation');
        Bus::assertDispatched(GenerateSongJob::class, fn ($job) => $job->queue === 'ai-generation');
        app(SongCoverService::class)->start($audio, $input);
        $this->assertDatabaseCount('generation_jobs', 2);
        Bus::assertDispatchedTimes(GenerateCoverImageJob::class, 1);
        DB::table('admin_settings')->insert(['key' => 'auto_cover_enabled', 'value' => '0', 'cast' => 'bool']);
        Cache::flush();
        $this->assertNull(app(SongCoverService::class)->start($audio, $input));
        Http::assertNothingSent();
    }

    public function test_cover_failure_never_fails_audio_and_free_recovery_is_idempotent(): void
    {
        $this->enable();
        [$user,$url,$input] = $this->fixture('song');
        $this->actingAs($user)->post($url, $input);
        $audio = GenerationJob::where('job_class', GenerateSongJob::class)->firstOrFail();
        $cover = $this->completeAudio($audio, $input);
        app(GenerationTerminalService::class)->fail($cover->id, 'terminal_provider_or_output_failure');
        $this->assertSame('done', $audio->fresh()->status);
        $clip = $audio->clip->fresh();
        $this->assertSame('ready', $clip->status);
        $state = app(CoverSelectionService::class)->state($clip);
        $this->assertNull($state['current']);
        $this->assertTrue($state['can_make_free']);
        $this->assertTrue($state['automatic_failed']);
        $this->assertFalse($state['automatic_pending']);
        $this->assertFalse(\App\Services\GenerationOutcome::real()->whereKey($cover->id)->exists());
        $a = app(SongCoverService::class)->recover($clip);
        $b = app(SongCoverService::class)->recover($clip);
        $this->assertSame($a->id, $b->id);
        $this->assertNotSame($a->id, $cover->id);
        $this->assertSame(1, $a->cover_sequence);
        $this->assertDatabaseCount('credit_reservations', 1);
        $this->assertDatabaseCount('credit_transactions', 0);
    }

    public function test_audio_is_ready_before_cover_claim_or_completion(): void
    {
        $this->enable();
        [$user,$url,$input] = $this->fixture('song');
        $this->actingAs($user)->post($url, $input);
        $audio = GenerationJob::where('job_class', GenerateSongJob::class)->firstOrFail();
        $audio->update(['status' => 'done', 'completed_at' => now()]);
        $service = app(GenerationProgressService::class);
        $this->assertSame('done', $service->payload($audio)['display_status']);
        $this->assertSame(route('studio.show', $audio->clip_id), $service->payload($audio)['result_url']);

        $cover = $this->completeAudio($audio, $input);
        $cover->update(['status' => 'running', 'progress_stage' => 'generating']);
        $this->assertSame('done', $service->payload($audio)['display_status']);
        $this->assertTrue(app(CoverSelectionService::class)->state($audio->clip->fresh())['automatic_pending']);
    }

    public function test_cover_candidates_are_private_keep_old_and_switch_history_without_charge(): void
    {
        [$user,$url,$input] = $this->fixture('cover');
        $clip = Clip::firstOrFail();
        $this->actingAs($user);
        $assets = [];
        foreach ([1, 2] as $n) {
            $key = "covers/test/$n.png";
            Storage::disk('media_private')->put($key, 'synthetic image');
            $assets[] = MediaAsset::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'type' => 'cover_image', 'storage_disk' => 'media_private', 'storage_key' => $key, 'is_primary' => $n === 1, 'lifecycle_status' => $n === 1 ? 'ready' : 'retired', 'metadata' => ['cover_version' => true, 'cover_mode' => 'paid_new']]);
        }
        [$old,$new] = $assets;
        $service = app(CoverSelectionService::class);
        $this->assertSame($new->id, $service->state($clip)['candidate']['id']);
        $this->get(route('studio.cover.preview', [$clip, $new]))->assertOk();
        $this->post(route('studio.cover.keep', [$clip, $new]))->assertRedirect();
        $this->assertTrue($old->fresh()->is_primary);
        $this->assertNull($service->state($clip)['candidate']);
        $this->post(route('studio.cover.use', [$clip, $new]))->assertRedirect();
        $this->assertTrue($new->fresh()->is_primary);
        $this->assertSame('retired', $old->fresh()->lifecycle_status);
        $this->post(route('studio.cover.use', [$clip, $old]))->assertRedirect();
        $this->assertTrue($old->fresh()->is_primary);
        $this->assertDatabaseCount('credit_transactions', 0);
        $this->assertDatabaseCount('credit_reservations', 0);
        $this->actingAs(User::factory()->create(['is_active' => true]))->get(route('studio.cover.preview', [$clip, $new]))->assertForbidden();
        $this->post(route('studio.cover.use', [$clip, $new]))->assertForbidden();
    }

    public function test_new_cover_server_price_and_no_text_are_enforced(): void
    {
        [$user,$url,$input] = $this->fixture('cover');
        $this->assertSame(3, app(AdminSettingsService::class)->newCoverCost());
        DB::table('admin_settings')->insert(['key' => 'credit_cost_cover_new', 'value' => '7', 'cast' => 'int']);
        Cache::flush();
        $this->actingAs($user)->post($url, [...$input, 'quoted_cost' => 3])->assertSessionHasErrors('quoted_cost');
        $this->assertDatabaseCount('credit_reservations', 0);
        $this->post($url, [...$input, 'text_on_cover' => 'title'])->assertSessionHasErrors('text_on_cover');
        $this->post($url, [...$input, 'quoted_cost' => 7, 'style' => 'watercolor', 'mood' => 'calm'])->assertSessionHasNoErrors();
        $this->assertSame(7, (int) DB::table('credit_reservations')->value('amount'));
        $prompt = app(PromptService::class)->buildCoverPrompt(['title' => 'Synthetic', 'language' => 'ps', 'style' => 'folk_art', 'song_style' => 'folk', 'sound_description' => 'Synthetic instruments', 'visual_theme' => 'Synthetic mountains']);
        $this->assertStringContainsString('NO text', $prompt);
        $this->assertStringContainsString('Synthetic mountains', $prompt);
    }

    public function test_automatic_cover_is_selected_after_it_finishes_without_charge(): void
    {
        $this->enable();
        [$user,$url,$input] = $this->fixture('song');
        $this->actingAs($user)->post($url, $input);
        $audio = GenerationJob::where('job_class', GenerateSongJob::class)->firstOrFail();
        $cover = $this->completeAudio($audio, $input);
        $path = Storage::disk('media_private')->path('test-cover.png');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        (new Process(['/usr/bin/convert', '-size', '512x512', 'xc:orange', $path]))->mustRun();
        $mock = $this->mock(GeminiProvider::class);
        $prompts = [];
        config(['ai.gemini.api_key' => 'fake']);
        $sequence = Http::sequence();
        foreach (['legs', 'good'] as $result) {
            $sequence->push(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode(compact('result'))]]]]]]);
        }
        Http::fake(['*' => $sequence]);
        $mock->shouldReceive('describePoemTheme')->once()->andReturn('Synthetic scene');
        $mock->shouldReceive('generateCover')->twice()->andReturnUsing(function ($params) use (&$prompts, $path) {
            $prompts[] = $params['prompt'];
            return ['status' => 'done', 'image_data' => base64_encode(file_get_contents($path)), 'mime_type' => 'image/png'];
        });
        app()->call([Bus::dispatched(GenerateCoverImageJob::class)->first(), 'handle']);
        $this->assertSame('done', $cover->fresh()->status);
        $this->assertSame(0, $cover->fresh()->credits_charged);
        $asset = MediaAsset::where('generation_job_id', $cover->id)->firstOrFail();
        Http::assertSentCount(2);
        self::assertSame($prompts[0], $prompts[1]);
        self::assertStringContainsString('Synthetic scene', $prompts[0]);
        self::assertArrayNotHasKey('art_tags', $asset->metadata);
        $this->assertSame(['legs'], $cover->fresh()->request_metadata['picture_checks']['cover']['faults']);
        $this->assertSame('good', $asset->metadata['picture_check']);
        $this->assertSame(1, MediaAsset::where('generation_job_id', $cover->id)->count());
        $this->assertStringContainsString($cover->id, $asset->storage_key);
        $this->assertTrue($asset->fresh()->is_primary);
        $this->assertSame('ready', $asset->fresh()->lifecycle_status);
        $this->assertDatabaseCount('credit_transactions', 0);
        $this->assertDatabaseCount('credit_reservations', 1);
    }

    public function test_temporary_cover_error_releases_for_retry_without_failing_song(): void
    {
        $this->enable();
        [$user,$url,$input] = $this->fixture('song');
        $this->actingAs($user)->post($url, $input);
        $audio = GenerationJob::where('job_class', GenerateSongJob::class)->firstOrFail();
        $cover = $this->completeAudio($audio, $input);
        $worker = Bus::dispatched(GenerateCoverImageJob::class)->first();
        $transport = \Mockery::mock(Job::class);
        $transport->shouldReceive('attempts')->andReturn(1);
        $transport->shouldReceive('release')->once()->with(15);
        $worker->setJob($transport);
        $mock = $this->mock(GeminiProvider::class);
        $mock->shouldReceive('describePoemTheme')->once()->andReturn('Synthetic scene');
        $mock->shouldReceive('generateCover')->andReturn(['status' => 'error', 'http_status' => 429]);
        app()->call([$worker, 'handle']);
        $audio = GenerationJob::where('job_class', GenerateSongJob::class)->firstOrFail();
        $this->assertSame('queued', $cover->fresh()->progress_stage);
        $this->assertSame('done', $audio->fresh()->status);
        $this->assertDatabaseCount('credit_transactions', 0);
    }

    public function test_ambiguous_cover_response_does_not_repeat_or_remove_audio(): void
    {
        $this->enable();
        [$user,$url,$input] = $this->fixture('song');
        $this->actingAs($user)->post($url, $input);
        $audio = GenerationJob::where('job_class', GenerateSongJob::class)->firstOrFail();
        $cover = $this->completeAudio($audio, $input);
        $worker = Bus::dispatched(GenerateCoverImageJob::class)->first();
        $transport = \Mockery::mock(Job::class);
        $transport->shouldReceive('attempts')->andReturn(1);
        $transport->shouldNotReceive('release');
        $worker->setJob($transport);
        $mock = $this->mock(GeminiProvider::class);
        $mock->shouldReceive('describePoemTheme')->once()->andReturn('Synthetic scene');
        $mock->shouldReceive('generateCover')->andReturn(['status' => 'error', 'http_status' => 503]);
        app()->call([$worker, 'handle']);
        $audio = GenerationJob::where('job_class', GenerateSongJob::class)->firstOrFail();
        $this->assertSame('failed', $cover->fresh()->progress_stage);
        $this->assertSame('done', $audio->fresh()->status);
        $this->assertDatabaseCount('credit_transactions', 0);
    }

    public function test_admin_can_edit_cover_settings_with_audit_and_non_admin_cannot(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->post(route('admin.ai.update'), ['key' => 'cover_settings', 'auto_cover_enabled' => 0, 'cover_model' => 'gemini-3.1-flash-image'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFalse(app(AdminSettingsService::class)->autoCoverEnabled());
        $this->actingAs($admin)->post(route('admin.settings.update'),['key'=>'credit_cost_cover_new','value'=>5])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(5, app(AdminSettingsService::class)->newCoverCost());
        $this->assertDatabaseHas('audit_logs', ['action' => 'cover.settings.updated']);
        $this->post(route('admin.ai.update'), ['key' => 'cover_settings', 'auto_cover_enabled' => 1, 'credit_cost_cover_new' => -1, 'cover_model' => 'invalid'])->assertSessionHasErrors(['credit_cost_cover_new', 'cover_model']);
        $this->actingAs(User::factory()->create(['is_active' => true]))->post(route('admin.ai.update'), ['key' => 'cover_settings'])->assertForbidden();
    }

    private function completeAudio(GenerationJob $audio, array $input): GenerationJob
    {
        $audio->update(['status' => 'done', 'completed_at' => now(), 'audio_saved_at' => now()]);
        $audio->clip->update(['status' => 'ready']);
        Storage::disk('media_private')->put('test/audio', 'synthetic');
        MediaAsset::create([
            'user_id' => $audio->user_id, 'clip_id' => $audio->clip_id, 'generation_job_id' => $audio->id,
            'type' => 'song_audio', 'storage_disk' => 'media_private', 'storage_key' => 'test/audio',
            'is_primary' => true, 'lifecycle_status' => 'ready',
        ]);
        $service = app(SongCoverService::class);
        $service->audioCompleted($audio, $input);

        return $service->forAudio($audio);
    }

    private function fixture(string $action): array
    {
        $user = User::factory()->create(['credit_balance' => 200, 'is_active' => true]);
        $input = ['submission_token' => (string) Str::uuid(), 'title' => 'Synthetic test', 'lyrics' => 'Synthetic test text', 'language' => 'en', 'legal' => '1'];
        if ($action === 'song') {
            $input['visibility'] = 'private';
        }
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
        MediaAsset::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'type' => $action === 'bed-regeneration' ? 'bed_audio' : 'song_audio', 'storage_disk' => 'media_private', 'storage_key' => 'synthetic/audio', 'is_primary' => true, 'lifecycle_status' => 'ready']);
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
