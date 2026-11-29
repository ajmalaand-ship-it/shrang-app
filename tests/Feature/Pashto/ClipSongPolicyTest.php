<?php

namespace Tests\Feature\Pashto;

use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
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
use Illuminate\Support\Facades\Cache;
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
            ['key' => 'pashto_preparation_enabled', 'value' => '1', 'cast' => 'bool'], // Existing ON-flow tests.
        ]);
        config(['app.key' => 'base64:'.base64_encode(str_repeat('s', 32)), 'ai.gemini.api_key' => 'synthetic-only', 'logging.default' => 'null']);
        Bus::fake();
        Http::preventStrayRequests();
        $dictionary = Mockery::mock(PronunciationService::class, [app(PashtoTextNormalizer::class)])->makePartial();
        $dictionary->shouldReceive('injectHints')->andReturn('')->byDefault();
        $dictionary->shouldReceive('preparationGuidance')->andReturn([]);
        $this->app->instance(PronunciationService::class, $dictionary);
    }

    public function test_all_languages_and_lengths_reserve_selected_cost_and_reach_provider_with_correct_duration(): void
    {
        config(['analytics.posthog_token' => null]);
        DB::table('admin_settings')->where('key', 'pashto_preparation_enabled')->update(['value' => '0']);
        app(AdminSettingsService::class)->flush('pashto_preparation_enabled');
        $settings = app(AdminSettingsService::class);
        foreach ([30 => 17, 60 => 17, 180 => 34] as $seconds => $default) {
            self::assertSame($default, $settings->songCreditCost($seconds));
        }
        $costs = [30 => 11, 60 => 23, 180 => 47];
        foreach ($costs as $seconds => $cost) {
            $settings->set('credit_cost_song_'.$seconds, $cost);
        }
        $audio = $this->syntheticAudio();
        $user = User::factory()->create(['credit_balance' => 10000, 'is_active' => true, 'role' => 'admin']);
        foreach (\App\Services\LanguageService::SUPPORTED as $language) {
            foreach (LyriaModeResolver::SONG_LENGTH_MODES as $seconds => $mode) {
                $model = $seconds === 30 ? 'lyria-3-clip-preview' : 'lyria-3-pro-preview';
                Http::fake(fn () => Http::response(['modelVersion' => $model, 'candidates' => [['content' => ['parts' => [['inlineData' => ['data' => base64_encode($audio), 'mimeType' => 'audio/mpeg']]]]]]]));
                $input = ['submission_token' => (string) Str::uuid(), 'lyrics' => 'Synthetic routing lyrics', 'language' => $language,
                    'song_length' => $seconds, 'cost' => 0, 'credits' => 0, 'generation_mode' => 'vertex_002_30'];
                $response = $this->actingAs($user)->post(route('create.song'), $input)->assertRedirect()->assertSessionHasNoErrors();
                $queued = Bus::dispatched(GenerateSongJob::class)->last();
                $id = (new \ReflectionProperty($queued, 'generationJobId'))->getValue($queued);
                $params = (new \ReflectionProperty($queued, 'params'))->getValue($queued);
                self::assertSame($mode, $params['generation_mode']);
                $job = GenerationJob::findOrFail($id);
                self::assertSame($costs[$seconds], (int) $job->credits_reserved);
                $reservation = DB::table('credit_reservations')->where('generation_job_id', $id)->first();
                self::assertSame($costs[$seconds], (int) $reservation->amount);
                self::assertSame('held', $reservation->status);
                $before = (int) $user->fresh()->credit_balance;
                // Settings edits cannot change an already reserved/queued price.
                $settings->set('credit_cost_song_'.$seconds, 999);
                $this->post(route('create.song'), $input)->assertRedirect($response->headers->get('Location'));
                $this->runJob($queued);
                $job->refresh();
                self::assertSame('done', $job->status);
                self::assertSame($mode, $job->request_metadata['mode']);
                self::assertSame($seconds, $job->request_metadata['requested_duration']);
                self::assertSame($model, $job->request_metadata['effective_model']);
                self::assertSame($costs[$seconds], (int) $job->credits_charged);
                self::assertSame($before - $costs[$seconds], (int) $user->fresh()->credit_balance);
                self::assertSame($costs[$seconds], (int) DB::table('credit_transactions')->where('reference_id', $id)->where('type', 'debit')->value('amount'));
                $durationText = $seconds === 180 ? 'about 3 minutes (around 180 seconds)' : 'about '.$seconds.' seconds';
                Http::assertSent(fn ($request) => str_contains($request->url(), '/models/'.$model.':generateContent')
                    && str_contains($request['contents'][0]['parts'][0]['text'], $durationText));
                Http::assertSentCount(1);
                $settings->set('credit_cost_song_'.$seconds, $costs[$seconds]);
            }
        }
        Bus::assertDispatchedTimes(GenerateSongJob::class, 42);
        self::assertSame(42, DB::table('credit_transactions')->where('type', 'debit')->count());
    }

    public function test_v2_defaults_insufficient_balance_and_v1_duration_pricing_are_preserved(): void
    {
        config(['analytics.posthog_token' => null]);
        DB::table('admin_settings')->where('key', 'pashto_preparation_enabled')->update(['value' => '0']);
        app(AdminSettingsService::class)->flush('pashto_preparation_enabled');
        foreach (['ps' => 'dev_clip_30', 'en' => 'dev_pro_60', 'ja' => 'dev_pro_60'] as $language => $mode) {
            $user = User::factory()->create(['credit_balance' => 200, 'is_active' => true, 'role' => 'admin']);
            $this->actingAs($user)->post(route('create.song'), ['submission_token' => (string) Str::uuid(), 'language' => $language, 'lyrics' => 'Synthetic default'])->assertSessionHasNoErrors();
            $queued = Bus::dispatched(GenerateSongJob::class)->last();
            self::assertSame($mode, (new \ReflectionProperty($queued, 'params'))->getValue($queued)['generation_mode']);
        }
        $poor = User::factory()->create(['credit_balance' => 33, 'is_active' => true, 'role' => 'admin']);
        $count = Bus::dispatched(GenerateSongJob::class)->count();
        $this->actingAs($poor)->post(route('create.song'), ['submission_token' => (string) Str::uuid(), 'language' => 'en', 'lyrics' => 'Synthetic', 'song_length' => 180, 'cost' => 0])->assertSessionHasErrors('credits');
        self::assertSame($count, Bus::dispatched(GenerateSongJob::class)->count());
        self::assertSame(33, (int) $poor->fresh()->credit_balance);
        self::assertSame(0, DB::table('credit_reservations')->where('user_id', $poor->id)->count());
        $v1 = User::factory()->create(['credit_balance' => 200, 'is_active' => true, 'role' => 'user']);
        foreach (['ps', 'en'] as $language) {
            $this->actingAs($v1)->post(route('create.song'), ['submission_token' => (string) Str::uuid(), 'language' => $language, 'lyrics' => 'Synthetic v1'])->assertSessionHasNoErrors();
            $queued = Bus::dispatched(GenerateSongJob::class)->last();
            $params = (new \ReflectionProperty($queued, 'params'))->getValue($queued);
            $resolved = LyriaModeResolver::song('dev_pro_180', $language, $params['generation_mode']);
            self::assertSame($language === 'ps' ? 30 : 180, $resolved['duration_seconds']);
            $id = (new \ReflectionProperty($queued, 'generationJobId'))->getValue($queued);
            self::assertSame(17, (int) GenerationJob::findOrFail($id)->credits_reserved);
        }
        $this->post(route('create.song'), ['submission_token' => (string) Str::uuid(), 'language' => 'en', 'lyrics' => 'Synthetic', 'song_length' => 180])->assertSessionHasErrors('song_length');
    }

    public function test_v2_price_is_frozen_between_balance_check_and_reservation(): void
    {
        $settings = app(AdminSettingsService::class);
        $user = User::factory()->create(['credit_balance' => 100, 'is_active' => true]);
        $created = app(\App\Actions\CreateClipAction::class)->execute([
            'user_id' => $user->id, 'language' => 'en', 'lyrics' => 'Synthetic quote test',
            'job_class' => GenerateSongJob::class, 'ai_provider' => 'lyria', 'credits_reserved' => 0,
        ]);
        $credits = Mockery::mock(CreditService::class, [$settings])->makePartial();
        $credits->shouldReceive('spendableBalance')->once()->andReturnUsing(function () use ($settings) {
            $settings->set('credit_cost_song_180', 99);
            return 100;
        });
        $billing = new \App\Services\GenerationBillingService($settings, $credits);
        $result = $billing->checkAndReserve($user, 'song', $created['job']->id, 180);
        self::assertTrue($result['ok']);
        self::assertSame(34, $result['cost']);
        self::assertSame(34, (int) DB::table('credit_reservations')->where('generation_job_id', $created['job']->id)->value('amount'));
    }

    public function test_length_validation_defaults_and_historical_receipt_identity(): void
    {
        config(['analytics.posthog_token' => null]);
        DB::table('admin_settings')->where('key', 'pashto_preparation_enabled')->update(['value' => '0']);
        app(AdminSettingsService::class)->flush('pashto_preparation_enabled');
        $user = User::factory()->create(['credit_balance' => 10000, 'is_active' => true, 'role' => 'admin']);
        foreach (\App\Services\LanguageService::SUPPORTED as $language) {
            $base = ['submission_token' => (string) Str::uuid(), 'language' => $language, 'lyrics' => 'Synthetic validation'];
            foreach ([0, 31, 181, '60x', [30]] as $invalid) {
                $this->actingAs($user)->post(route('create.song'), [...$base, 'song_length' => $invalid])->assertSessionHasErrors('song_length');
            }
            // No explicit length: Pashto30; every other language60, irrespective of admin mode180.
            $this->actingAs($user)->post(route('create.song'), $base)->assertSessionHasNoErrors();
            $queued = Bus::dispatched(GenerateSongJob::class)->last();
            self::assertSame($language === 'ps' ? 'dev_clip_30' : 'dev_pro_60', (new \ReflectionProperty($queued, 'params'))->getValue($queued)['generation_mode']);
        }
        $this->post(route('create.song'), ['submission_token' => (string) Str::uuid(), 'language' => 'ps', 'lyrics' => 'Synthetic', 'song_length' => 30, 'pashto_mode' => 'dev_pro_180'])->assertSessionHasErrors('song_length');
        foreach (['en', 'ps'] as $language) {
            $input = ['submission_token' => (string) Str::uuid(), 'language' => $language, 'lyrics' => 'Historical receipt'];
            if ($language === 'ps') $input['pashto_mode'] = 'dev_pro_60';
            $validated = $input;
            unset($validated['submission_token']);
            if ($language === 'ps') $validated += ['pronunciation_mode' => 'original', 'singing_version' => null];
            ksort($validated);
            $expected = \Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL, json_encode([
                (string) $user->id, trim(parse_url(route('create.song'), PHP_URL_PATH), '/'), strtolower($input['submission_token']), $validated,
            ], JSON_THROW_ON_ERROR))->toString();
            $this->actingAs($user)->post(route('create.song'), $input)->assertSessionHasNoErrors();
            self::assertTrue(GenerationJob::whereKey($expected)->exists());
        }
        app(AdminSettingsService::class)->set(AdminSettingsService::CREATE_V2_KEY, true);
        $normal = User::factory()->create(['credit_balance' => 200, 'is_active' => true, 'role' => 'user']);
        $this->actingAs($normal)->post(route('create.song'), ['submission_token' => (string) Str::uuid(), 'language' => 'ko', 'lyrics' => 'Synthetic enabled user', 'song_length' => 180])->assertSessionHasNoErrors();
        $queued = Bus::dispatched(GenerateSongJob::class)->last();
        self::assertSame('dev_pro_180', (new \ReflectionProperty($queued, 'params'))->getValue($queued)['generation_mode']);
        $id = (new \ReflectionProperty($queued, 'generationJobId'))->getValue($queued);
        self::assertSame(34, (int) GenerationJob::findOrFail($id)->credits_reserved);
    }

    public function test_step8a_languages_validate_queue_and_build_correct_sixty_second_prompts(): void
    {
        config(['analytics.posthog_token' => null]);
        $user = User::factory()->create(['credit_balance' => 1000, 'is_active' => true, 'role' => 'admin']);
        $audio = $this->syntheticAudio();
        $languages = ['de' => 'German', 'es' => 'Spanish', 'fr' => 'French', 'pt' => 'Portuguese', 'ja' => 'Japanese', 'ko' => 'Korean'];
        foreach ($languages as $code => $name) {
            Http::fake(fn () => Http::response(['modelVersion' => 'lyria-3-pro-preview', 'candidates' => [['content' => ['parts' => [['inlineData' => ['data' => base64_encode($audio), 'mimeType' => 'audio/mpeg']]]]]]]));
            $service = app(\App\Services\LanguageService::class);
            self::assertSame($code, $service->resolve($code));
            self::assertFalse($service->isRtl($code));
            self::assertSame(\App\Enums\ScriptDirection::Ltr, \App\Enums\Language::fromCode($code)->direction());
            self::assertArrayHasKey($code, $service->supportedLanguages());
            self::assertSame('en', $service->resolveInterface($code));
            $this->actingAs($user)->post(route('create.song'), [
                'submission_token' => (string) Str::uuid(), 'language' => $code,
                'lyrics' => 'Synthetic lyrics for language routing', 'style' => 'ballad',
            ])->assertRedirect()->assertSessionHasNoErrors();
            $queued = Bus::dispatched(GenerateSongJob::class)->last();
            $params = (new \ReflectionProperty($queued, 'params'))->getValue($queued);
            self::assertSame($code, $params['language']);
            $jobId = (new \ReflectionProperty($queued, 'generationJobId'))->getValue($queued);
            self::assertSame($code, GenerationJob::findOrFail($jobId)->clip->language);
            foreach ([null, 'dev_clip_30', 'dev_pro_60', 'dev_pro_180'] as $stored) {
                self::assertSame(LyriaModeResolver::resolve('dev_pro_60', 'dev_pro_60'), LyriaModeResolver::song($stored, $code));
            }
            $prompt = app(PromptService::class)->buildSongPrompt($params);
            self::assertStringContainsString("Language: {$name}\n", $prompt);
            self::assertStringContainsString('about 60 seconds', $prompt);
            $styles = app(PromptService::class)->getStylesForLanguage($code);
            self::assertSame(['pop', 'ballad', 'acoustic', 'rnb', 'rock'], array_keys($styles));
            foreach ($styles as $key => $label) {
                self::assertStringContainsString("Music style: {$label}\n", app(PromptService::class)->buildSongPrompt([...$params, 'style' => $key]));
            }
            $this->runJob($queued);
            $completed = GenerationJob::findOrFail($jobId);
            self::assertSame('done', $completed->status);
            self::assertSame('dev_pro_60', $completed->request_metadata['mode']);
            self::assertSame(60, $completed->request_metadata['requested_duration']);
            self::assertSame('lyria-3-pro-preview', $completed->request_metadata['effective_model']);
            Http::assertSent(fn ($request) => str_contains($request->url(), '/models/lyria-3-pro-preview:generateContent')
                && str_contains($request['contents'][0]['parts'][0]['text'], "Language: {$name}\n")
                && str_contains($request['contents'][0]['parts'][0]['text'], 'about 60 seconds'));
            Http::assertSentCount(1);
            $this->post(route('create.bed'), [
                'submission_token' => (string) Str::uuid(), 'language' => $code, 'description' => 'Synthetic background music',
            ])->assertRedirect()->assertSessionHasNoErrors();
            $bed = Bus::dispatched(\App\Jobs\GenerateBedMusicJob::class)->last();
            self::assertSame($code, (new \ReflectionProperty($bed, 'params'))->getValue($bed)['language']);
            $this->postJson(route('create.product-event'), [
                'event' => 'language_mismatch_warning_shown', 'event_id' => (string) Str::uuid(),
                'selected_language' => $code, 'detected_script' => $code === 'ko' ? 'hangul' : 'japanese',
            ])->assertOk();
        }
        Bus::assertDispatchedTimes(GenerateSongJob::class, 6);
        Bus::assertDispatchedTimes(\App\Jobs\GenerateBedMusicJob::class, 6);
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

    public function test_v2_duration_selection_reaches_worker_and_provider_while_v1_stays_clip(): void
    {
        DB::table('admin_settings')->where('key', 'pashto_preparation_enabled')->update(['value' => '0']);
        app(AdminSettingsService::class)->flush('pashto_preparation_enabled');
        config(['analytics.posthog_token' => null]);
        $audio = $this->syntheticAudio();
        foreach ([['admin', 'dev_pro_60', 60, 'lyria-3-pro-preview'], ['admin', 'dev_clip_30', 30, 'lyria-3-clip-preview'], ['user', null, 30, 'lyria-3-clip-preview']] as [$role, $selection, $seconds, $model]) {
            Http::fake(fn () => Http::response(['modelVersion' => $model, 'candidates' => [['content' => ['parts' => [['inlineData' => ['data' => base64_encode($audio), 'mimeType' => 'audio/mpeg']]]]]]]));
            $user = User::factory()->create(['credit_balance' => 200, 'is_active' => true, 'role' => $role]);
            $input = ['submission_token' => (string) Str::uuid(), 'language' => 'ps', 'lyrics' => 'ټ ټ ټ', 'legal' => '1'];
            if ($selection !== null) {
                $input['pashto_mode'] = $selection;
            }
            $this->actingAs($user)->post(route('create.song'), $input)->assertRedirect()->assertSessionHasNoErrors();
            $queued = Bus::dispatched(GenerateSongJob::class)->last();
            self::assertInstanceOf(GenerateSongJob::class, $queued);
            $params = (new \ReflectionProperty($queued, 'params'))->getValue($queued);
            self::assertSame($selection ?? 'dev_clip_30', $params['generation_mode']);
            $id = (new \ReflectionProperty($queued, 'generationJobId'))->getValue($queued);
            $this->runJob($queued);
            $job = GenerationJob::findOrFail($id);
            self::assertSame('done', $job->status);
            self::assertSame($selection ?? 'dev_clip_30', $job->request_metadata['mode']);
            self::assertSame($model, $job->request_metadata['effective_model']);
            self::assertSame($seconds, $job->request_metadata['requested_duration']);
            self::assertSame($model, $job->request_metadata['music_generation_attempts'][0]['requested_model_id']);
            self::assertSame($seconds, $job->request_metadata['music_generation_attempts'][0]['duration_requested_seconds']);
            Http::assertSent(fn ($request) => str_contains($request->url(), '/models/'.$model.':generateContent')
                && str_contains($request['contents'][0]['parts'][0]['text'], 'about '.$seconds.' seconds'));
            Http::assertSentCount(1);
        }
    }

    public function test_server_recomputes_script_without_blocking_a_mismatched_song(): void
    {
        $admin = User::factory()->create(['credit_balance' => 200, 'is_active' => true, 'role' => 'admin']);
        $this->actingAs($admin)->post(route('create.song'), [
            'submission_token' => (string) Str::uuid(), 'language' => 'en', 'lyrics' => str_repeat('ټ ', 12), 'legal' => '1',
            'detected_script' => 'latin', 'detected_language' => 'ps',
        ])->assertRedirect()->assertSessionHasNoErrors();
        Bus::assertDispatchedTimes(GenerateSongJob::class, 1);
        $queued = Bus::dispatched(GenerateSongJob::class)->last();
        $params = (new \ReflectionProperty($queued, 'params'))->getValue($queued);
        self::assertSame('arabic', $params['detected_script']);
        self::assertArrayNotHasKey('detected_language', $params);
        self::assertSame('en', $params['language']);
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
            if (! str_contains($request->url(), 'lyria-3-clip-preview:generateContent') || ! isset($request['contents'])) {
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
        self::assertSame(1, Http::recorded()->filter(fn ($pair) => str_contains($pair[0]->url(), 'lyria-3-clip-preview:generateContent'))->count());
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
        self::assertSame(1, Http::recorded()->filter(fn ($pair) => str_contains($pair[0]->url(), 'lyria-3-clip-preview:generateContent'))->count());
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

    public function test_default_off_uses_only_original_with_invisible_cleaning_hints_and_one_clip_call(): void
    {
        DB::table('admin_settings')->where('key', 'pashto_preparation_enabled')->delete();
        app(AdminSettingsService::class)->flush('pashto_preparation_enabled');
        self::assertFalse(app(AdminSettingsService::class)->pashtoPreparationEnabled());
        $original = "  مِينه\u{200B}\r\nزړه\u{200C}  ";
        $sent = "  مِينه\r\nزړه  ";
        $dictionary = app(PronunciationService::class);
        $dictionary->shouldReceive('injectHints')->with($sent, 'ps')->andReturn('Synthetic approved pronunciation note.');
        $user = User::factory()->create(['credit_balance' => 200, 'is_active' => true]);
        // A stale/forged Singing Version cannot activate preparation or replace original text.
        $this->actingAs($user)->post(route('create.song'), ['submission_token' => (string) Str::uuid(), 'lyrics' => $original, 'language' => 'ps', 'legal' => '1', 'pronunciation_mode' => 'automatic', 'singing_version' => 'DIFFERENT PREPARED TEXT'])->assertRedirect()->assertSessionHasNoErrors();
        Http::fake(['*' => Http::response(['modelVersion' => 'lyria-3-clip-preview', 'candidates' => [['content' => ['parts' => [['inlineData' => ['data' => base64_encode($this->syntheticAudio())]]]]]]])]);
        $queued = Bus::dispatched(GenerateSongJob::class)->last();
        $params = (new \ReflectionProperty($queued, 'params'))->getValue($queued);
        $id = (new \ReflectionProperty($queued, 'generationJobId'))->getValue($queued);
        self::assertSame('original', $params['pronunciation_mode']);
        // Even a retained queue payload from the previous architecture is forced to original while OFF.
        $this->runJob(new GenerateSongJob($id, array_merge($params, ['pronunciation_mode' => 'manual', 'singing_version' => 'DIFFERENT PREPARED TEXT'])));
        $job = GenerationJob::firstOrFail();
        self::assertSame('done', $job->status);
        self::assertSame('original', $job->request_metadata['pronunciation_mode']);
        self::assertSame('preparation_disabled_original', $job->request_metadata['preparation_evidence']['source']);
        self::assertSame($original, Clip::firstOrFail()->lyrics_input);
        self::assertSame(17, $job->credits_charged);
        self::assertSame(0, DB::table('ai_usage_logs')->where('capability', 'transcribe')->count());
        $this->assertTrace($job);
        self::assertSame(1, Http::recorded()->filter(fn ($pair) => str_contains($pair[0]->url(), 'lyria-3-clip-preview:generateContent'))->count());
        Http::assertSent(function ($request) use ($sent) {
            $data = $request->data();
            if (! str_contains($request->url(), 'lyria-3-clip-preview:generateContent') || ! isset($data['contents'][0]['parts'][0]['text'])) {
                return false;
            }
            $text = $data['contents'][0]['parts'][0]['text'];
            self::assertStringContainsString('/models/lyria-3-clip-preview:generateContent', $request->url());
            self::assertStringContainsString("Lyrics:\n{$sent}\n", $text);
            self::assertStringNotContainsString('DIFFERENT PREPARED TEXT', $text);
            self::assertStringContainsString('Synthetic approved pronunciation note.', $text);
            foreach (['pashto-music-pronunciation.txt', 'pashto-music-consistency.txt'] as $name) {
                self::assertSame(1, substr_count($text, rtrim(file_get_contents(resource_path('prompts/'.$name)), "\r\n")));
            }

            return true;
        });
    }

    public function test_disabled_preparation_preview_and_service_do_not_read_preparation_cache_or_send(): void
    {
        $this->mock(AdminSettingsService::class)->shouldReceive('pashtoPreparationEnabled')->andReturn(false);
        Cache::shouldReceive('get')->never();
        Cache::shouldReceive('lock')->never();
        Cache::shouldReceive('put')->never();
        $service = app(PashtoPreparationService::class);
        foreach (['prepare', 'reviewedVersion', 'reviewedEvidence'] as $method) {
            try {
                $service->$method('مينه', 'synthetic-user', 'مينه');
                self::fail('Disabled service accepted preparation');
            } catch (\RuntimeException $error) {
                self::assertSame('Pashto pronunciation preparation is disabled.', $error->getMessage());
            }
        }
        $user = User::factory()->create(['credit_balance' => 200, 'is_active' => true]);
        $this->actingAs($user)->postJson(route('create.pronunciation-preview'), ['language' => 'ps', 'lyrics' => 'مينه'])->assertStatus(403);
        Http::assertNothingSent();
        self::assertSame(0, DB::table('ai_usage_logs')->count());
    }

    public function test_old_manual_singing_version_stays_readable_and_regenerates_original_when_off(): void
    {
        DB::table('admin_settings')->where('key', 'pashto_preparation_enabled')->delete();
        $user = User::factory()->create(['credit_balance' => 200, 'is_active' => true]);
        $clip = Clip::create(['user_id' => $user->id, 'title' => 'Synthetic old clip', 'lyrics_input' => 'مينه', 'language' => 'ps', 'status' => 'ready', 'visibility' => 'private', 'slug' => (string) Str::uuid()]);
        Storage::disk('media_private')->put('old.mp3', $this->syntheticAudio());
        MediaAsset::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'type' => 'song_audio', 'storage_disk' => 'media_private', 'storage_key' => 'old.mp3', 'is_primary' => true, 'lifecycle_status' => 'ready']);
        $old = GenerationJob::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => GenerateSongJob::class, 'status' => 'done', 'request_metadata' => ['pronunciation_mode' => 'manual', 'original_lyrics' => 'مينه', 'singing_version' => 'مِينه']]);
        $this->actingAs($user)->get(route('studio.show', $clip))->assertOk()->assertSee('data-retained-singing-version', false)->assertSee('مِينه')->assertDontSee('data-pashto-preparation', false)->assertDontSee('data-prepare', false);
        $this->post(route('studio.audio.regenerate', $clip), ['submission_token' => (string) Str::uuid()])->assertSessionHasNoErrors()->assertRedirect();
        $queued = Bus::dispatched(GenerateSongJob::class)->last();
        $params = (new \ReflectionProperty($queued, 'params'))->getValue($queued);
        self::assertSame('original', $params['pronunciation_mode']);
        self::assertNull($params['singing_version']);
        Http::fake(['*' => Http::response(['modelVersion' => 'lyria-3-clip-preview', 'candidates' => [['content' => ['parts' => [['inlineData' => ['data' => base64_encode($this->syntheticAudio())]]]]]]])]);
        $this->runJob($queued);
        self::assertSame('مِينه', $old->fresh()->request_metadata['singing_version']);
        $this->get(route('studio.show', $clip))->assertOk()->assertSee('data-retained-singing-version', false)->assertSee('مِينه');
        self::assertSame(1, Http::recorded()->filter(fn ($pair) => str_contains($pair[0]->url(), 'lyria-3-clip-preview:generateContent'))->count());
    }

    public function test_on_off_pages_preserve_fixed_duration_and_emit_browser_fixtures(): void
    {
        view()->share('errors', new ViewErrorBag);
        foreach ([false, true] as $enabled) {
            DB::table('admin_settings')->where('key', 'pashto_preparation_enabled')->update(['value' => $enabled ? '1' : '0']);
            app(AdminSettingsService::class)->flush('pashto_preparation_enabled');
            foreach (['en', 'ps', 'fa'] as $locale) {
                $this->actingAs(new User(['name' => 'Synthetic check', 'credit_balance' => 100, 'locale' => 'ps']));
                app()->setLocale($locale);
                $html = view('pages.create.index', ['direction' => $locale === 'en' ? 'ltr' : 'rtl', 'isRtl' => $locale !== 'en', 'songCost' => 17, 'bedCost' => 5, 'songSpendable' => 100, 'lyricsMax' => 3000])->render();
                self::assertStringContainsString('data-duration-seconds="30"', $html);
                if ($enabled) {
                    self::assertStringContainsString('data-pashto-preparation', $html);
                } else {
                    foreach (['data-pashto-preparation', 'data-prepare', 'data-replace-draft', 'data-original-bypass', 'Automatic Pashto pronunciation'] as $marker) {
                        self::assertStringNotContainsString($marker, $html);
                    }
                }
                if ($directory = getenv('SHRANG_BROWSER_EVIDENCE_DIR')) {
                    file_put_contents($directory.'/create-'.($enabled ? 'on' : 'off').'-'.$locale.'.html', $html);
                }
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
        Http::assertSent(function ($request) use ($trace): bool {
            $text = $request->data()['contents'][0]['parts'][0]['text'] ?? null;

            return is_string($text) && hash('sha256', $text) === $trace['final_prompt_sha256'];
        });
    }
}
