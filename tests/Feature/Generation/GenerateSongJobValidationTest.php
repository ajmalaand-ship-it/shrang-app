<?php

namespace Tests\Feature\Generation;

use App\Jobs\GenerateSongJob;
use App\Services\AdminSettingsService;
use App\Services\AI\AIService;
use App\Services\AI\AIUsageTracker;
use App\Services\AudioValidationService;
use App\Services\CreditService;
use App\Services\PromptService;
use App\Services\Pashto\WordDictionary;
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
        (require database_path('migrations/2026_12_14_010000_create_music_lab_songs_table.php'))->up();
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
        $expected = "[Verse]\nuntouched\nlyrics\n\n[Chorus]\nuntouched\nlyrics";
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

    #[DataProvider('plainSongModes')]
    public function test_standard_song_sends_expected_lyrics_and_keeps_the_original(
        string $language, string $mode, string $original, string $sent, string $style = ''
    ): void {
        $settings = $this->songSettings();
        $user = (string) Str::uuid();
        $clip = (string) Str::uuid();
        $job = (string) Str::uuid();
        DB::table('users')->insert(['id' => $user, 'credit_balance' => 100]);
        DB::table('clips')->insert(['id' => $clip, 'user_id' => $user, 'lyrics_input' => $original, 'status' => 'processing']);
        DB::table('generation_jobs')->insert(['id' => $job, 'user_id' => $user, 'clip_id' => $clip, 'job_class' => GenerateSongJob::class, 'status' => 'pending']);
        Http::preventStrayRequests();
        Http::fake();
        $prompt = new PromptService($settings);
        $expectedStyle = $language === 'ur' && $mode === 'dev_clip_30' ? 'ghazal' : $style;
        if ($language === 'ps') {
            $expectedPrompt = \App\Services\Pashto\Prompt::build($sent, 30, 'Modern Pashto', null, styleKey: 'modern_emotional');
            self::assertStringEndsWith("Lyrics:\n{$sent}", $expectedPrompt);
        } else {
            $expectedPrompt = $prompt->buildSongPrompt(['language' => $language, 'generation_mode' => $mode, 'style' => $expectedStyle, 'lyrics' => $sent]);
            self::assertStringContainsString("Lyrics:\n{$sent}\nSing the lyrics exactly as written.", $expectedPrompt);
        }
        $ai = $this->mock(AIService::class);
        $ai->shouldReceive('generateMusic')->once()->with(Mockery::on(function (array $params) use ($sent, $mode, $expectedPrompt) {
            self::assertSame($sent, $params['lyrics']);
            self::assertSame($mode, $params['generation_mode']);
            self::assertSame($expectedPrompt, $params['prompt']);

            return true;
        }))->andReturn(['status' => 'done', 'audio_data' => 'invalid', 'lyrics' => 'Synthetic returned text']);
        (new GenerateSongJob($job, ['user_id' => $user, 'lyrics' => $original, 'language' => $language, 'generation_mode' => $mode, 'style' => $style]))
            ->handle($ai, $prompt, new CreditService($settings), new AudioValidationService);
        self::assertSame($original, DB::table('clips')->where('id', $clip)->value('lyrics_input'));
        $metadata = \App\Models\GenerationJob::findOrFail($job)->request_metadata;
        self::assertSame($sent, $metadata['lyrics_sent_to_lyria']);
        self::assertSame(['Synthetic returned text'], $metadata['provider_lyrics_text']);
        Http::assertNothingSent();
    }

    public static function plainSongModes(): array
    {
        $urdu = "پہلی سطر\nدوسری سطر\n\nتیسری سطر\nچوتھی سطر\n\nپانچویں سطر\nچھٹی سطر";
        $hook = "[Chorus]\nپہلی سطر\nدوسری سطر";
        $taggedUrdu = "[Verse]\n".str_replace("\n\n", "\n", $urdu)."\n\n{$hook}";
        $english = "First line\nSecond line\nThird line\nFourth line\nFifth line";
        $hook = "[Chorus]\nFirst line\nSecond line";
        $taggedEnglish = "[Verse]\n{$english}\n\n{$hook}";
        $repeat = static fn ($text) => "[Verse]\n{$text}\n\n[Chorus]\n{$text}";
        $pashto = " كَور  تېږه،څه\u{200C}\r\n\r\nځى  ";

        return [
            'Pashto 30 seconds preserves authored jazm' => ['ps', 'dev_clip_30', 'سْتُونَ سْپِین', "[Chorus]\nسْتُونَ سْپِین"],
            'Pashto 30 seconds keeps a two-line couplet together' => ['ps', 'dev_clip_30', $pashto, "[Verse]\nکَور تېګه، سه\u{200C}\nزی"],
            'Pashto 30 seconds still removes tatweel' => ['ps', 'dev_clip_30', 'هـــر و کـــي', "[Chorus]\nهر و کي"],
            'Urdu 30 seconds follows authored stanzas' => ['ur', 'dev_clip_30', $urdu, $taggedUrdu],
            'Urdu romantic 60 seconds follows authored stanzas despite the repeated ending' => ['ur', 'dev_pro_60', $urdu, $taggedUrdu, 'romantic'],
            'Urdu automatic 60 seconds without a shared ending' => ['ur', 'dev_pro_60', $urdu.' بھی', str_replace('چھٹی سطر', 'چھٹی سطر بھی', $taggedUrdu)],
            'Urdu classical 3 minutes keeps its previous shape' => ['ur', 'dev_pro_180', $urdu, $urdu, 'classical'],
            'Urdu automatic 3 minutes without a shared ending' => ['ur', 'dev_pro_180', $urdu.' بھی', $urdu.' بھی'],
            'English 60 seconds falls back to pairs' => ['en', 'dev_pro_60', $english, $taggedEnglish],
            'existing cleanup preserves ZWNJ, marks, spaces across CRLF' => [
                'ur', 'dev_pro_60', "  دِــل\u{200C}دار،  كـــى!\r\n\r\nیاد  ",
                $repeat("  دِل\u{200C}دار،  كى!\nیاد"),
            ],
        ];
    }

    #[DataProvider('preparedSongModes')]
    public function test_enabled_pashto_song_sends_prepared_text_but_keeps_original(string $mode, string $tag, bool $enableClip = false): void
    {
        $settings = $this->songSettings($enableClip);
        config(['ai.pashto.openai_enabled' => true, 'ai.pashto.providers' => ['main' => 'openai', 'backup' => 'gemini'],
            'ai.pashto.openai_key' => 'fake']);
        (require database_path('migrations/2026_12_04_100000_create_pashto_word_dictionary.php'))->up();
        (require database_path('migrations/2026_12_05_120000_add_poem_fingerprint_to_pashto_word_songs.php'))->up();
        (require base_path('database/migrations/2026_12_06_230000_add_typed_word_and_sing_as_to_pashto_words.php'))->up();
        (require database_path('migrations/2026_12_16_010000_add_dictionary_base_forms.php'))->up();
        app(WordDictionary::class)->save('شپه', 'شُـپَه');
        $original = "  ږه،شـــپه~~ \nهـــر و کـــي";
        Http::preventStrayRequests();
        Http::fake(['https://api.openai.com/*' => Http::response(['output' => [['content' => [
            ['text' => json_encode(['marked_lyrics' => "ږَه، شَپَه\nهَر وَ کِي"])],
        ]]]])]);
        $user = (string) Str::uuid();
        $clip = (string) Str::uuid();
        $job = (string) Str::uuid();
        DB::table('users')->insert(['id' => $user, 'credit_balance' => 100]);
        DB::table('clips')->insert(['id' => $clip, 'user_id' => $user, 'lyrics_input' => $original, 'status' => 'processing']);
        DB::table('generation_jobs')->insert(['id' => $job, 'user_id' => $user, 'clip_id' => $clip, 'job_class' => GenerateSongJob::class, 'status' => 'pending']);
        $ai = $this->mock(AIService::class);
        $ai->shouldReceive('generateMusic')->once()->with(Mockery::on(function ($params) use ($tag, $enableClip) {
            self::assertTrue($params['pashto_singing']);
            self::assertStringContainsString("Lyrics:\n".$tag, $params['prompt']);
            self::assertStringContainsString('ګَ، شُپَ', $params['lyrics']);
            self::assertStringContainsString('هَر وَ کِي', $params['lyrics']);
            self::assertStringNotContainsString('ـ', $params['lyrics']);
            self::assertStringEndsWith($params['lyrics'], $params['prompt']);

            return true;
        }))->andReturn(['status' => 'done', 'audio_data' => 'invalid', 'lyrics' => 'Synthetic returned text']);
        (new GenerateSongJob($job, ['user_id' => $user, 'lyrics' => $original, 'language' => 'ps', 'generation_mode' => $mode]))
            ->handle($ai, new PromptService($settings), new CreditService($settings), new AudioValidationService);
        $meta = \App\Models\GenerationJob::findOrFail($job)->request_metadata;
        self::assertSame($enableClip ? 'lyria-3-clip-preview' : 'lyria-3.5', $meta['effective_model']);
        self::assertSame($original, $meta['pashto_singing']['original']);
        self::assertSame($meta['pashto_singing']['lyrics'], $meta['lyrics_sent_to_lyria']);
        self::assertStringNotContainsString('ـ', $meta['lyrics_sent_to_lyria']);
        self::assertSame(100, $meta['pashto_singing']['marking']['completeness']);
        self::assertSame('openai', $meta['pashto_singing']['marking']['chunks'][0]['provider']);
        self::assertSame(1, $meta['pashto_singing']['letters_swapped']);
        self::assertSame(true, isset($meta['pashto_singing']['marking']['rules_sent']['spoken-cluster']));
        self::assertArrayHasKey('final-vowel-jazm', $meta['pashto_singing']['marking']['rules_sent']);
        self::assertSame('Like z (or dz).', $meta['pashto_singing']['marking']['letter_notes_sent']['ځ']);
        self::assertSame([['word' => 'شپه', 'marked' => 'شُـپَه', 'source' => 'admin']], $meta['pashto_singing']['dictionary_words']);
        $this->assertDatabaseHas('pashto_word_songs', ['generation_job_id' => $job, 'word' => 'شپه', 'used' => true,
            'poem_fingerprint' => WordDictionary::poemFingerprint($original)]);
        self::assertSame("ږَه، شُـپَه\nهَر وَ کِي", $meta['pashto_singing']['after_dictionary']);
        self::assertSame("ږَه، شَپَه\nهَر وَ کِي", $meta['pashto_singing']['ai_harakat'][0]['output']);
        $this->assertDatabaseMissing('pashto_word_candidates', ['word' => 'شپه']);
        $this->assertDatabaseHas('pashto_word_candidates', ['word' => 'ږه', 'marked' => 'ږَه', 'song_count' => 1]);
        $this->assertDatabaseMissing('pashto_word_candidates', ['word' => 'ګه']);
        self::assertSame(['Synthetic returned text'], $meta['provider_lyrics_text']);
        self::assertSame($original, DB::table('clips')->where('id', $clip)->value('lyrics_input'));
        Http::assertSent(fn ($request) => $request['input'] === "ږه، شپه\nهر و کي");
        Http::assertSentCount(1);
    }

    public static function preparedSongModes(): array
    {
        return [['dev_pro_60', '[Chorus]'], ['dev_pro_180', '[Chorus]'], ['dev_clip_30', '[Chorus]', true]];
    }

    #[DataProvider('legacyPreparedSongs')]
    public function test_retry_cleans_a_legacy_cached_pashto_copy_without_marking_again(string $mode, string $cached, string $sent): void
    {
        $settings = $this->songSettings();
        $user = (string) Str::uuid();
        $clip = (string) Str::uuid();
        $job = (string) Str::uuid();
        $original = 'هـــر';
        DB::table('users')->insert(['id' => $user, 'credit_balance' => 100]);
        DB::table('clips')->insert(['id' => $clip, 'user_id' => $user, 'lyrics_input' => $original, 'status' => 'processing']);
        DB::table('generation_jobs')->insert([
            'id' => $job, 'user_id' => $user, 'clip_id' => $clip, 'job_class' => GenerateSongJob::class, 'status' => 'pending',
            'request_metadata' => json_encode(['pashto_singing' => ['original' => $original, 'lyrics' => $cached]]),
        ]);
        Http::preventStrayRequests();
        Http::fake();
        $ai = $this->mock(AIService::class);
        $ai->shouldReceive('generateMusic')->once()->with(Mockery::on(function ($params) use ($sent) {
            self::assertSame($sent, $params['lyrics']);
            self::assertStringEndsWith($sent, $params['prompt']);

            return true;
        }))->andReturn(['status' => 'done', 'audio_data' => 'invalid']);
        (new GenerateSongJob($job, ['user_id' => $user, 'lyrics' => $original, 'language' => 'ps', 'generation_mode' => $mode]))
            ->handle($ai, new PromptService($settings), new CreditService($settings), new AudioValidationService);
        $meta = \App\Models\GenerationJob::findOrFail($job)->request_metadata;
        self::assertSame($sent, $meta['lyrics_sent_to_lyria']);
        self::assertSame($cached, $meta['pashto_singing']['lyrics']);
        self::assertSame($original, DB::table('clips')->where('id', $clip)->value('lyrics_input'));
        Http::assertNothingSent();
    }

    public static function legacyPreparedSongs(): array
    {
        return [
            ['dev_pro_60', "[Verse]\nهَـــر", "[Verse]\nهَر"],
            ['dev_pro_180', "[Intro]\n\n[Verse 1]\nهَـــر\n\n[Outro]", "[Intro]\n\n[Verse 1]\nهَر\n\n[Outro]"],
        ];
    }

    private function songSettings(bool $enableClip = false): AdminSettingsService
    {
        $settings = $this->partialMock(AdminSettingsService::class);
        $settings->shouldReceive('get')->with('pashto_pronunciation', [])->andReturn($enableClip ? ['lengths' => [30 => true]] : []);
        $settings->shouldReceive('get')->with('lyria_song_mode')->andReturn('dev_pro_60');
        $settings->shouldReceive('get')->with(\App\Services\SongControls::KEY, [])->andReturn([]);
        $settings->shouldReceive("get")->with(\App\Services\StudioAccess::ALL, false)->andReturn(false);
        $settings->shouldReceive("get")->with(\App\Services\Pashto\WordReadings::SETTING, [])->andReturn([]);
        $settings->shouldReceive('get')->with(AdminSettingsService::LYRIC_WORD_LIMITS, [])->andReturn([]);

        return $settings;
    }

    public static function invalidAudio(): array
    {
        return ['empty' => [''], 'malformed' => ['%%%'], 'non-audio garbage' => [base64_encode(str_repeat('x', 2000))], 'Pashto' => ['', 'ps']];
    }
}
