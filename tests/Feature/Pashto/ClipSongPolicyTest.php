<?php

namespace Tests\Feature\Pashto;

use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\AI\AIService;
use App\Services\AI\LyriaModeResolver;
use App\Services\AudioValidationService;
use App\Services\CreditService;
use App\Services\PashtoPreparationService;
use App\Services\PashtoTextNormalizer;
use App\Services\PromptService;
use App\Services\PronunciationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Mockery;
use Symfony\Component\Process\Process;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class ClipSongPolicyTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rebuildIsolatedMediaSchema();
        $this->useIsolatedMediaDisks();
        Schema::table('generation_jobs', function (Blueprint $t) {
            $t->string('ai_provider')->nullable();
            $t->integer('credits_reserved')->default(0);
            $t->integer('credits_charged')->nullable();
            $t->string('provider_job_id')->nullable();
            $t->json('provider_response')->nullable();
            $t->json('request_metadata')->nullable();
            $t->integer('attempts')->default(0);
            $t->timestamp('started_at')->nullable();
        });
        Schema::create('credit_reservations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('user_id');
            $t->uuid('generation_job_id')->unique();
            $t->integer('amount');
            $t->string('status');
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('committed_at')->nullable();
            $t->timestamp('released_at')->nullable();
            $t->timestamps();
        });
        Schema::create('credit_transactions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('user_id');
            $t->uuid('payment_order_id')->nullable();
            $t->string('type');
            $t->integer('amount');
            $t->string('reason');
            $t->uuid('reference_id')->nullable();
            $t->timestamp('created_at')->nullable();
        });
        (require base_path('database/migrations/2026_05_24_134033_create_ai_usage_logs_table.php'))->up();
        (require base_path('database/migrations/2026_09_09_120000_add_provider_exposure_accounting.php'))->up();
        DB::table('admin_settings')->insert([
            ['key' => 'lyria_song_mode', 'value' => 'dev_pro_180', 'cast' => 'string'],
            ['key' => 'credit_cost_song', 'value' => '17', 'cast' => 'int'],
        ]);
        config(['app.key' => 'base64:'.base64_encode(str_repeat('s', 32)), 'ai.gemini.api_key' => 'synthetic-only', 'logging.default' => 'null']);
        Bus::fake();
        Http::preventStrayRequests();
        $dictionary = Mockery::mock(PronunciationService::class, [app(PashtoTextNormalizer::class)])->makePartial();
        $dictionary->shouldReceive('injectHints')->andReturn('');
        $dictionary->shouldReceive('preparationGuidance')->andReturn([]);
        $this->app->instance(PronunciationService::class, $dictionary);
    }

    public function test_pashto_always_overrides_modes_and_all_other_languages_keep_every_mode(): void
    {
        foreach (['dev_clip_30', 'dev_pro_60', 'dev_pro_180', 'vertex_002_30', 'vertex_lyria3_pro', null, 'invalid'] as $mode) {
            self::assertSame(LyriaModeResolver::resolve('dev_clip_30', 'dev_pro_60'), LyriaModeResolver::song($mode, 'ps'));
            if ($mode === 'invalid') {
                continue;
            }
            foreach (['en', 'ur', 'fa_af', 'fa_ir', 'fa', 'ar', 'hi'] as $language) {
                self::assertSame(LyriaModeResolver::resolve($mode, 'dev_pro_60'), LyriaModeResolver::song($mode, $language));
            }
        }
        self::assertSame('lyria-3-pro-preview', LyriaModeResolver::resolve('dev_pro_180', 'dev_pro_60')['model']);
    }

    public function test_all_non_pashto_prompts_match_the_pre_change_snapshot_in_every_admin_mode(): void
    {
        $expected = json_decode(file_get_contents(base_path('tests/Fixtures/clip-non-pashto-prompt-hashes.json')), true);
        foreach ($expected as $case => $hash) {
            [$mode, $language] = explode(':', $case);
            DB::table('admin_settings')->where('key', 'lyria_song_mode')->update(['value' => $mode]);
            app(AdminSettingsService::class)->flush('lyria_song_mode');
            $prompt = app(PromptService::class)->buildSongPrompt(['lyrics' => '[SELECTED LYRICS]', 'language' => $language, 'style' => 'romantic', 'voice' => 'female', 'title' => 'Verification', 'creative_direction' => 'Warm acoustic arrangement.']);
            self::assertSame($hash, hash('sha256', $prompt), $case);
        }
        self::assertSame('d905c6248ccf316ae744c04731d2deb426b881a1396a5c1849aa47e321492885', hash_file('sha256', resource_path('prompts/pashto-music-pronunciation.txt')));
        self::assertSame('d9a7846a17d780ff632b54688f86a5291915933335c7aef980086c410ad5dde3', hash_file('sha256', resource_path('prompts/pashto-music-consistency.txt')));
    }

    public function test_create_automatic_then_manual_regeneration_use_clip_and_same_admin_credit_price(): void
    {
        $user = User::factory()->create(['credit_balance' => 200, 'is_active' => true]);
        $original = "  مينه\r\nزړه  ";
        $audio = $this->syntheticAudio();
        Http::fake(function ($request) use ($audio) {
            if (str_contains($request->url(), 'lyria-3-clip-preview:generateContent')) {
                return Http::response(['modelVersion' => 'lyria-3-clip-preview', 'candidates' => [['content' => ['parts' => [['inlineData' => ['data' => base64_encode($audio), 'mimeType' => 'audio/mpeg']]]]]]]);
            }
            self::assertStringContainsString('gemini-flash-latest:generateContent', $request->url());

            return Http::response(['candidates' => [['content' => ['parts' => [['text' => '{"edits":[],"reviewed_lines":[0,1],"final_review_complete":true}']]]]]]);
        });
        $prepared = app(PashtoPreparationService::class)->prepare($original, (string) $user->id);
        $this->actingAs($user)->post(route('create.song'), ['submission_token' => (string) Str::uuid(), 'lyrics' => $original, 'language' => 'ps', 'style' => 'modern_emotional', 'voice' => 'female', 'legal' => '1', 'pronunciation_mode' => 'automatic', 'singing_version' => $prepared])->assertRedirect()->assertSessionHasNoErrors();
        $queued = Bus::dispatched(GenerateSongJob::class)->last();
        $this->runJob($queued);
        $clip = Clip::firstOrFail();
        $job = GenerationJob::firstOrFail();
        self::assertSame($original, $clip->lyrics_input);
        self::assertSame('done', $job->status);
        self::assertSame(17, $job->credits_charged);
        $this->assertTrace($job);
        $manual = "  مِينه\r\nزړه  ";
        $this->post(route('studio.audio.regenerate', $clip), ['submission_token' => (string) Str::uuid(), 'style' => 'pashto_folk', 'voice' => 'male', 'pronunciation_mode' => 'manual', 'singing_version' => $manual])->assertRedirect()->assertSessionHasNoErrors();
        $queued = Bus::dispatched(GenerateSongJob::class)->last();
        $id = (new \ReflectionProperty($queued, 'generationJobId'))->getValue($queued);
        $this->runJob($queued);
        $regenerated = GenerationJob::findOrFail($id);
        self::assertSame('done', $regenerated->status);
        $this->assertTrace($regenerated);
        self::assertSame($manual, $regenerated->request_metadata['singing_version']);
        self::assertSame($original, $clip->fresh()->lyrics_input);
        self::assertSame(166, $user->fresh()->credit_balance);
        self::assertSame(2, DB::table('credit_transactions')->where('type', 'debit')->count());
        self::assertSame([40000, 40000], DB::table('provider_exposures')->pluck('authorized_micro_usd')->all());
        Http::assertSentCount(3); // One existing preparation workflow plus two music requests, all mocked.
        Http::assertSent(function ($request) use ($manual) {
            if (! str_contains($request->url(), 'lyria-3-clip-preview:generateContent')) {
                return false;
            }

            return str_contains($request['contents'][0]['parts'][0]['text'], "Lyrics:\n{$manual}\n");
        });
        self::assertSame('17', DB::table('admin_settings')->where('key', 'credit_cost_song')->value('value'));
    }

    public function test_queue_retry_keeps_clip_resolution_and_transport_duplicate_guard(): void
    {
        $user = User::factory()->create(['credit_balance' => 200, 'is_active' => true]);
        $this->actingAs($user)->post(route('create.song'), ['submission_token' => (string) Str::uuid(), 'lyrics' => 'مينه', 'language' => 'ps', 'legal' => '1', 'pronunciation_mode' => 'original'])->assertRedirect()->assertSessionHasNoErrors();
        $queued = Bus::dispatched(GenerateSongJob::class)->last();
        Http::fake(['*' => Http::response(['modelVersion' => 'lyria-3-clip-preview', 'candidates' => [['content' => ['parts' => [['inlineData' => ['data' => base64_encode($this->syntheticAudio())]]]]]]])]);
        $validation = Mockery::mock(AudioValidationService::class)->makePartial();
        $validation->shouldReceive('decode')->once()->andThrow(new \RuntimeException('Synthetic storage boundary interruption'));
        try {
            $this->runJob($queued, $validation);
            self::fail('Interruption not surfaced');
        } catch (\RuntimeException $e) {
            self::assertSame('Synthetic storage boundary interruption', $e->getMessage());
        }
        $this->runJob($queued);
        $job = GenerationJob::firstOrFail();
        $traces = $job->request_metadata['music_generation_attempts'];
        self::assertCount(2, $traces);
        foreach ($traces as $trace) {
            self::assertSame('lyria-3-clip-preview', $trace['requested_model_id']);
            self::assertSame(30, $trace['duration_requested_seconds']);
        }
        self::assertSame('lyria-3-clip-preview', $traces[0]['reported_model_identity']);
        self::assertNull($traces[1]['reported_model_identity']); // Duplicate blocked before a second dispatch.
        Http::assertSentCount(1);
        self::assertSame(1, DB::table('provider_exposures')->count());
        self::assertSame(0, DB::table('credit_transactions')->count());
        self::assertSame(200, $user->fresh()->credit_balance);
    }

    public function test_provider_failure_releases_same_admin_credit_reservation_without_charge(): void
    {
        $user = User::factory()->create(['credit_balance' => 200, 'is_active' => true]);
        $this->actingAs($user)->post(route('create.song'), ['submission_token' => (string) Str::uuid(), 'lyrics' => 'مينه', 'language' => 'ps', 'legal' => '1', 'pronunciation_mode' => 'original'])->assertRedirect()->assertSessionHasNoErrors();
        Http::fake(['*' => Http::response(['error' => ['code' => 503]], 503)]);
        $this->runJob(Bus::dispatched(GenerateSongJob::class)->last());
        self::assertSame('released', DB::table('credit_reservations')->value('status'));
        self::assertSame(17, DB::table('credit_reservations')->value('amount'));
        self::assertSame(0, DB::table('credit_transactions')->count());
        self::assertSame(200, $user->fresh()->credit_balance);
        $trace = GenerationJob::firstOrFail()->request_metadata['music_generation_attempts'][0];
        self::assertSame(30, $trace['duration_requested_seconds']);
        self::assertNull($trace['duration_measured_seconds']);
        self::assertNull($trace['reported_model_identity']);
        Http::assertSentCount(1);
    }

    public function test_fixed_duration_notice_is_translated_and_rendered_for_browser_checks(): void
    {
        view()->share('errors', new ViewErrorBag);
        foreach (['en', 'ps', 'fa'] as $locale) {
            $this->actingAs(new User(['name' => 'Synthetic check', 'credit_balance' => 100, 'locale' => 'ps']));
            app()->setLocale($locale);
            $html = view('pages.create.index', ['direction' => $locale === 'en' ? 'ltr' : 'rtl', 'isRtl' => $locale !== 'en', 'songCost' => 17, 'bedCost' => 5, 'songSpendable' => 100, 'lyricsMax' => 3000])->render();
            self::assertStringContainsString(__('ui.create.pashto_duration_label'), $html);
            self::assertStringNotContainsString('ui.create.pashto_duration_', $html);
            self::assertStringNotContainsString('name="duration"', $html); // There was no longer-duration picker before this package.
            if ($directory = getenv('SHRANG_BROWSER_EVIDENCE_DIR')) {
                file_put_contents($directory.'/create-'.$locale.'.html', $html);
            }
        }
    }

    private function syntheticAudio(): string
    {
        $path = Storage::disk('media_temp')->path('synthetic.mp3');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        (new Process(['/usr/bin/ffmpeg', '-y', '-v', 'error', '-f', 'lavfi', '-i', 'anullsrc=r=44100:cl=stereo', '-t', '1', '-c:a', 'libmp3lame', $path]))->mustRun();

        return file_get_contents($path);
    }

    private function runJob(GenerateSongJob $job, ?AudioValidationService $validation = null): void
    {
        $job->handle(app(AIService::class), app(PromptService::class), app(PronunciationService::class), app(CreditService::class), $validation ?? new AudioValidationService);
    }

    private function assertTrace(GenerationJob $job): void
    {
        $trace = $job->request_metadata['music_generation_attempts'][0];
        self::assertSame('lyria-3-clip-preview', $trace['requested_model_id']);
        self::assertSame('lyria-3-clip-preview', $trace['reported_model_identity']);
        self::assertSame('gemini_api_generate_content', $trace['api_route']);
        self::assertSame(30, $trace['duration_requested_seconds']);
        self::assertGreaterThan(0, $trace['duration_measured_seconds']);
        self::assertLessThan(2, $trace['duration_measured_seconds']); // Measured synthetic audio, not copied requested duration.
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $trace['final_prompt_sha256']);
        Http::assertSent(fn ($request) => hash('sha256', $request['contents'][0]['parts'][0]['text']) === $trace['final_prompt_sha256']);
    }
}
