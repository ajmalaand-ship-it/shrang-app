<?php

namespace Tests\Feature\Generation;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Services\AdminSettingsService;
use App\Services\AI\AIService;
use App\Services\AudioValidationService;
use App\Services\CreditService;
use App\Services\GenerationTerminalService;
use App\Services\PromptService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class GenerationLifecyclePreventionTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite', config('database.default'));
        Schema::dropAllTables();
        Schema::create('users', fn (Blueprint $t) => [$t->uuid('id')->primary(), $t->integer('credit_balance'), $t->timestamps()]);
        (require database_path('migrations/2026_12_14_010000_create_music_lab_songs_table.php'))->up();
        Schema::create('clips', fn (Blueprint $t) => [$t->uuid('id')->primary(), $t->uuid('user_id'), $t->string('status'), $t->timestamps()]);
        Schema::create('generation_jobs', function (Blueprint $t): void {
            $t->uuid('parent_generation_job_id')->nullable();
            $t->timestamp('audio_saved_at')->nullable();
            $t->unsignedInteger('cover_sequence')->nullable();
            $t->string('progress_stage')->nullable();
            $t->text('retry_request')->nullable();
            $t->uuid('id')->primary();
            $t->uuid('user_id');
            $t->uuid('clip_id')->nullable();
            $t->string('job_class');
            $t->string('ai_provider')->nullable();
            $t->string('status');
            $t->integer('progress_pct')->default(0);
            $t->integer('credits_reserved')->default(0);
            $t->integer('credits_charged')->nullable();
            $t->integer('attempts')->default(0);
            $t->timestamp('started_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->text('error_message')->nullable();
            $t->json('provider_response')->nullable();
            $t->json('request_metadata')->nullable();
            $t->timestamps();
        });
        Schema::create('credit_reservations', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('user_id');
            $t->uuid('generation_job_id');
            $t->integer('amount');
            $t->string('status');
            $t->timestamp('expires_at');
            $t->timestamp('committed_at')->nullable();
            $t->timestamp('released_at')->nullable();
            $t->timestamps();
        });
        Schema::create('credit_transactions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('user_id');
            $t->string('type');
            $t->integer('amount');
            $t->string('reason');
            $t->uuid('reference_id')->nullable();
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('media_assets', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('clip_id');
            $t->uuid('user_id');
            $t->uuid('generation_job_id')->nullable();
            $t->string('type');
            $t->string('storage_disk');
            $t->string('storage_key');
            $t->string('cdn_url')->nullable();
            $t->string('mime_type')->nullable();
            $t->bigInteger('file_size_bytes');
            $t->string('checksum_sha256', 64)->nullable();
            $t->integer('duration_seconds')->nullable();
            $t->boolean('is_primary');
            $t->boolean('is_temp');
            $t->string('lifecycle_status')->default('ready');
            $t->text('deletion_error')->nullable();
            $t->timestamps();
        });
        $this->useIsolatedMediaDisks();
    }

    public function test_reclaimed_song_cannot_start_twice_or_return_a_hold_twice(): void
    {
        [$id] = $this->fixture(GenerateSongJob::class, 'processing', true);
        self::assertNotNull(\App\Services\AccountWriteGuard::startGeneration($id));
        self::assertNull(\App\Services\AccountWriteGuard::startGeneration($id));
        self::assertSame(1, DB::table('generation_jobs')->where('id',$id)->value('attempts'));
        $worker = new GenerateSongJob($id, []);
        $worker->failed(new RuntimeException('interrupted'));
        $worker->failed(new RuntimeException('duplicate notification'));
        self::assertSame(1, DB::table('credit_reservations')->where('status','released')->count());
        self::assertNull(\App\Services\AccountWriteGuard::startGeneration($id));
    }

    public function test_terminal_failure_is_idempotent_releases_once_and_only_fails_processing_clips(): void
    {
        [$song, $songClip] = $this->fixture(GenerateSongJob::class, 'processing', true);
        [$bed, $bedClip] = $this->fixture(GenerateBedMusicJob::class, 'ready', true);
        [$reel, $reelClip] = $this->fixture(GenerateReelJob::class, 'draft', false);
        $service = app(GenerationTerminalService::class);

        foreach ([$song, $bed, $reel] as $id) {
            self::assertTrue($service->fail($id, 'queue_failed'));
            self::assertFalse($service->fail($id, 'queue_failed'));
        }

        self::assertSame('failed', DB::table('clips')->where('id', $songClip)->value('status'));
        self::assertSame('ready', DB::table('clips')->where('id', $bedClip)->value('status'));
        self::assertSame('draft', DB::table('clips')->where('id', $reelClip)->value('status'));
        self::assertSame(2, DB::table('credit_reservations')->where('status', 'released')->count());
        self::assertSame(0, DB::table('credit_transactions')->count());
    }

    public function test_queue_failure_callbacks_terminalize_all_three_job_types(): void
    {
        [$song] = $this->fixture(GenerateSongJob::class, 'processing', true);
        [$bed] = $this->fixture(GenerateBedMusicJob::class, 'processing', true);
        [$reel] = $this->fixture(GenerateReelJob::class, 'ready', false);

        (new GenerateSongJob($song, []))->failed(new RuntimeException('synthetic'));
        (new GenerateBedMusicJob($bed, []))->failed(new RuntimeException('synthetic'));
        (new GenerateReelJob((string) Str::uuid(), $reel, []))->failed(new RuntimeException('synthetic'));

        self::assertSame(3, DB::table('generation_jobs')->where('status', 'failed')->count());
        self::assertSame(2, DB::table('clips')->where('status', 'failed')->count());
        self::assertSame(1, DB::table('clips')->where('status', 'ready')->count());
    }

    public function test_bed_music_cannot_succeed_or_charge_without_durable_audio(): void
    {
        [$job, $clip] = $this->fixture(GenerateBedMusicJob::class, 'processing', true);
        $ai = $this->mock(AIService::class);
        $ai->shouldReceive('generateBed')->once()->andReturn(['status' => 'done']);
        $prompt = $this->mock(PromptService::class);
        $prompt->shouldReceive('buildBedPrompt')->once()->andReturn('synthetic');

        $settings = $this->mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->with('lyria_bed_mode')->andReturn('dev_pro_180');
        (new GenerateBedMusicJob($job, ['user_id' => DB::table('generation_jobs')->where('id', $job)->value('user_id')]))
            ->handle($ai, $prompt, new CreditService($settings), new AudioValidationService);

        self::assertSame('failed', DB::table('generation_jobs')->where('id', $job)->value('status'));
        self::assertSame('failed', DB::table('clips')->where('id', $clip)->value('status'));
        self::assertNull(DB::table('generation_jobs')->where('id', $job)->value('credits_charged'));
        self::assertSame(0, DB::table('media_assets')->count());
        self::assertSame(0, DB::table('credit_transactions')->count());
        $metadata = json_decode((string) DB::table('generation_jobs')->where('id', $job)->value('request_metadata'), true);
        self::assertSame('en', $metadata['language']);
        self::assertSame('no_preference', $metadata['voice']);
        self::assertSame('lyria-3-pro-preview', $metadata['effective_model']);
        self::assertSame('dev_pro_180', $metadata['mode']);
        self::assertSame(180, $metadata['requested_duration']);
        self::assertSame(1, $metadata['attempt']);
    }

    public function test_background_music_retries_only_confirmed_capacity_refusals(): void
    {
        foreach ([429, 503] as $status) {
            [$job] = $this->fixture(GenerateBedMusicJob::class, 'processing', true);
            $ai = $this->mock(AIService::class);
            $ai->shouldReceive('generateBed')->once()->andReturn(['status'=>'error','http_status'=>$status,'error'=>'synthetic']);
            $prompt = $this->mock(PromptService::class);
            $prompt->shouldReceive('buildBedPrompt')->once()->andReturn('synthetic');
            $settings = $this->mock(AdminSettingsService::class);
            $settings->shouldReceive('get')->with('lyria_bed_mode')->andReturn('dev_pro_180');
            $instance = new GenerateBedMusicJob($job, ['user_id'=>DB::table('generation_jobs')->where('id',$job)->value('user_id')]);
            $instance->withFakeQueueInteractions();
            $instance->handle($ai, $prompt, new CreditService($settings), new AudioValidationService);
            if ($status === 429) {
                $instance->assertReleased(15);
            } else {
                $instance->assertNotReleased();
            }
            self::assertSame($status === 429 ? 'held' : 'released', DB::table('credit_reservations')->where('generation_job_id',$job)->value('status'));
        }
        self::assertSame(0, DB::table('credit_transactions')->count());
    }

    public function test_retryable_provider_failure_stays_active_until_final_queue_failure(): void
    {
        [$job, $clip] = $this->fixture(GenerateSongJob::class, 'processing', true);
        $ai = $this->mock(AIService::class);
        $ai->shouldReceive('generateMusic')->once()->andReturn(['status' => 'error', 'http_status' => 429, 'error' => 'synthetic']);
        $prompt = $this->mock(PromptService::class);
        $prompt->shouldReceive('buildSongPrompt')->once()->andReturn('synthetic');
        $instance = new GenerateSongJob($job, ['user_id' => DB::table('generation_jobs')->where('id', $job)->value('user_id')]);
        $settings = $this->mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->with('lyria_song_mode')->andReturn('dev_pro_60');
        $settings->shouldReceive('get')->with(\App\Services\SongControls::KEY, [])->andReturn([]);
        $settings->shouldReceive("get")->with(\App\Services\StudioAccess::ALL, false)->andReturn(false);

        $settings->shouldReceive('lyricWordLimits')->andReturn(AdminSettingsService::DEFAULT_LYRIC_WORD_LIMITS);
        $instance->withFakeQueueInteractions();
        $instance->handle($ai, $prompt, new CreditService($settings), new AudioValidationService);
        $instance->assertReleased(15);
        self::assertSame('running', DB::table('generation_jobs')->where('id', $job)->value('status'));
        self::assertSame('processing', DB::table('clips')->where('id', $clip)->value('status'));
        self::assertSame('held', DB::table('credit_reservations')->where('generation_job_id', $job)->value('status'));

        $instance->failed(new RuntimeException('attempts exhausted'));
        self::assertSame('failed', DB::table('generation_jobs')->where('id', $job)->value('status'));
        self::assertSame('released', DB::table('credit_reservations')->where('generation_job_id', $job)->value('status'));
    }

    public function test_ambiguous_503_does_not_repeat_generation(): void
    {
        [$job, $clip] = $this->fixture(GenerateSongJob::class, 'processing', true);
        $ai = $this->mock(AIService::class);
        $ai->shouldReceive('generateMusic')->once()->andReturn(['status' => 'error', 'http_status' => 503, 'error' => 'synthetic']);
        $prompt = $this->mock(PromptService::class);
        $prompt->shouldReceive('buildSongPrompt')->once()->andReturn('synthetic');
        $instance = new GenerateSongJob($job, ['user_id' => DB::table('generation_jobs')->where('id', $job)->value('user_id')]);
        $settings = $this->mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->with('lyria_song_mode')->andReturn('dev_pro_60');
        $settings->shouldReceive('get')->with(\App\Services\SongControls::KEY, [])->andReturn([]);
        $settings->shouldReceive("get")->with(\App\Services\StudioAccess::ALL, false)->andReturn(false);

        $settings->shouldReceive('lyricWordLimits')->andReturn(AdminSettingsService::DEFAULT_LYRIC_WORD_LIMITS);
        $instance->withFakeQueueInteractions();
        $instance->handle($ai, $prompt, new CreditService($settings), new AudioValidationService);
        $instance->assertNotReleased();
        self::assertSame('failed', DB::table('generation_jobs')->where('id', $job)->value('status'));
        self::assertSame('released', DB::table('credit_reservations')->where('generation_job_id', $job)->value('status'));
        $instance->failed(new RuntimeException('attempts exhausted'));
        self::assertSame('failed', DB::table('generation_jobs')->where('id', $job)->value('status'));
        self::assertSame('released', DB::table('credit_reservations')->where('generation_job_id', $job)->value('status'));
    }

    private function fixture(string $jobClass, string $clipStatus, bool $reserve): array
    {
        $user = (string) Str::uuid();
        $clip = (string) Str::uuid();
        $job = (string) Str::uuid();
        $now = now();
        DB::table('users')->insert(['id' => $user, 'credit_balance' => 100, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('clips')->insert(['id' => $clip, 'user_id' => $user, 'status' => $clipStatus, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('generation_jobs')->insert(['id' => $job, 'user_id' => $user, 'clip_id' => $clip, 'job_class' => $jobClass, 'ai_provider' => str_contains($jobClass, 'Reel') ? 'ffmpeg' : 'lyria', 'status' => 'pending', 'credits_reserved' => $reserve ? 10 : 0, 'created_at' => $now, 'updated_at' => $now]);
        if ($reserve) {
            DB::table('credit_reservations')->insert(['id' => (string) Str::uuid(), 'user_id' => $user, 'generation_job_id' => $job, 'amount' => 10, 'status' => 'held', 'expires_at' => now()->addHour(), 'created_at' => $now, 'updated_at' => $now]);
        }

        return [$job, $clip];
    }
}
