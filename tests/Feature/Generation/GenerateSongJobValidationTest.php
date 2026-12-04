<?php

namespace Tests\Feature\Generation;

use App\Jobs\GenerateSongJob;
use App\Services\AdminSettingsService;
use App\Services\AI\AIService;
use App\Services\AI\AIUsageTracker;
use App\Services\AudioValidationService;
use App\Services\CreditService;
use App\Services\PashtoTextNormalizer;
use App\Services\PromptService;
use App\Services\PronunciationService;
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
    public function test_invalid_audio_never_succeeds_or_debits_and_releases_reservation(string $audio, string $language = 'en', string $mode = 'original', ?string $singing = null): void
    {
        $userId = (string) Str::uuid();
        $clipId = (string) Str::uuid();
        $jobId = (string) Str::uuid();
        $now = now();
        DB::table('users')->insert(['id' => $userId, 'credit_balance' => 100, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('clips')->insert(['id' => $clipId, 'user_id' => $userId, 'lyrics_input' => "untouched\nlyrics", 'status' => 'processing', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('generation_jobs')->insert(['id' => $jobId, 'user_id' => $userId, 'clip_id' => $clipId, 'job_class' => GenerateSongJob::class, 'status' => 'pending', 'credits_reserved' => 17, 'created_at' => $now, 'updated_at' => $now]);
        DB::table('credit_reservations')->insert(['id' => (string) Str::uuid(), 'user_id' => $userId, 'generation_job_id' => $jobId, 'amount' => 17, 'status' => 'held', 'expires_at' => now()->addHour(), 'created_at' => $now, 'updated_at' => $now]);
        $expected = $mode === 'original' ? "untouched\nlyrics" : $singing;
        $pronunciation = app(PronunciationService::class);
        if ($language === 'ps') {
            $pronunciation = Mockery::mock(PronunciationService::class, [app(PashtoTextNormalizer::class)])->makePartial();
            $pronunciation->shouldReceive('injectHints')->once()->with($expected, 'ps')->andReturn('');
        }
        $ai = $this->mock(AIService::class);
        $ai->shouldReceive('generateMusic')->once()->with(Mockery::on(function (array $params) use ($expected): bool {
            self::assertSame($expected, $params['lyrics']);
            self::assertSame("untouched\nlyrics", $params['original_lyrics']);
            self::assertArrayNotHasKey('singing_version', $params);

            return true;
        }))->andReturn(['status' => 'done', 'audio_data' => $audio]);
        $prompt = $this->mock(PromptService::class);
        $prompt->shouldReceive('buildSongPrompt')->once()->andReturn('synthetic');
        $credit = new CreditService($this->settingsWithPreparationEnabled());
        (new GenerateSongJob($jobId, ['user_id' => $userId, 'lyrics' => "untouched\nlyrics", 'language' => $language, 'pronunciation_mode' => $mode, 'singing_version' => $singing]))->handle($ai, $prompt, $pronunciation, $credit, new AudioValidationService);
        self::assertSame('failed', DB::table('generation_jobs')->where('id', $jobId)->value('status'));
        self::assertSame('failed', DB::table('clips')->where('id', $clipId)->value('status'));
        self::assertSame("untouched\nlyrics", DB::table('clips')->where('id', $clipId)->value('lyrics_input'));
        self::assertSame(0, DB::table('media_assets')->count());
        self::assertSame(0, DB::table('credit_transactions')->count());
        self::assertSame('released', DB::table('credit_reservations')->where('generation_job_id', $jobId)->value('status'));
        self::assertSame(100, DB::table('users')->where('id', $userId)->value('credit_balance'));
        $metadata = json_decode((string) DB::table('generation_jobs')->where('id', $jobId)->value('request_metadata'), true);
        self::assertSame($mode, $metadata['pronunciation_mode']);
        self::assertSame($language, $metadata['language']);
        self::assertSame('', $metadata['style']);
        self::assertSame('no_preference', $metadata['voice']);
        self::assertSame('', $metadata['creative_direction']);
        self::assertSame($language === 'ps' ? 'lyria-3-clip-preview' : 'lyria-3-pro-preview', $metadata['effective_model']);
        self::assertSame($language === 'ps' ? 'dev_clip_30' : 'dev_pro_60', $metadata['mode']);
        self::assertSame($language === 'ps' ? 30 : 60, $metadata['requested_duration']);
        self::assertSame(1, $metadata['attempt']);
        if ($language === 'ps') {
            self::assertSame($expected, $metadata['singing_version']);
        }
        if ($language === 'ps') {
            self::assertSame("untouched\nlyrics", $metadata['original_lyrics']);
        } else {
            self::assertArrayNotHasKey('original_lyrics', $metadata);
        }
        Storage::disk('public')->assertMissing("audio/{$jobId}.mp3");
    }

    public function test_long_pashto_provider_dispatches_only_to_lyria_35_and_records_exposure(): void
    {
        (require database_path('migrations/2026_09_09_120000_add_provider_exposure_accounting.php'))->up();
        $settings = $this->settingsWithPreparationEnabled();
        config(['ai.gemini.api_key' => 'fake-key']);
        Http::preventStrayRequests();
        Http::fake(['https://generativelanguage.googleapis.com/v1beta/interactions' => Http::response([
            'model' => 'lyria-3.5', 'steps' => [['content' => [['type' => 'text', 'text' => 'First returned line'], ['type' => 'audio', 'data' => 'synthetic'], ['type' => 'text', 'text' => 'Second returned line']]]],
        ])]);
        $result = (new \App\Services\AI\LyriaProvider($settings))->generateMusic([
            'language' => 'ps', 'generation_mode' => 'dev_pro_180', 'pashto_long_song' => true,
            'generation_job_id' => (string) Str::uuid(), 'prompt' => 'Synthetic instructions',
        ]);
        Http::assertSent(fn ($request) => $request['model'] === 'lyria-3.5' && $request['input'] === 'Synthetic instructions');
        self::assertSame('done', $result['status']);
        self::assertSame("First returned line\nSecond returned line", $result['lyrics']);
        self::assertSame('gemini_api_interactions', $result['generation_trace']['api_route']);
        self::assertSame(80000, (int) DB::table('provider_exposures')->value('authorized_micro_usd'));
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

    public function test_chunked_marks_keep_successful_chunks_and_use_plain_failed_chunks(): void
    {
        config(['ai.gemini.api_key' => 'fake-key', 'ai.pashto_marking.openai_key' => null, 'ai.pashto_marking.claude_key' => null]);
        Http::preventStrayRequests();
        $seen = [];
        Http::fake(function ($request) use (&$seen) {
            $input = data_get($request->data(), 'contents.0.parts.0.text');
            $seen[] = $input;
            $marked = str_starts_with($input, 'شپه') ? 'unrelated' : str_replace('کور', 'کَور', $input);

            return Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(['marked_lyrics' => $marked])]]]]]]);
        });
        $first = implode("\r\n", array_fill(0, 6, 'کور،کور'));
        $original = $first."\r\nکور\r\n\r\nشپه  شپه";
        $result = app(\App\Services\PashtoLongSong::class)->prepareChunked($original, []);
        self::assertSame('partial', $result['status']);
        self::assertSame(1, $result['failed_chunks']);
        self::assertSame(str_replace('کور', 'کَور', str_replace('،', '، ', $first))."\r\nکَور\r\n\r\nشپه شپه", $result['lyrics']);
        self::assertSame([1, 1, 2, 2, 3], collect($seen)->map(fn ($chunk) => count(preg_split('/\R/u', $chunk)))->sort()->values()->all());
    }

    public function test_mark_transplant_keeps_base_letters_existing_marks_and_spacing(): void
    {
        $original = "د کور کِتابونه،\r\n  د دې خلکو";
        $candidate = "دَ کور کَتابونه، دَ دې خَلکو";
        $expected = "دَ کور کِتابونه،\r\n  دَ دې خَلکو";
        $output = \App\Services\PashtoMarkTransplant::recover($original, $candidate);
        self::assertSame($expected, $output);
        self::assertCount(3, \App\Services\PashtoLongSong::additions($original, $output));
        self::assertNull(\App\Services\PashtoMarkTransplant::recover($original, 'ګڼ'));
        self::assertSame("دَ کور کِتابونه،\r\n  دَ دې خَلکو", \App\Services\PashtoMarkTransplant::recover(
            $original, "دَ کور کَتاتونه، دَ دې خَلکو"));
    }

    public function test_marking_falls_back_in_order_only_for_unmarked_chunks(): void
    {
        config(['ai.gemini.api_key' => 'fake', 'ai.pashto_marking.openai_key' => 'fake', 'ai.pashto_marking.claude_key' => 'fake']);
        Http::preventStrayRequests();
        $requests = [];
        Http::fake(function ($request) use (&$requests) {
            $body = $request->data();
            $host = parse_url($request->url(), PHP_URL_HOST);
            $input = $body['input'] ?? data_get($body, 'contents.0.parts.0.text') ?? data_get($body, 'messages.0.content');
            $requests[] = [$host, $input];
            $value = match ($host) {
                'generativelanguage.googleapis.com' => $input === 'کور' ? 'کَور' : 'invalid',
                'api.openai.com' => $input === 'شپه' ? 'شَپَه' : 'invalid',
                default => 'غَر',
            };
            $text = json_encode(['marked_lyrics' => $value]);
            return Http::response(match ($host) {
                'generativelanguage.googleapis.com' => ['candidates' => [['content' => ['parts' => [['text' => $text]]]]]],
                'api.openai.com' => ['output' => [['content' => [['text' => $text]]]]],
                default => ['content' => [['text' => $text]]],
            });
        });
        $result = app(\App\Services\PashtoLongSong::class)->prepareChunked("کور\n\nشپه\n\nغر", []);
        self::assertSame("کَور\n\nشَپَه\n\nغَر", $result['lyrics']);
        self::assertSame(['gemini', 'openai', 'claude'], array_column($result['chunks'], 'provider'));
        self::assertSame(4, $result['marks_added']);
        self::assertCount(8, $requests);
        self::assertEqualsCanonicalizing(['کور', 'شپه', 'غر'], array_column(array_slice($requests, 0, 3), 1));
        self::assertSame(['api.anthropic.com', 'غر'], end($requests));
    }

    public function test_completeness_scores_source_positions_and_requires_a_vowel_or_jazm(): void
    {
        $plain = 'کور، کاتب وې وایي';
        $sparse = 'کّور، کَاتْب وې وَایي';
        $full = 'کُور، کَاتْب وَې وَایْي';
        $partial = \App\Services\PashtoMarkCompleteness::measure($plain, $sparse);
        $complete = \App\Services\PashtoMarkCompleteness::measure($plain, $full);
        self::assertSame($complete['eligible_letters'], $partial['eligible_letters']);
        self::assertSame(5, $complete['eligible_letters']);
        self::assertSame(100.0, $complete['completeness']);
        self::assertSame(60.0, $partial['completeness']);
    }

    public function test_sparse_chunks_retry_then_fall_back_and_keep_the_most_complete_response(): void
    {
        config(['ai.gemini.api_key' => 'fake-key', 'ai.pashto_marking.openai_key' => 'fake-gpt', 'ai.pashto_marking.claude_key' => 'fake-claude']);
        Http::preventStrayRequests();
        $requests = [];
        Http::fake(function ($request) use (&$requests) {
            $host = parse_url($request->url(), PHP_URL_HOST);
            $requests[] = $host;
            $body = $request->data();
            $instruction = $body['instructions'] ?? $body['system'] ?? data_get($body, 'systemInstruction.parts.0.text');
            self::assertStringContainsString('Fully vocalize EVERY word', $instruction);
            self::assertStringNotContainsString('Leave uncertain readings unmarked', $instruction);
            $value = match (count($requests)) {
                1 => 'کَتب کتب', 2 => 'کَتَب کتب', 3 => 'کَتَب کَتب', default => 'کَتَب کتب',
            };
            $text = json_encode(['marked_lyrics' => $value]);
            return Http::response(match ($host) {
                'generativelanguage.googleapis.com' => ['candidates' => [['content' => ['parts' => [['text' => $text]]]]]],
                'api.openai.com' => ['output' => [['content' => [['text' => $text]]]]],
                default => ['content' => [['text' => $text]]],
            });
        });
        $result = app(\App\Services\PashtoLongSong::class)->prepareChunked('کتب کتب', []);
        self::assertSame(['generativelanguage.googleapis.com', 'generativelanguage.googleapis.com', 'api.openai.com', 'api.anthropic.com'], $requests);
        self::assertSame('کَتَب کَتب', $result['lyrics']);
        self::assertSame('openai', $result['chunks'][0]['provider']);
        self::assertSame(75.0, $result['chunks'][0]['completeness']);
        self::assertSame(75.0, $result['completeness']);
        self::assertSame(0, $result['failed_chunks']);
    }

    #[DataProvider('longPashtoCases')]
    public function test_long_pashto_marks_inside_job_and_only_changes_the_provider_copy(bool $on, string $mode, string $scenario): void
    {
        $settings = $this->settingsWithPreparationEnabled();
        $settings->shouldReceive('get')->with(\App\Services\PashtoLongSong::SETTING, false)->andReturn($on);
        config(['ai.gemini.api_key' => 'fake-key', 'ai.pashto_marking.openai_key' => null, 'ai.pashto_marking.claude_key' => null]);
        Http::preventStrayRequests();
        $original = " كَور  ځى\nشپه ";
        $plain = "کَور ځی\nشپه";
        $marked = "کَوْر ځَی\nشَپَه";
        $user = (string) Str::uuid();
        $clip = (string) Str::uuid();
        $job = (string) Str::uuid();
        DB::table('users')->insert(['id' => $user, 'credit_balance' => 100]);
        DB::table('clips')->insert(['id' => $clip, 'user_id' => $user, 'lyrics_input' => $original, 'status' => 'processing']);
        DB::table('generation_jobs')->insert(['id' => $job, 'user_id' => $user, 'clip_id' => $clip, 'job_class' => GenerateSongJob::class, 'status' => 'pending']);
        Http::fake(function ($request) use ($plain, $marked, $scenario) {
            self::assertSame($plain, data_get($request->data(), 'contents.0.parts.0.text'));
            if ($scenario === 'timeout') {
                throw new \Illuminate\Http\Client\ConnectionException('cURL error 28');
            }

            return Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode(['marked_lyrics' => $scenario === 'accepted' ? $marked : $marked.' edited'])]]]]],
                'usageMetadata' => ['promptTokenCount' => 20, 'candidatesTokenCount' => 10, 'thoughtsTokenCount' => 5],
            ]);
        });
        $enabled = $on && $mode !== 'dev_clip_30';
        $ai = $this->mock(AIService::class);
        $ai->shouldReceive('generateMusic')->once()->with(Mockery::on(function (array $params) use ($enabled, $original, $plain, $marked, $scenario, $mode) {
            self::assertSame($original, $params['original_lyrics']);
            self::assertSame($enabled, $params['pashto_long_song'] ?? false);
            self::assertSame($enabled ? ($scenario === 'accepted' ? $marked : $plain) : $original, $params['lyrics']);
            if ($enabled) {
                self::assertStringContainsString('native Pashto singing with clear Pashto diction', $params['prompt']);
                self::assertStringContainsString($mode === 'dev_pro_180' ? "Lyrics:\n[Intro]" : "Lyrics:\n[Verse]", $params['prompt']);
                self::assertStringContainsString('Sing the lyrics exactly as written, word for word, in the given order.', $params['prompt']);
                self::assertStringNotContainsString('Persian', $params['prompt']);
            } else {
                self::assertStringContainsString('Persian', $params['prompt']);
            }

            return true;
        }))->andReturn(['status' => 'done', 'audio_data' => 'invalid', 'lyrics' => 'Synthetic provider returned text']);
        $pronunciation = Mockery::mock(PronunciationService::class, [app(PashtoTextNormalizer::class)])->makePartial();
        $pronunciation->shouldReceive('injectHints')->times($enabled ? 0 : 1)->andReturn('');
        $prompt = new PromptService($pronunciation, $settings);
        (new GenerateSongJob($job, ['user_id' => $user, 'lyrics' => $original, 'language' => 'ps', 'generation_mode' => $mode]))
            ->handle($ai, $prompt, $pronunciation, new CreditService($settings), new AudioValidationService);
        $row = \App\Models\GenerationJob::findOrFail($job);
        self::assertSame(['Synthetic provider returned text'], $row->request_metadata['provider_lyrics_text']);
        self::assertSame($original, DB::table('clips')->where('id', $clip)->value('lyrics_input'));
        self::assertSame($original, \App\Services\Reels\ClipLyricTiming::lyrics(new \App\Models\Clip(['lyrics_input' => $original, 'ai_metadata' => ['singing_version' => $marked]])));
        $logs = DB::table('ai_usage_logs')->where('model', \App\Services\PashtoLongSong::MODEL);
        self::assertSame($enabled ? ($scenario === 'accepted' ? 1 : 2) : 0, $logs->count());
        if ($enabled) {
            self::assertNull($row->request_metadata['singing_version']);
            self::assertSame($scenario === 'accepted' ? $marked : null, $row->request_metadata['pashto_harakat']['text']);
            self::assertSame($scenario === 'accepted' ? 'marked' : 'fallback', $row->request_metadata['pashto_harakat']['status']);
            if ($scenario !== 'timeout') {
                self::assertEquals(0.00022, $logs->value('provider_cost_usd'));
            }
        } else {
            self::assertArrayNotHasKey('pashto_harakat', $row->request_metadata);
        }
    }

    public static function longPashtoCases(): array
    {
        return [
            'marked' => [true, 'dev_pro_60', 'accepted'],
            'invalid edits' => [true, 'dev_pro_180', 'invalid'],
            'timeout fallback' => [true, 'dev_pro_60', 'timeout'],
            'clip untouched' => [true, 'dev_clip_30', 'off'],
            'flag off' => [false, 'dev_pro_60', 'off'],
        ];
    }

    private function settingsWithPreparationEnabled(): AdminSettingsService
    {
        $settings = $this->mock(AdminSettingsService::class);
        $settings->shouldReceive('pashtoPreparationEnabled')->andReturn(true);
        $settings->shouldReceive('get')->with('lyria_song_mode')->andReturn('dev_pro_60');

        return $settings;
    }

    public static function invalidAudio(): array
    {
        return ['empty' => [''], 'malformed' => ['%%%'], 'non-audio garbage' => [base64_encode(str_repeat('x', 2000))], 'Pashto original' => ['', 'ps', 'original'], 'Pashto manual' => ['', 'ps', 'manual', " مِينه\r\nزړه "], 'Pashto automatic' => ['', 'ps', 'automatic', " مِينه\r\nزړه "]];
    }
}
