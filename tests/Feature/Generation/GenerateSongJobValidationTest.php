<?php

namespace Tests\Feature\Generation;

use App\Jobs\GenerateSongJob;
use App\Services\AdminSettingsService;
use App\Services\AI\AIService;
use App\Services\AI\AIUsageTracker;
use App\Services\AudioValidationService;
use App\Services\CreditService;
use App\Services\PromptService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class GenerateSongJobValidationTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::dropAllTables();
        Schema::create('users', fn (Blueprint $t) => [$t->uuid('id')->primary(), $t->integer('credit_balance'), $t->timestamps()]);
        Schema::create('clips', fn (Blueprint $t) => [$t->uuid('id')->primary(), $t->uuid('user_id'), $t->text('lyrics_input')->nullable(), $t->string('status'), $t->timestamps()]);
        Schema::create('generation_jobs', function (Blueprint $t): void {
            $t->uuid('parent_generation_job_id')->nullable();
            $t->timestamp('audio_saved_at')->nullable();
            $t->unsignedInteger('cover_sequence')->nullable();
            $t->string('progress_stage')->nullable();
            $t->text('retry_request')->nullable();
            $t->uuid('id')->primary();
            $t->uuid('user_id');
            $t->uuid('clip_id');
            $t->string('job_class');
            $t->string('ai_provider')->nullable();
            $t->string('status');
            $t->integer('progress_pct')->default(0);
            $t->string('progress_message')->nullable();
            $t->integer('credits_reserved')->default(0);
            $t->integer('credits_charged')->nullable();
            $t->string('provider_job_id')->nullable();
            $t->json('provider_response')->nullable();
            $t->json('request_metadata')->nullable();
            $t->text('error_message')->nullable();
            $t->integer('attempts')->default(0);
            $t->timestamp('started_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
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
            $t->integer('width')->nullable();
            $t->integer('height')->nullable();
            $t->boolean('is_primary');
            $t->boolean('is_temp');
            $t->string('lifecycle_status')->default('ready');
            $t->text('deletion_error')->nullable();
            $t->json('metadata')->nullable();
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
        Schema::create('ai_usage_logs', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('user_id')->nullable();
            $t->uuid('generation_job_id')->nullable();
            $t->string('provider');
            $t->string('capability');
            $t->string('model')->nullable();
            $t->string('finish_reason')->nullable();
            $t->integer('thinking_tokens')->nullable();
            $t->integer('attempt_number')->nullable();
            $t->integer('prompt_tokens')->nullable();
            $t->integer('output_tokens')->nullable();
            $t->integer('duration_seconds')->nullable();
            $t->decimal('provider_cost_usd', 10, 6)->nullable();
            $t->integer('latency_ms')->nullable();
            $t->string('status');
            $t->string('error_code')->nullable();
            $t->timestamp('created_at');
        });
        $this->useIsolatedMediaDisks();
    }

    public function test_usage_tracker_persists_required_created_at_timestamp(): void
    {
        (new AIUsageTracker)->track([
            'provider' => 'fake',
            'capability' => 'song',
            'status' => 'success',
        ]);

        self::assertSame(1, DB::table('ai_usage_logs')->count());
        self::assertNotNull(DB::table('ai_usage_logs')->value('created_at'));
    }

    #[DataProvider('invalidAudio')]
    public function test_invalid_audio_never_succeeds_or_debits_and_releases_reservation(string $audio, string $language = 'en'): void
    {
        $userId = (string) Str::uuid();
        $clipId = (string) Str::uuid();
        $jobId = (string) Str::uuid();
        $now = now();
        DB::table('users')->insert(['id' => $userId, 'credit_balance' => 100, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('clips')->insert(['id' => $clipId, 'user_id' => $userId, 'lyrics_input' => "untouched\nlyrics", 'status' => 'processing', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('generation_jobs')->insert(['id' => $jobId, 'user_id' => $userId, 'clip_id' => $clipId, 'job_class' => GenerateSongJob::class, 'status' => 'pending', 'credits_reserved' => 17, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('credit_reservations')->insert(['id' => (string) Str::uuid(), 'user_id' => $userId, 'generation_job_id' => $jobId, 'amount' => 17, 'status' => 'held', 'expires_at' => now()->addHour(), 'created_at' => $now, 'updated_at' => $now]);
        $expected = "untouched\nlyrics";
        $ai = $this->mock(AIService::class);
        $ai->shouldReceive('generateMusic')->once()->with(Mockery::on(function (array $params) use ($expected): bool {
            self::assertSame($expected, $params['lyrics']);

            return true;
        }))->andReturn(['status' => 'done', 'audio_data' => $audio]);
        $prompt = $this->mock(PromptService::class);
        $prompt->shouldReceive('buildSongPrompt')->once()->andReturn('synthetic');
        $credit = new CreditService($this->songSettings());
        (new GenerateSongJob($jobId, ['user_id' => $userId, 'lyrics' => "untouched\nlyrics", 'language' => $language]))->handle($ai, $prompt, $credit, new AudioValidationService);
        self::assertSame('failed', DB::table('generation_jobs')->where('id', $jobId)->value('status'));
        self::assertSame('failed', DB::table('clips')->where('id', $clipId)->value('status'));
        self::assertSame("untouched\nlyrics", DB::table('clips')->where('id', $clipId)->value('lyrics_input'));
        self::assertSame(0, DB::table('media_assets')->count());
        self::assertSame(0, DB::table('credit_transactions')->count());
        self::assertSame('released', DB::table('credit_reservations')->where('generation_job_id', $jobId)->value('status'));
        self::assertSame(100, DB::table('users')->where('id', $userId)->value('credit_balance'));
        $metadata = json_decode((string) DB::table('generation_jobs')->where('id', $jobId)->value('request_metadata'), true);
        self::assertSame($language, $metadata['language']);
        self::assertSame('', $metadata['style']);
        self::assertSame('no_preference', $metadata['voice']);
        self::assertSame('', $metadata['creative_direction']);
        self::assertSame($language === 'ps' ? 'lyria-3-clip-preview' : 'lyria-3-pro-preview', $metadata['effective_model']);
        self::assertSame($language === 'ps' ? 'dev_clip_30' : 'dev_pro_60', $metadata['mode']);
        self::assertSame($language === 'ps' ? 30 : 60, $metadata['requested_duration']);
        self::assertSame(1, $metadata['attempt']);
        Storage::disk('public')->assertMissing("audio/{$jobId}.mp3");
    }

    public function test_strip_harakat_at_render_boundary_preserves_all_timing_and_source_text(): void
    {
        $word = "ک".implode('', array_map(mb_chr(...), [...range(0x064B, 0x065F), 0x0670]))."ور";
        $design = ['title' => $word, 'cues' => [['start' => 0.25, 'end' => 1.75,
            'words' => [['text' => $word, 'start' => 0.25, 'end' => 1.75]]]]];
        $expected = $design;
        $expected['title'] = $expected['cues'][0]['words'][0]['text'] = 'کور';
        self::assertSame($expected, \App\Services\Reels\LyricWaveRenderer::displayText($design));
        self::assertSame($word, $design['cues'][0]['words'][0]['text']);
    }

    #[DataProvider('songModes')]
    public function test_pashto_lyrics_pass_through_song_job_without_changes(string $mode): void
    {
        $settings = $this->songSettings();
        $original = " كَور  تېږه،څه\u{200C}\r\n\r\nځى  ";
        $user = (string) Str::uuid();
        $clip = (string) Str::uuid();
        $job = (string) Str::uuid();
        DB::table('users')->insert(['id' => $user, 'credit_balance' => 100]);
        DB::table('clips')->insert(['id' => $clip, 'user_id' => $user, 'lyrics_input' => $original, 'status' => 'processing']);
        DB::table('generation_jobs')->insert(['id' => $job, 'user_id' => $user, 'clip_id' => $clip, 'job_class' => GenerateSongJob::class, 'status' => 'pending']);
        config(['analytics.posthog_token' => null]);
        Http::preventStrayRequests();
        Http::fake();
        $ai = $this->mock(AIService::class);
        $ai->shouldReceive('generateMusic')->once()->with(Mockery::on(function (array $params) use ($original, $mode) {
            self::assertSame($original, $params['lyrics']);
            self::assertSame($mode, $params['generation_mode']);
            self::assertStringContainsString("Lyrics:\n{$original}\nSing the lyrics exactly as written.", $params['prompt']);

            return true;
        }))->andReturn(['status' => 'done', 'audio_data' => 'invalid', 'lyrics' => 'Synthetic returned text']);
        (new GenerateSongJob($job, ['user_id' => $user, 'lyrics' => $original, 'language' => 'ps', 'generation_mode' => $mode]))
            ->handle($ai, new PromptService($settings), new CreditService($settings), new AudioValidationService);
        self::assertSame($original, DB::table('clips')->where('id', $clip)->value('lyrics_input'));
        self::assertSame(['Synthetic returned text'], \App\Models\GenerationJob::findOrFail($job)->request_metadata['provider_lyrics_text']);
        Http::assertNothingSent();
    }

    public static function songModes(): array
    {
        return [['dev_clip_30']];
    }

    #[DataProvider('longSongModes')]
    public function test_long_pashto_song_sends_prepared_text_but_keeps_original(string $mode, string $tag): void
    {
        $settings = $this->songSettings();
        config(['ai.pashto.openai_key' => 'fake', 'analytics.posthog_token' => null]);
        $original = "  ږه،شپه~~ ";
        Http::preventStrayRequests();
        Http::fake(['https://api.openai.com/*' => Http::response(['output' => [['content' => [
            ['text' => json_encode(['marked_lyrics' => 'ږَه، شَپَه'])],
        ]]]])]);
        $user = (string) Str::uuid();
        $clip = (string) Str::uuid();
        $job = (string) Str::uuid();
        DB::table('users')->insert(['id' => $user, 'credit_balance' => 100]);
        DB::table('clips')->insert(['id' => $clip, 'user_id' => $user, 'lyrics_input' => $original, 'status' => 'processing']);
        DB::table('generation_jobs')->insert(['id' => $job, 'user_id' => $user, 'clip_id' => $clip, 'job_class' => GenerateSongJob::class, 'status' => 'pending']);
        $ai = $this->mock(AIService::class);
        $ai->shouldReceive('generateMusic')->once()->with(Mockery::on(function ($params) use ($tag) {
            self::assertTrue($params['pashto_singing']);
            self::assertStringContainsString("Lyrics:\n".$tag, $params['prompt']);
            self::assertStringContainsString('ګَه، شَپَه', $params['lyrics']);

            return true;
        }))->andReturn(['status' => 'done', 'audio_data' => 'invalid', 'lyrics' => 'Synthetic returned text']);
        (new GenerateSongJob($job, ['user_id' => $user, 'lyrics' => $original, 'language' => 'ps', 'generation_mode' => $mode]))
            ->handle($ai, new PromptService($settings), new CreditService($settings), new AudioValidationService);
        $meta = \App\Models\GenerationJob::findOrFail($job)->request_metadata;
        self::assertSame('lyria-3.5', $meta['effective_model']);
        self::assertSame($original, $meta['pashto_singing']['original']);
        self::assertSame('openai', $meta['pashto_singing']['marking']['chunks'][0]['provider']);
        self::assertSame(['Synthetic returned text'], $meta['provider_lyrics_text']);
        self::assertSame($original, DB::table('clips')->where('id', $clip)->value('lyrics_input'));
        Http::assertSentCount(1);
    }

    public static function longSongModes(): array
    {
        return [['dev_pro_60', '[Verse]'], ['dev_pro_180', '[Intro]']];
    }

    private function songSettings(): AdminSettingsService
    {
        $settings = $this->mock(AdminSettingsService::class);
        $settings->shouldReceive('get')->with('lyria_song_mode')->andReturn('dev_pro_60');

        return $settings;
    }

    public static function invalidAudio(): array
    {
        return ['empty' => [''], 'malformed' => ['%%%'], 'non-audio garbage' => [base64_encode(str_repeat('x', 2000))], 'Pashto' => ['', 'ps']];
    }
}
