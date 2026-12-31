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
use App\Services\AccountWriteGuard;
use App\Services\AI\AIService;
use App\Services\AI\GeminiProvider;
use App\Services\GenerationFailureDiagnostics;
use App\Services\GenerationProgressService;
use App\Services\GenerationTerminalService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class GenerationProgressTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->rebuildIsolatedMediaSchema();
        $this->useIsolatedMediaDisks();
        $this->addBillingSchema();
        Schema::table('ai_usage_logs', fn (Blueprint $t) => $t->string('error_code')->nullable());
        DB::table('admin_settings')->insert(['key' => 'create_v2_enabled', 'value' => '1', 'cast' => 'bool']);
        Http::preventStrayRequests();
        Bus::fake();
    }

    public static function actions(): array
    {
        return array_map(fn ($a) => [$a], ['song', 'bed', 'song-regeneration', 'bed-regeneration', 'cover', 'reel']);
    }

    #[DataProvider('actions')]
    public function test_submit_redirect_and_failed_retry_use_normal_billing_once(string $action): void
    {
        [$user,$url,$input,$class] = $this->fixture($action);
        if ($action === 'song') $this->withPaidOrder($user);
        $input += ['description' => 'Synthetic description', 'song_length' => 180];
        $this->actingAs($user)->post($url, $input)->assertSessionHasNoErrors()->assertRedirect();
        $old = GenerationJob::firstOrFail();
        $this->assertSame('queued', $old->progress_stage);
        $this->assertNotEmpty($old->retry_request);
        $this->assertStringNotContainsString('Synthetic', DB::table('generation_jobs')->value('retry_request'));
        $this->assertArrayNotHasKey('retry_request', $old->toArray());
        $this->get(route('progress.show', $old))->assertOk()->assertDontSee('Synthetic description');
        app(GenerationTerminalService::class)->fail($old->id, 'terminal_provider_or_output_failure');
        $this->assertSame('released', DB::table('credit_reservations')->where('generation_job_id', $old->id)->value('status'));
        $first = $this->post(route('progress.retry', $old))->assertSessionHasNoErrors()->assertRedirect();
        $this->post(route('progress.retry', $old))->assertRedirect($first->headers->get('Location'));
        $this->assertDatabaseCount('generation_jobs', 2);
        $this->assertDatabaseCount('credit_reservations', 2);
        $this->assertDatabaseCount('credit_transactions', 0);
        Bus::assertDispatchedTimes($class, 2);
        $new = GenerationJob::where('id', '!=', $old->id)->firstOrFail();
        $this->assertSame($old->id, $new->request_metadata['recovery_of']);
        $this->assertEquals($old->retry_request, $new->retry_request);
        $first->assertRedirect(route('progress.show', $new));
        Http::assertNothingSent();
    }

    public function test_retired_recitation_replays_as_automatic_without_changing_history(): void
    {
        [$user, $url, $input] = $this->fixture('song');
        $input['language'] = 'ps';
        $this->actingAs($user)->post($url, $input)->assertSessionHasNoErrors();
        $old = GenerationJob::sole();
        $snapshot = $old->retry_request;
        $snapshot['input']['style'] = 'recitation';
        $old->update(['retry_request' => $snapshot]);
        app(GenerationTerminalService::class)->fail($old->id, 'terminal_provider_or_output_failure');
        $this->get(route('progress.edit', $old))->assertSessionHas('_old_input.style', '');
        $this->post(route('progress.retry', $old))->assertSessionHasNoErrors()->assertRedirect();
        $new = GenerationJob::where('id', '!=', $old->id)->sole();
        self::assertSame('', $new->retry_request['input']['style'] ?? '');
        self::assertSame('recitation', $old->fresh()->retry_request['input']['style']);
    }

    public function test_voice_worker_retries_only_local_audio_and_releases_once(): void
    {
        [$user,$url,$input] = $this->fixture('song');
        $this->actingAs($user)->post($url,$input);
        $job = GenerationJob::sole();
        $job->update(['status'=>'running','request_metadata'=>['style'=>'voice_only','lyria_edit'=>'discard']]);
        $path = storage_path("app/voice-originals/{$job->id}.mp3");
        try {
            foreach ([1,2] as $delivery) {
                \App\Jobs\FinishVoice::queueOriginal($job,'fixture',[], 'sample',null);
            }
            Bus::assertDispatchedTimes(\App\Jobs\FinishVoice::class,1);
            $worker = Bus::dispatched(\App\Jobs\FinishVoice::class)->sole();
            self::assertSame('voice-only',$worker->queue);
            self::assertSame(2,$worker->tries);
            self::assertSame('fixture',file_get_contents($path));
            self::assertArrayNotHasKey('lyria_edit',$job->refresh()->request_metadata);
            $service = app(GenerationProgressService::class);
            self::assertSame('Removing the music',$service->payload($job)['status_text']);
            $worker->failed(null);
            $worker->failed(null);
            self::assertTrue($service->released($job->refresh()));
            self::assertFalse($service->payload($job)['can_retry']);
            self::assertSame(__('preview.voice_failed'),$service->payload($job)['failure_presentation']['message']);
            Http::assertNothingSent();
        } finally {
            if (is_file($path)) unlink($path);
        }
    }

    public function test_voice_save_publishes_only_finished_bytes_and_replaces_timing(): void
    {
        [$user,$url,$input] = $this->fixture('song');
        $this->actingAs($user)->post($url,$input);
        $job=GenerationJob::sole();
        $job->update(['status'=>'running','request_metadata'=>['voice_finish'=>true,'style'=>'voice_only']]);
        $job->clip->update(['ai_metadata'=>['reel_lyric_timing_v1'=>['signature'=>'old']]]);
        $output=(new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg','-v','error','-f','lavfi',
            '-i','anullsrc','-t','7','-f','mp3','pipe:1']))->mustRun()->getOutput();
        (new GenerateSongJob($job->id,['user_id'=>$user->id]))->saveVoice($job,$output,'sample',null);
        self::assertSame('done',$job->refresh()->status);
        $asset=MediaAsset::where('type','song_audio')->sole();
        self::assertTrue((bool)$asset->is_primary);
        self::assertSame(7,(int)$asset->duration_seconds);
        self::assertSame($output,Storage::disk($asset->storage_disk)->get($asset->storage_key));
        self::assertArrayNotHasKey('reel_lyric_timing_v1',$job->clip->ai_metadata ?? []);
        Http::assertNothingSent();
    }

    public function test_music_steps_follow_claim_and_word_preparation_without_elapsed_time_guesses(): void
    {
        [$user,$url,$input]=$this->fixture('song');
        $this->actingAs($user)->post($url,$input)->assertSessionHasNoErrors();
        $job=GenerationJob::sole();
        $service=app(GenerationProgressService::class);
        $job->created_at=now()->subMinutes(10);
        foreach (['queued'=>'waiting','preparing'=>'preparing','generating'=>'making','saving'=>'saving','done'=>'ready'] as $stage=>$key) {
            $job->status=match($stage){'queued'=>'pending','done'=>'done',default=>'running'};
            $job->progress_stage=$stage;
            $data=$service->payload($job);
            self::assertSame(__('preview.'.$key),$data['status_text']);
            $steps=array_column($data['steps'],'state','id');
            self::assertSame($stage==='queued',isset($steps['queued']));
            self::assertSame($stage==='done'?'done':'current',$steps[$stage]);
        }
        $job->status='running';
        $job->progress_stage='generating';
        $job->request_metadata=['studio_change'=>['action'=>'passage']];
        self::assertSame(['generating','saving','done'],array_column($service->payload($job)['steps'],'id'));
        $job->request_metadata=['studio_change'=>['action'=>'lines']];
        self::assertContains('preparing',array_column($service->payload($job)['steps'],'id'));
        $job->job_class=GenerateBedMusicJob::class;
        self::assertNotContains('preparing',array_column($service->payload($job)['steps'],'id'));
    }

    public function test_policy_owner_admin_stranger_and_guest_and_retry_denial(): void
    {
        [$owner,$url,$input] = $this->fixture('song');
        $this->actingAs($owner)->post($url, $input);
        $job = GenerationJob::firstOrFail();
        $this->get(route('progress.show', $job))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson(route('studio.job.status', $job))->assertOk()->assertJsonPath('progress_stage', 'queued')->assertJsonMissingPath('retry_request');
        $other = User::factory()->create(['is_active' => true]);
        $response = $this->actingAs($other)->get(route('progress.show', $job));
        $this->assertSame(403, $response->status(), (string) $response->headers->get('Location'));
        $this->getJson(route('studio.job.status', $job))->assertNotFound();
        $this->post(route('progress.retry', $job))->assertForbidden();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->get(route('progress.show', $job))->assertOk();
        $this->getJson(route('studio.job.status', $job))->assertOk();
        $this->post(route('progress.retry', $job))->assertForbidden();
        $this->actingAs($owner)->post(route('progress.retry', $job))->assertForbidden();
        auth()->logout();
        $this->get(route('progress.show', $job))->assertRedirect(route('login'));
    }

    public function test_timing_cohort_window_minimum_cache_and_elapsed_created_at(): void
    {
        // SQLite persists whole seconds. Keep the clock still across the cohort queries.
        $this->freezeSecond();
        [$user,$url,$input] = $this->fixture('song');
        $this->actingAs($user)->post($url, $input);
        $job = GenerationJob::firstOrFail();
        $job->forceFill(['request_metadata' => ['progress_kind' => 'song', 'mode' => 'dev_pro_180'], 'created_at' => now()->subSeconds(301), 'started_at' => now()])->save();
        $service = app(GenerationProgressService::class);
        $this->assertNull($service->typicalRange($job));
        $this->assertTrue($service->payload($job)['delayed']);
        for ($i = 1; $i <= 9; $i++) {
            $this->timingJob($job, $i * 10);
        }
        Cache::flush();
        $this->assertNull($service->typicalRange($job));
        $this->timingJob($job, 100);
        // Insufficient samples are cached too.
        $this->assertNull($service->typicalRange($job));
        Cache::flush();
        $range = $service->typicalRange($job);
        $this->assertSame(['p50' => 50, 'p75' => 80, 'samples' => 10], $range);
        $this->timingJob($job, 900, ['mode' => 'dev_pro_60']);
        $this->timingJob($job, 900, ['progress_kind' => 'song_regeneration']);
        $this->timingJob($job, 900, [], now()->subDays(31));
        $this->timingJob($job, 900, [], now()->addDay());
        Cache::flush();
        $this->assertSame($range, $service->typicalRange($job));
        $this->assertSame(301, $service->payload($job)['elapsed_seconds']);
        $job->created_at = now()->subSeconds(160);
        $this->assertFalse($service->payload($job)['delayed']);
        $job->created_at = now()->subSeconds(161);
        $this->assertTrue($service->payload($job)['delayed']);
        $job->request_metadata = [];
        $job->created_at = now()->subSeconds(300);
        $this->assertFalse($service->payload($job)['delayed']);
        $job->created_at = now()->subSeconds(301);
        $this->assertTrue($service->payload($job)['delayed']);
    }

    private function timingJob(GenerationJob $job, int $seconds, array $overrides = [], $completed = null): void
    {
        $completed ??= now()->subMinute();
        $copy = $job->replicate();
        $copy->status = 'done';
        $copy->completed_at = $completed;
        $copy->created_at = $completed->copy()->subSeconds($seconds);
        $copy->request_metadata = [...$job->request_metadata, ...$overrides];
        $copy->save();
    }

    public function test_failure_presentation_requires_actual_release_without_debit(): void
    {
        [$user,$url,$input] = $this->fixture('song');
        $this->actingAs($user)->post($url, $input);
        $job = GenerationJob::firstOrFail();
        app(GenerationTerminalService::class)->fail($job->id, 'terminal_provider_or_output_failure', null, GenerationFailureDiagnostics::fromResult(['finish_reason' => 'SAFETY'], 'safety', 1));
        $job->refresh();
        $service = app(GenerationProgressService::class);
        $this->assertSame('failed', $job->progress_stage);
        $this->assertTrue($service->released($job));
        $this->assertTrue($service->payload($job)['failure_presentation']['credits_released']);
        $this->assertSame(__('recovery.safety'), $service->payload($job)['failure_presentation']['message']);
        DB::table('credit_reservations')->where('generation_job_id', $job->id)->update(['status' => 'expired']);
        $this->assertFalse($service->released($job));
        DB::table('credit_reservations')->where('generation_job_id', $job->id)->update(['status' => 'released']);
        DB::table('credit_transactions')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'type' => 'debit', 'amount' => 1, 'reason' => 'synthetic', 'reference_id' => $job->id, 'created_at' => now()]);
        $this->assertFalse($service->released($job));
    }

    public function test_known_work_releases_once_and_offers_private_edit_and_writer_actions(): void
    {
        [$user, $url, $input] = $this->fixture('song');
        $this->actingAs($user)->post($url, $input);
        $job = GenerationJob::firstOrFail();
        $failure = GenerationFailureDiagnostics::fromResult(['provider_block_reason' => 'RECITATION'], 'No audio', 1, song: true);
        $terminal = app(GenerationTerminalService::class);
        self::assertTrue($terminal->fail($job->id, 'terminal_provider_or_output_failure', null, $failure));
        self::assertFalse($terminal->fail($job->id, 'duplicate', null, $failure));
        self::assertSame(200, $user->fresh()->credit_balance);
        $this->assertDatabaseHas('generation_jobs', ['id' => $job->id, 'error_message' => 'known_work', 'credits_charged' => 0]);
        $this->assertDatabaseMissing('credit_transactions', ['reference_id' => $job->id]);
        self::assertTrue(app(GenerationProgressService::class)->released($job->refresh()));
        $this->getJson(route('studio.job.status', $job))->assertOk()
            ->assertJsonPath('error_message', 'known_work')->assertJsonPath('failure_presentation.known_work', true)
            ->assertJsonPath('can_retry', false)->assertJsonMissingPath('retry_request');
        $this->get(route('progress.show', $job))->assertOk()->assertSee('Edit my words')->assertSee('Write lyrics for me')
            ->assertDontSee($input['lyrics']);
        $this->get(route('progress.edit', $job))->assertRedirect(route('create'))->assertSessionHasInput('lyrics', $input['lyrics']);
        $write = route('progress.edit', ['generationJob' => $job, 'mode' => 'write']);
        $this->get($write)->assertRedirect(route('create'))->assertSessionHasInput('lyrics', '')
            ->assertSessionHasInput('_writer_idea', __('known_work.idea', ['subject' => $input['title']]));
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->get($write)->assertForbidden();
        $this->get(route('admin.jobs.index'))->assertOk()->assertSee('Lyria refused the lyrics because they resemble a published work.');
        $this->get(route('admin.error-messages'))->assertOk()->assertSee('Known work refused');
        Http::assertNothingSent();
    }

    public function test_edit_prefill_is_private_and_full(): void
    {
        [$user,$url,$input] = $this->fixture('song');
        $this->withPaidOrder($user);
        $input += ['style' => 'folk', 'song_length' => 180, 'voice' => 'female', 'creative_direction' => 'Synthetic direction'];
        $this->actingAs($user)->post($url, $input);
        $job = GenerationJob::firstOrFail();
        app(GenerationTerminalService::class)->fail($job->id, 'queue_dispatch_failed');
        $this->get(route('progress.edit', $job))->assertRedirect(route('create'))->assertSessionHasInput('lyrics', $input['lyrics'])->assertSessionHasInput('song_length', 180)->assertSessionHasInput('_progress_step', 2);
        $prefill = $this->get(route('create'))->assertOk()->assertSee('data-prefill-mode="song"', false)->assertSee('Synthetic direction');
        if ($dir = getenv('SHRANG_BROWSER_EVIDENCE_DIR')) file_put_contents($dir.'/progress-edit-song.html', $prefill->getContent());
        Http::assertNothingSent();
    }

    #[DataProvider('actions')]
    public function test_browser_fixtures_and_job_scoped_result_urls(string $action): void
    {
        [$user,$url,$input] = $this->fixture($action);
        $this->actingAs($user)->post($url, $input);
        $job = GenerationJob::firstOrFail();
        $service = app(GenerationProgressService::class);
        $kind = $service->kind($job);
        $dir = getenv('SHRANG_BROWSER_EVIDENCE_DIR');
        foreach (['queued', 'generating', 'saving', 'delayed', 'done', 'failed'] as $stage) {
            $job->status = match ($stage) {
                'done' => 'done','failed' => 'failed','queued' => 'pending',default => 'running'
            };
            $job->progress_stage = $stage === 'delayed' ? 'generating' : $stage;
            $job->created_at = now()->subSeconds($stage === 'delayed' ? 301 : 12);
            $job->completed_at = in_array($stage, ['done', 'failed']) ? now() : null;
            $job->save();
            $response = $this->get(route('progress.show', $job))->assertOk();
            $response->assertSee('data-song-back', false);
            $ready = $job->clip->status === 'ready' || $stage === 'done';
            $response->assertSee('href="'.($ready ? route('studio.show', $job->clip) : route('dashboard')).'"', false)
                ->assertSee('<span>'.__($ready ? 'workspace.back' : 'workspace.songs').'</span></a>', false);
            $this->assertStringNotContainsString($input['lyrics'], $response->getContent());
            if ($dir) {
                if (! is_dir($dir)) {
                    mkdir($dir, 0700, true);
                }file_put_contents($dir.'/progress-'.$action.'-'.$stage.'.html', $response->getContent());
            }
        }
        $job->status = 'done';
        $job->completed_at = now();
        $job->save();
        $payload = $service->payload($job);
        $this->assertSame(route('studio.show', $job->clip_id).match ($kind) {
            'cover' => '#studio-cover','reel' => '#studio-reel-player',default => ''
        }, $payload['result_url']);
        $this->assertFalse($payload['delayed']);
        $this->assertFalse($payload['can_retry']);
    }

    public static function workerActions(): array
    {
        return [...self::actions(), ['song', 180]];
    }

    #[DataProvider('workerActions')]
    public function test_real_workers_expose_generating_saving_then_done(string $action, ?int $length = null): void
    {
        [$user,$url,$input,$class] = $this->fixture($action);
        if ($length !== null) {
            $input['song_length'] = $length;
            $this->assertFalse($user->hasPaidAccess());
        }
        $this->actingAs($user)->post($url, $input)->assertSessionHasNoErrors();
        $job = GenerationJob::firstOrFail();
        $observed = [$job->progress_stage];
        GenerationJob::updated(function ($updated) use ($job, &$observed) {
            if ($updated->id === $job->id && $updated->wasChanged('progress_stage')) {
                $observed[] = $updated->progress_stage;
            }
        });
        MediaAsset::creating(function ($asset) use ($job, &$observed) {
            if ($asset->generation_job_id === $job->id) {
                $observed[] = GenerationJob::findOrFail($job->id)->progress_stage;
                $this->assertSame('saving', end($observed));
            }
        });
        $audioPath = Storage::disk('media_private')->path('synthetic/audio');
        if (! is_dir(dirname($audioPath))) {
            mkdir(dirname($audioPath), 0700, true);
        }
        (new Process(['/usr/bin/ffmpeg', '-y', '-f', 'lavfi', '-i', 'sine=frequency=440:duration=1.2', '-codec:a', 'libmp3lame', $audioPath.'.mp3']))->mustRun();
        $bytes = file_get_contents($audioPath.'.mp3');
        file_put_contents($audioPath, $bytes);
        if (in_array($class, [GenerateSongJob::class, GenerateBedMusicJob::class], true)) {
            $this->mock(AIService::class)->shouldReceive($class === GenerateSongJob::class ? 'generateMusic' : 'generateBed')->once()->andReturnUsing(function () use ($job, $bytes) {
                $this->assertSame('generating', $job->fresh()->progress_stage);

                return ['status' => 'done', 'audio_data' => base64_encode($bytes)];
            });
        }
        if ($class === GenerateCoverImageJob::class) {
            (new Process(['/usr/bin/convert', '-size', '512x512', 'xc:orange', $audioPath.'.png']))->mustRun();
            $png = file_get_contents($audioPath.'.png');
            $mock = $this->mock(GeminiProvider::class);
            $mock->shouldReceive('describePoemTheme')->once()->andReturn('Synthetic scene');
            $mock->shouldReceive('generateCover')->once()->andReturnUsing(function () use ($job, $png) {
                $this->assertSame('generating', $job->fresh()->progress_stage);

                return ['status' => 'done', 'image_data' => base64_encode($png), 'mime_type' => 'image/png'];
            });
        }
        $worker = Bus::dispatched($class)->first();
        $this->assertNotNull($worker);
        app()->call([$worker, 'handle']);
        $expected = $class === GenerateSongJob::class ? ['queued','preparing','generating','saving','done'] : ['queued','generating','saving','done'];
        $this->assertSame($expected, array_values(array_unique($observed)));
        $this->assertSame('done', $job->fresh()->status);
        $this->assertSame('committed', DB::table('credit_reservations')->where('generation_job_id', $job->id)->value('status'));
        $this->assertDatabaseCount('credit_transactions', 1);
        Http::assertNothingSent();
    }

    public function test_recovery_uses_spendable_credits_and_duration_review_does_not_submit(): void
    {
        [$user, $url, $input] = $this->fixture('song');
        $input['song_length'] = 60;
        $this->actingAs($user)->post($url, $input)->assertSessionHasNoErrors();
        $job = GenerationJob::sole();
        app(GenerationTerminalService::class)->fail($job->id, 'provider_unavailable');
        $job->refresh();
        $status = fn () => app(GenerationProgressService::class)->payload($job);
        $user->forceFill(['credit_balance'=>14])->save();
        $this->assertTrue($status()['can_retry']);
        $user->forceFill(['credit_balance'=>4])->save();
        $this->assertFalse($status()['can_retry']);
        $this->assertStringContainsString('4', $status()['failure_presentation']['recovery']['short']);
        $this->assertSame('', $status()['failure_presentation']['recovery']['alternatives']);
        $user->forceFill(['credit_balance'=>6])->save();
        $this->assertStringContainsString('30', $status()['failure_presentation']['recovery']['alternatives']);
        $this->get(route('progress.edit', ['generationJob'=>$job, 'mode'=>'duration']))
            ->assertSessionHasInput('_progress_step', 5)->assertSessionHasInput('song_length', 60)
            ->assertSessionHasInput('lyrics', $input['lyrics']);
        $user->forceFill(['credit_balance'=>14])->save();
        $job->request_metadata = ['requested_duration' => 60];
        foreach (['timeout'=>'clips', 'unknown_failure'=>'clips', 'provider_500'=>'clips', 'HTTP 503'=>'clips',
            'prohibited_content'=>'review', 'validation_failure'=>'settings', 'provider_blocked_other'=>'review'] as $reason=>$action) {
            $job->error_message = $reason;
            $job->provider_response = $reason === 'HTTP 503' ? ['http_status'=>503] : [];
            $this->assertSame($action, $status()['failure_presentation']['recovery']['action'], $reason);
            $this->assertFalse($status()['can_retry']);
        }
        $job->credits_charged = 8;
        $this->assertSame('', $status()['failure_presentation']['credits_message']);
        $this->assertDatabaseCount('generation_jobs', 1);
        $this->assertDatabaseCount('credit_transactions', 0);
        Bus::assertDispatchedTimes(GenerateSongJob::class, 1);
        Http::assertNothingSent();
    }

    public function test_edited_recovery_is_scoped_to_the_owner_and_new_submission(): void
    {
        [$user,$url,$input] = $this->fixture('song');
        $input['language'] = 'ps';
        $input['voice'] = 'female';
        $input['lyrics'] = 'د باران څاڅکي د باران څاڅکي';
        $this->actingAs($user)->post($url, $input)->assertSessionHasNoErrors();
        $job = GenerationJob::sole();
        app(GenerationTerminalService::class)->fail($job->id, 'timeout');
        $this->get(route('progress.edit', $job))->assertSessionHasInput('_studio_reuse', true)
            ->assertSessionHasInput('lyrics', $input['lyrics'])->assertSessionHasInput('voice', 'female');
        $input['submission_token'] = session()->getOldInput('submission_token');
        $this->assertNotEmpty($input['submission_token']);
        $this->post($url, $input)->assertSessionHasNoErrors();
        $this->post($url, $input);
        $this->assertSame($job->id, GenerationJob::where('id','!=',$job->id)->sole()->request_metadata['recovery_of']);
        $this->assertDatabaseCount('generation_jobs', 2);
        $this->assertDatabaseCount('credit_transactions', 0);
        $this->actingAs(User::factory()->create(['credit_balance'=>200,'is_active'=>true]))
            ->get(route('progress.edit',$job))->assertForbidden();
    }

    public function test_retry_revalidates_current_limits_before_any_new_reservation(): void
    {
        [$user,$url,$input] = $this->fixture('song');
        $this->actingAs($user)->post($url, $input);
        $job = GenerationJob::firstOrFail();
        app(GenerationTerminalService::class)->fail($job->id, 'queue_dispatch_failed');
        DB::table('admin_settings')->insert(['key' => 'lyrics_max_chars', 'value' => '10', 'cast' => 'int']);
        Cache::flush();
        $this->post(route('progress.retry', $job))->assertRedirect(route('create'))->assertSessionHasErrors('lyrics')->assertSessionHasInput('lyrics', $input['lyrics']);
        $this->assertDatabaseCount('generation_jobs', 1);
        $this->assertDatabaseCount('credit_reservations', 1);
        Bus::assertDispatchedTimes(GenerateSongJob::class, 1);
    }

    #[DataProvider('actions')]
    public function test_failed_callback_records_real_stage_and_terminal_stage_cannot_regress(string $action): void
    {
        [$user,$url,$input,$class] = $this->fixture($action);
        $this->actingAs($user)->post($url, $input);
        $job = GenerationJob::firstOrFail();
        AccountWriteGuard::startGeneration($job->id);
        AccountWriteGuard::progress($job->id, 'saving');
        AccountWriteGuard::progress($job->id, 'queued');
        Bus::dispatched($class)->first()->failed(new \RuntimeException('Synthetic exhausted worker'));
        $job->refresh();
        $this->assertSame('failed', $job->progress_stage);
        $this->assertSame('saving', $job->request_metadata['failed_progress_stage']);
        $this->assertTrue(app(GenerationProgressService::class)->released($job));
        AccountWriteGuard::progress($job->id, 'saving');
        $this->assertSame('failed', $job->fresh()->progress_stage);
    }

    public function test_cover_edit_restores_only_the_artist_description(): void
    {
        [$user,$url,$input] = $this->fixture('cover');
        $input += ['style'=>'watercolor','mood'=>'calm','visual_direction'=>'Synthetic clouds','text_on_cover'=>'none'];
        $this->actingAs($user)->post($url,$input);
        $job=GenerationJob::firstOrFail();
        app(GenerationTerminalService::class)->fail($job->id,'queue_dispatch_failed');
        $this->get(route('progress.edit',$job))->assertRedirect(route('studio.show',$job->clip_id).'#studio-cover')->assertSessionHas('progress_cover.visual_direction','Synthetic clouds');
        $this->get(route('studio.show',$job->clip_id))->assertOk()->assertDontSee('name="style" value="watercolor"',false)->assertDontSee('name="mood" value="calm"',false)->assertSee('value="Synthetic clouds"',false);
    }

    public function test_new_voice_values_are_validated_against_the_setting(): void
    {
        [$user,$url,$input] = $this->fixture('song');
        $this->actingAs($user)->post($url, [...$input, 'voice' => 'choir'])->assertSessionHasErrors('voice');
        app(\App\Services\AdminSettingsService::class)->set('new_voice_choices', 'on', $user->id);
        foreach (['invented', 'deep_male', 'warm_male', 'soft_female', 'strong_female'] as $rejected) {
            $this->post($url, [...$input, 'voice' => $rejected])->assertSessionHasErrors('voice');
        }
        $this->post($url, [...$input, 'voice' => 'choir'])->assertSessionHasNoErrors()->assertRedirect();
        Bus::assertDispatched(GenerateSongJob::class, fn ($job) => $this->jobVoice($job) === 'choir');
        self::assertSame('choir', GenerationJob::where('job_class', GenerateSongJob::class)->sole()->retry_request['input']['voice']);
    }

    public function test_regeneration_keeps_new_and_legacy_clip_voices(): void
    {
        foreach (['male' => 'male', 'female' => 'female', 'deep_male' => 'male', 'warm_male' => 'male', 'soft_female' => 'female', 'strong_female' => 'female', 'duet' => 'duet', 'choir' => 'choir'] as $recorded => $expected) {
            [$user,$url,$input] = $this->fixture('song-regeneration');
            app(\App\Services\AdminSettingsService::class)->set('new_voice_choices', $recorded === 'duet' ? 'off' : 'on', $user->id);
            $clip = Clip::query()->where('user_id',$user->id)->sole();
            $previous = GenerationJob::create(['user_id'=>$user->id, 'clip_id'=>$clip->id, 'job_class'=>GenerateSongJob::class,
                'status'=>'done', 'request_metadata'=>['voice'=>$recorded]]);
            $clip->mediaAssets()->where('type','song_audio')->update(['generation_job_id'=>$previous->id]);
            $this->actingAs($user)->get(route('studio.show',$clip))->assertOk()->assertSee('<option value="'.$expected.'" selected', false);
            $this->post($url,$input)->assertSessionHasNoErrors()->assertRedirect();
            Bus::assertDispatched(GenerateSongJob::class, fn ($job) => $this->jobVoice($job) === $expected);
            self::assertSame($expected, GenerationJob::where('request_metadata->version_source',$clip->id)->where('clip_id','!=',$clip->id)->where('status','pending')->where('job_class',GenerateSongJob::class)->sole()->retry_request['input']['voice']);
        }
    }

    private function jobVoice(GenerateSongJob $job): string
    {
        return (new \ReflectionProperty(GenerateSongJob::class, 'params'))->getValue($job)['voice'];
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
        MediaAsset::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'type' => $action === 'bed-regeneration' ? 'bed_audio' : 'song_audio', 'storage_disk' => 'media_private', 'storage_key' => 'synthetic/audio', 'duration_seconds'=>60, 'is_primary' => true, 'lifecycle_status' => 'ready']);
        if ($action === 'reel') {
            app(\App\Services\AdminSettingsService::class)->set('reel_vinyl_spin_enabled', true);
        }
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
