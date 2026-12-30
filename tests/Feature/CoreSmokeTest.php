<?php

namespace Tests\Feature;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\MediaAsset;
use App\Services\AI\AdminMusicTrial;
use App\Services\AI\AIProviderInterface;
use App\Services\AI\ElevenLabsProvider;
use App\Services\AI\LyriaProvider;
use App\Services\LanguageService;
use App\Models\CreditPackage;
use App\Models\CreditTransaction;
use App\Models\GenerationJob;
use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\Support\CoreSmokeServer;
use Tests\TestCase;

class CoreSmokeTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $compiled = sys_get_temp_dir().'/shrang-core-smoke-views-'.getmypid();
        if (! is_dir($compiled)) {
            mkdir($compiled, 0700, true);
        }
        config(['view.compiled' => $compiled]);
        $this->assertStringStartsWith($compiled.'/', $this->app['blade.compiler']->getCompiledPath(resource_path('views/pages/studio/index.blade.php')));
        config(['logging.default' => 'null', 'mail.default' => 'array',
            'cache.default' => 'array', 'session.driver' => 'array', 'session.domain' => null, 'session.secure' => false,
            'services.stripe.secret' => '', 'services.stripe.key' => '', 'app.debug' => false, 'app.key' => 'base64:'.base64_encode(str_repeat('S', 32))]);
        Http::preventStrayRequests();
        Schema::dropAllTables();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            // SQLite stores enum values as text. This migration only widens MySQL's enum.
            if (basename($path) === '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                continue;
            }
            (require $path)->up();
        }
        $this->useIsolatedMediaDisks();
        Bus::fake([GenerateSongJob::class, GenerateBedMusicJob::class, GenerateCoverImageJob::class, GenerateReelJob::class]);
        DB::table('admin_settings')->updateOrInsert(['key' => 'reel_vinyl_spin_enabled'], ['value' => '1', 'cast' => 'bool', 'label' => 'Vinyl Spin']);
        DB::table('admin_settings')->updateOrInsert(['key' => 'create_v2_enabled'], ['value' => '1', 'cast' => 'bool', 'label' => 'Create v2']);
    }

    public function test_commercial_journey_counts_customers_and_verified_outcomes_separately(): void
    {
        $user = User::factory()->create();
        User::factory()->create(['is_test'=>true]);
        User::factory()->create(['role'=>'admin']);
        $now = \Carbon\CarbonImmutable::now('UTC');
        foreach (['failed','done','done'] as $n=>$status) {
            GenerationJob::create(['user_id'=>$user->id,'status'=>$status,'ai_provider'=>'lyria',
                'job_class'=>GenerateSongJob::class,'completed_at'=>$now,'attempts'=>2,
                'error_message'=>$n ? null : 'prohibited_content',
                'request_metadata'=>$n === 1 ? ['recovery_of'=>'synthetic'] : []]);
        }
        foreach (['paid','paid','failed','pending','failed'] as $n=>$status) {
            DB::table('payment_orders')->insert(['id'=>fake()->uuid(),'user_id'=>$user->id,'status'=>$status,
                'created_at'=>$now,'amount_cents'=>149,'paid_at'=>$status==='paid' ? $now : null,
                'stripe_payment_intent_id'=>($n===3?'cs_':'pi_').$n,
                'stripe_response'=>json_encode($n===2 ? ['checkout_outcome'=>'expired_unpaid'] : [])]);
        }
        $report = app(\App\Services\CustomerJourneyReport::class);
        $read = fn () => $report->period($now->subDay(),$now->addDay());
        $this->assertNull($read()['payment_failure']);
        foreach ([4,4,2] as $ref) {
            DB::table('webhook_events')->insert(['id'=>fake()->uuid(),'source'=>'stripe','signature_verified'=>$ref===4,
                'event_type'=>'payment_intent.payment_failed','created_at'=>$now,'idempotency_key'=>fake()->uuid(),
                'payload'=>json_encode(['data'=>['object'=>['id'=>'pi_'.$ref]]])]);
        }
        $rows = $read();
        foreach (['registrations'=>1,'attempts'=>3,'first_attempt'=>1,'first_success'=>1,'repeat'=>1,
            'failed'=>1,'safety'=>1,'recovered'=>1,'recovery'=>1,'paid'=>2,'returning'=>1,'orders'=>5,
            'pending'=>1,'expired'=>1,'hosted'=>2,'payment_failure'=>1] as $key=>$n) {
            $this->assertSame(['events'=>$n,'users'=>1],$rows[$key],$key);
        }
    }

    public function test_provider_preferences_are_inert_for_users(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->get(route('admin.song-controls'))->assertOk()->assertSee('ElevenLabs');
        $rows = array_fill_keys(LanguageService::SUPPORTED, ['main' => 'lyria', 'backup' => 'off', 'long' => 'off']);
        $rows['ps'] = ['main' => 'elevenlabs', 'backup' => 'lyria', 'long' => 'elevenlabs'];
        $send = fn ($rows) => $this->post(route('admin.ai.update'), ['key' => 'music_provider_preferences', 'providers' => $rows]);
        $send($rows)->assertSessionHasNoErrors();
        $this->get(route('admin.song-controls'))->assertViewHas('musicPreferences', $rows);
        $rows['ps']['backup'] = 'elevenlabs';
        $send($rows)->assertSessionHasErrors('providers');
        config(['ai.default_music_provider' => 'elevenlabs']);
        $this->assertInstanceOf(LyriaProvider::class, app(AIProviderInterface::class));
        Http::assertNothingSent();
    }

    public function test_admin_music_trial_keeps_private_media_and_limits_dispatch(): void
    {
        config(['ai.elevenlabs.api_key' => 'test-only']);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $member = User::factory()->create(['role' => 'user']);
        $song = ['title' => 'Trial', 'language' => 'en', 'lyrics' => "one\ntwo\nthree\nfour", 'original' => 'source'];
        $provider = app(ElevenLabsProvider::class);
        $this->assertTrue($provider->generateMusic(['trial_slot' => 0, 'user_id' => $member->id] + $song)['provider_request_blocked']);
        $this->assertTrue($provider->generateMusic(['trial_slot' => 10, 'user_id' => $admin->id] + $song)['provider_request_blocked']);
        Http::assertNothingSent();
        Http::fakeSequence('https://api.elevenlabs.io/v1/music*')
            ->push(str_repeat('a', 2048), 200, ['Content-Type' => 'audio/mpeg', 'character-cost' => '123'])
            ->push(['detail' => ['status' => 'content_policy_violation']], 400)
            ->push(str_repeat('b', 2048), 200, ['Content-Type' => 'audio/mpeg']);
        $this->mock(\App\Services\AudioValidationService::class, function ($mock) {
            $mock->makePartial()->shouldReceive('probeMp3')->andReturn(['duration_seconds' => 300], null);
        });
        $trial = app(AdminMusicTrial::class);
        $result = $trial->run($admin, 7, $song);
        $this->assertSame('done', $result['status']);
        $this->assertSame(123.0, $result['credits']);
        $clip = Clip::findOrFail($result['clip_id']);
        $this->assertSame('private', $clip->visibility);
        $this->assertSame($admin->id, $clip->user_id);
        $this->assertSame(config('media.private_disk'), MediaAsset::sole()->storage_disk);
        $this->assertFalse($member->can('view', $clip));
        $this->assertTrue($admin->can('view', $clip));
        $this->assertTrue($trial->run($admin, 7, $song)['provider_request_blocked']);
        $this->assertSame('refused', $trial->run($admin, 1, $song)['error']);
        $this->assertSame('storage_error', $trial->run($admin, 2, $song)['error']);
        $this->assertCount(1, \Illuminate\Support\Facades\Storage::disk(config('media.private_disk'))->files('audio'));
        Http::assertSentCount(3);
        foreach (Http::recorded() as $i => [$request]) {
            $identity = hash('sha256', 'elevenlabs:step6:'.[7, 1, 2][$i]);
            self::assertSame($request->body(), ElevenLabsProvider::requestJson($identity));
            $chunks = $request['composition_plan']['chunks'];
            $this->assertSame('music_v2_5', $request['model_id']);
            $this->assertSame($i ? 30000 : 300000, array_sum(array_column($chunks, 'duration_ms')));
            $this->assertLessThanOrEqual(120000, max(array_column($chunks, 'duration_ms')));
            $this->assertSame($song['lyrics'], implode("\n", array_column($chunks, 'text')));
        }
    }

    public function test_elevenlabs_helper_sends_one_private_pashto_plan_and_archives_exact_bytes(): void
    {
        config(['ai.elevenlabs.api_key' => 'test-only']);
        Http::fake(['https://api.elevenlabs.io/v1/music*' => Http::response(str_repeat('a', 2048), 200, ['Content-Type' => 'audio/mpeg'])]);
        $this->mock(\App\Services\AudioValidationService::class, function ($mock) {
            $mock->makePartial()->shouldReceive('probeMp3')->once()->andReturn(['duration_seconds' => 30]);
        });
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        (new \App\Services\Pashto\WordDictionary('ps'))->save('کور', 'کُور', singAs: 'کُر');
        $original = "کُور\nګُل\nشْپَه\nوَطَن";
        $song = ['title' => 'Helper', 'language' => 'ps', 'lyrics' => $original, 'original' => $original];
        $trial = app(AdminMusicTrial::class);
        $slot = ElevenLabsProvider::HELPER_TRIAL;
        $result = $trial->run($admin, $slot, $song);
        self::assertSame('done', $result['status']);
        $clip = Clip::findOrFail($result['clip_id']);
        self::assertSame('private', $clip->visibility);
        self::assertSame($original, $clip->lyrics_input);
        self::assertTrue($trial->run($admin, $slot, $song)['provider_request_blocked']);
        Http::assertSentCount(1);
        $request = Http::recorded()->first()[0];
        $identity = hash('sha256', 'elevenlabs:step6:'.$slot);
        $body = ElevenLabsProvider::requestJson($identity);
        self::assertSame($request->body(), $body);
        self::assertStringNotContainsString('test-only', $body);
        $plan = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['model_id', 'composition_plan'], array_keys($plan));
        $chunks = $plan['composition_plan']['chunks'];
        self::assertSame([3000, 12000, 12000, 3000], array_column($chunks, 'duration_ms'));
        self::assertStringStartsWith('[Intro]', $chunks[0]['text']);
        self::assertSame("[Verse]\nکر\nګل", $chunks[1]['text']);
        self::assertSame("[Chorus]\nشپه\nوطن", $chunks[2]['text']);
        self::assertStringStartsWith('[Outro]', $chunks[3]['text']);
        foreach ($chunks as $chunk) {
            self::assertSame(['Pashto language song from Afghanistan', 'Pashto folk pop', 'Afghan rubab',
                'tabla', 'harmonium', 'emotional male Pashto singer', 'sung melody with clear rhythm', '90 BPM'], $chunk['positive_styles']);
            self::assertSame(['Quran recitation', 'religious chanting', 'nasheed', 'Arabic maqam recitation',
                'spoken word', 'rap', 'English accent', 'Western pop vocals'], $chunk['negative_styles']);
            self::assertSame('high', $chunk['context_adherence']);
            self::assertArrayNotHasKey('conditioning_ref', $chunk);
        }
        $custom = app(\App\Services\AI\ElevenLabsHelper::class)->shortPlan(['style' => 'slow_ghazal', 'voice' => 'female'] + $song);
        self::assertContains('Slow Pashto ghazal', $custom['chunks'][0]['positive_styles']);
        self::assertContains('emotional female Pashto singer', $custom['chunks'][0]['positive_styles']);
    }

    public function test_music_lab_marks_only_confirmed_songs_once_and_keeps_source(): void
    {
        config(['ai.elevenlabs.api_key' => 'fake', 'ai.pashto.openai_key' => 'fake',
            'ai.pashto.providers' => ['main' => 'openai', 'backup' => null]]);
        $owner = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($owner)->get('/admin/music-lab')->assertSee('Harakat');
        Http::fake([
            'https://api.openai.com/*' => fn ($request) => Http::response(['output' => [['content' => [
                ['text' => json_encode(['marked_lyrics' => str_replace('شپه', 'شْپَه', $request['input'])])],
            ]]]]),
            'https://api.elevenlabs.io/*' => Http::response('', 400),
        ]);
        foreach ([60, 300] as $seconds) {
            $data = [
                'submission' => (string) \Illuminate\Support\Str::uuid(), 'title' => "Marked $seconds",
                'provider' => 'elevenlabs', 'language' => 'ps', 'seconds' => $seconds,
                'lyrics' => "شپه\nشپه\nشپه\nشپه", 'helpers' => \App\Services\AI\ElevenLabsHelper::OPTIONS,
            ];
            $before = Http::recorded()->count();
            $approval = $this->post('/admin/music-lab/review', $data)->assertOk()->viewData('approval');
            Http::assertSentCount($before);
            $confirmed = ['approval' => $approval, 'confirm' => 'yes'];
            $this->post('/admin/music-lab/make', $confirmed)->assertRedirect();
            $song = \App\Models\MusicLabSong::where('seconds', $seconds)->sole();
            $this->post('/admin/music-lab/make', $confirmed)->assertRedirect();
            Http::assertSentCount($before + 3);
            self::assertSame($data['lyrics'], $song->source);
            $json = ElevenLabsProvider::requestJson($song->exposure_key);
            self::assertSame(4, substr_count($json, 'شْپَه'));
            $this->get(route('admin.music-lab.show', $song))->assertSee('Harakat present')->assertSee($json);
        }
    }

    public function test_lab_diagnostics_preserve_validation_location_without_private_input(): void
    {
        $response = new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(422, [], json_encode([
            'detail' => [['loc' => ['body', 'composition_plan', 'chunks', 2, 'duration_ms'],
                'msg' => 'Duration must be between 3000 and 120000 ms.', 'type' => 'value_error',
                'input' => 'private lyrics']],
        ])));
        $failure = \App\Services\AI\MusicLabFailure::provider($response);
        self::assertSame('invalid', $failure['reason']);
        self::assertSame('body.composition_plan.chunks.2.duration_ms', $failure['fields']['field']);
        self::assertSame('Duration must be between 3000 and 120000 ms.', $failure['fields']['message']);
        self::assertStringNotContainsString('private lyrics', json_encode($failure));
        self::assertSame('transport', \App\Services\AI\MusicLabFailure::provider(null)['reason']);
    }

    public function test_lab_follows_local_song_sections_and_records_only_safe_provider_errors(): void
    {
        config(['ai.elevenlabs.api_key' => 'test-only']);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        Http::fakeSequence('https://api.elevenlabs.io/v1/music*')
            ->push(['detail' => ['status' => 'invalid_composition_plan', 'message' => 'Invalid composition plan.']], 422)
            ->push(['detail' => ['code' => 'invalid_private_input', 'message' => 'Secret personal@example.org']], 429);
        foreach (['es' => ['Verso 1', 'Coro', 'Verso 2', 'Coro', 'Puente', 'Verso 3', 'Coro final'],
            'pt' => ['Verso 1', 'Refrão', 'Verso 2', 'Refrão', 'Ponte', 'Verso 3', 'Refrão final']] as $language => $labels) {
            $lines = $language === 'es' ? "Luz del día\nCielo azul\nVuelve el sol\nVamos a cantar"
                : "Luz do dia\nCéu azul\nO sol voltou\nVamos cantar";
            $groups = array_map(fn ($label) => "[$label]\n$lines", $labels);
            $data = [
                'submission' => (string) \Illuminate\Support\Str::uuid(), 'title' => 'Private',
                'provider' => 'elevenlabs', 'language' => $language, 'seconds' => 360,
                'lyrics' => implode("\n\n", $groups), 'helpers' => ['sections', 'modern_pop', 'adherence'],
            ];
            $approval = $this->post('/admin/music-lab/review', $data)->assertOk()->viewData('approval');
            $this->post('/admin/music-lab/make', ['approval' => $approval, 'confirm' => 'yes'])->assertRedirect();
            $song = \App\Models\MusicLabSong::where('language', $language)->sole();
            $json = ElevenLabsProvider::requestJson($song->exposure_key);
            Http::assertSent(fn ($request) => $request->body() === $json);
            $chunks = json_decode($json, true)['composition_plan']['chunks'];
            self::assertSame($groups, array_column(array_slice($chunks, 1, -1), 'text'));
            self::assertSame(360000, array_sum(array_column($chunks, 'duration_ms')));
            $view = $this->get(route('admin.music-lab.show', $song))->assertOk();
            if ($language === 'es') {
                $view->assertSee('HTTP=422')->assertSee('invalid_composition_plan')->assertSee('Invalid composition plan.');
            } else {
                $view->assertSee('HTTP=429')->assertSee('too many requests')->assertSee('hidden for privacy')
                    ->assertDontSee('personal@example.org')->assertDontSee('invalid_private_input');
            }
            $bare = app(\App\Services\AI\ElevenLabsHelper::class)->plan($data, 360, []);
            self::assertSame($groups, array_column($bare['chunks'], 'text'));
            $data['lyrics'] = implode("\n", array_slice($groups, 0, 2));
            $this->post('/admin/music-lab/review', $data)->assertSessionHasErrors('lyrics');
        }
        Http::assertSentCount(2);
        self::assertSame(0, Clip::count());
    }

    public function test_music_lab_six_minutes_uses_only_selected_language_and_general_helpers(): void
    {
        config(['ai.elevenlabs.api_key' => 'test-only']);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        $this->get('/admin/music-lab')->assertOk()->assertSee('Portuguese')->assertSee('Spanish')
            ->assertSee('5 minutes')->assertSee('Shrang pronunciation system');
        Http::fake(['https://api.elevenlabs.io/v1/music*' => Http::response(str_repeat('a', 2048), 200, ['Content-Type' => 'audio/mpeg'])]);
        $this->mock(\App\Services\AudioValidationService::class, function ($mock) {
            $mock->makePartial()->shouldReceive('probeMp3')->twice()->andReturn(['duration_seconds' => 360]);
        });
        foreach (['pt' => 'Portuguese', 'es' => 'Spanish'] as $code => $name) {
            $lines = $code === 'pt' ? ['Luz do dia', 'Vem cantar', 'Céu azul', 'Vem cantar']
                : ['Luz del día', 'Ven a cantar', 'Cielo azul', 'Ven a cantar'];
            $review = $this->post('/admin/music-lab/review', [
                'submission' => (string) \Illuminate\Support\Str::uuid(), 'title' => 'Private',
                'provider' => 'elevenlabs', 'language' => $code, 'seconds' => 360,
                'lyrics' => implode("\n", $lines), 'helpers' => [...\App\Services\AI\ElevenLabsHelper::OPTIONS, 'modern_pop'],
            ])->assertOk()->assertSee($name)->assertSee('$0.90')->assertDontSee('Pashto');
            $this->post('/admin/music-lab/make', ['approval' => $review->viewData('approval'), 'confirm' => 'yes'])->assertRedirect();
            $song = \App\Models\MusicLabSong::where('language', $code)->sole();
            self::assertSame('ready', $song->status);
            $json = ElevenLabsProvider::requestJson($song->exposure_key);
            Http::assertSent(fn ($request) => $request->body() === $json);
            $chunks = json_decode($json, true)['composition_plan']['chunks'];
            self::assertSame([10000, 85000, 85000, 85000, 85000, 10000], array_column($chunks, 'duration_ms'));
            foreach ($chunks as $i => $chunk) {
                self::assertSame(["$name vocals", "Modern $name pop arrangement"], $chunk['positive_styles']);
                self::assertArrayNotHasKey('negative_styles', $chunk);
                self::assertSame('high', $chunk['context_adherence']);
                if ($i > 0 && $i < 5) {
                    self::assertSame($lines[$i - 1], explode("\n", $chunk['text'])[1]);
                }
            }
            $this->get(route('admin.music-lab.show', $song))->assertOk()->assertSee($json);
        }
        Http::assertSentCount(2);
        self::assertSame(0, Clip::count());
        self::assertSame(0, MediaAsset::count());
    }

    public function test_music_lab_requires_confirmation_and_keeps_both_lengths_out_of_clips(): void
    {
        config(['ai.elevenlabs.api_key' => 'test-only']);
        $owner = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $member = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $this->actingAs($member)->get('/admin/music-lab')->assertForbidden();
        $this->post('/admin/music-lab/make')->assertForbidden();
        $this->actingAs($owner)->get('/admin/music-lab')->assertOk()->assertSee('Prepare text');
        $this->post('/admin/music-lab/make')->assertSessionHasErrors(['approval', 'confirm']);
        Http::assertNothingSent();
        Http::fake(['https://api.elevenlabs.io/v1/music*' => Http::response(str_repeat('a', 2048), 200, ['Content-Type' => 'audio/mpeg'])]);
        $this->mock(\App\Services\AudioValidationService::class, function ($mock) {
            $mock->makePartial()->shouldReceive('probeMp3')->twice()->andReturn(['duration_seconds' => 60], ['duration_seconds' => 300]);
        });
        foreach ([60 => '$0.15', 300 => '$0.75'] as $seconds => $price) {
            $lyrics = implode("\n", array_map(fn ($n) => "شْپَه $n", range(1, $seconds === 60 ? 4 : 16)));
            $data = [
                'submission' => (string) \Illuminate\Support\Str::uuid(), 'title' => "Private $seconds",
                'provider' => 'elevenlabs', 'language' => 'ps', 'seconds' => $seconds, 'lyrics' => $lyrics,
                'helpers' => array_diff(\App\Services\AI\ElevenLabsHelper::OPTIONS, ['harakat']),
            ];
            $this->actingAs($owner);
            $this->post('/admin/music-lab/review', ['language' => 'en'] + $data)->assertSessionHasErrors('language');
            $approval = $this->post('/admin/music-lab/review', $data)->assertOk()->assertSee($price)->viewData('approval');
            $confirmed = ['approval' => $approval, 'confirm' => 'yes'];
            $this->post('/admin/music-lab/make', $confirmed)->assertRedirect();
            $song = \App\Models\MusicLabSong::where('seconds', $seconds)->sole();
            $this->post('/admin/music-lab/make', $confirmed)->assertRedirect(route('admin.music-lab.show', $song));
            self::assertSame('ready', $song->status);
            self::assertSame($lyrics, $song->source);
            $json = ElevenLabsProvider::requestJson($song->exposure_key);
            $chunks = json_decode($json, true)['composition_plan']['chunks'];
            self::assertSame($seconds * 1000, array_sum(array_column($chunks, 'duration_ms')));
            self::assertLessThanOrEqual(120000, max(array_column($chunks, 'duration_ms')));
            self::assertStringNotContainsString('ْ', $json);
            self::assertStringNotContainsString('conditioning_ref', $json);
            $this->get(route('admin.music-lab.show', $song))->assertOk()->assertSee($json);
            $this->get(route('admin.music-lab.audio', $song))->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
            $this->actingAs($member)->get(route('admin.music-lab.show', $song))->assertForbidden();
            $this->get(route('admin.music-lab.audio', $song))->assertForbidden();
        }
        Http::assertSentCount(2);
        self::assertSame(0, Clip::count());
        self::assertSame(0, MediaAsset::count());
    }

    public function test_lab_link_excludes_existing_clip_and_studio_without_deleting_media(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $clip = Clip::create(['title' => 'Lab only', 'user_id' => $admin->id, 'slug' => 'lab-only', 'visibility' => 'private', 'status' => 'ready']);
        $key = 'audio/fixture.mp3';
        $disk = \Illuminate\Support\Facades\Storage::disk(config('media.private_disk'));
        $disk->put($key, 'private fixture');
        \App\Models\MusicLabSong::create([
            'admin_id' => $admin->id, 'legacy_clip_id' => $clip->id, 'title' => $clip->title, 'language' => 'ps',
            'source' => 'fixture', 'seconds' => 30, 'storage_key' => $key, 'status' => 'ready', 'exposure_key' => hash('sha256', 'fixture'),
        ]);
        self::assertNull(Clip::find($clip->id));
        $this->actingAs($admin)->get(route('studio.show', $clip))->assertNotFound();
        $this->get('/admin/music-lab?section=lab_library')->assertOk()->assertSee('Lab only');
        self::assertSame('private fixture', $disk->get($key));
        Http::assertNothingSent();
    }

    public function test_admin_navigation_preserves_bookmarks_and_all_static_pages(): void
    {
        $redirects = [
            'clips' => 'user-songs/clips',
            'error-messages' => 'jobs/error-messages',
            'gifts' => 'payments/gifts',
            'ai-usage' => 'ai/usage',
            'lyrics-writer' => 'ai/lyrics-writer',
            'support/helper' => 'support/help-articles/helper',
            'pashto-pronunciation' => 'pronunciation/pashto',
            'dari-pronunciation' => 'pronunciation/dari',
        ];
        $this->actingAs(User::factory()->create(['role' => 'user', 'is_active' => true]));
        foreach ($redirects as $old => $new) {
            $this->get('/admin/'.$old)->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        foreach ($redirects as $old => $new) {
            $this->get('/admin/'.$old.'?search=fixture&page=2')
                ->assertRedirect('/admin/'.$new.'?search=fixture&page=2');
        }
        $this->get('/admin/moderation')->assertStatus(301)->assertRedirect('/admin/user-songs');
        foreach ([
            '', '/users', '/analytics', '/notes', '/languages', '/email', '/packages', '/support/messages',
            '/support/help-articles/create', '/settings', '/settings/file-expiry/preview', '/audit-log',
        ] as $path) {
            $this->get('/admin'.$path)->assertOk();
        }
        foreach ([
            ['user-songs', 'user-songs/clips', 'user-songs/reports'],
            ['jobs', 'jobs/error-messages'], ['payments', 'payments/gifts'],
            ['ai', 'ai/usage', 'ai/lyrics-writer'], ['discover'],
            ['support/help-articles', 'support/help-articles/helper'],
            ['pronunciation/pashto', 'pronunciation/dari'],
        ] as $tabs) {
            foreach ($tabs as $current) {
                $response = $this->get('/admin/'.$current)->assertOk();
                if (str_starts_with($current, 'pronunciation/')) {
                    foreach ($tabs as $language) {
                        $response->assertSee('value="'.url('/admin/'.$language).'"', false);
                    }
                    $response->assertSee('value="'.url('/admin/'.$current).'" selected', false);
                    $response->assertSee('data-pashto-tab="dictionary"', false);
                    continue;
                }
                preg_match('/<nav class="(?:admin-tabs|report-menu)".*?<\/nav>/s', $response->getContent(), $nav);
                self::assertSame(1, substr_count($nav[0], 'aria-current="page"'));
                foreach ($tabs as $tab) {
                    self::assertStringContainsString('href="'.url('/admin/'.$tab).'"', $nav[0]);
                }
                self::assertStringContainsString('href="'.url('/admin/'.$current).'" aria-current="page"', preg_replace('/\s+/', ' ', $nav[0]));
            }
        }
    }

    public function test_core_product_feature_routes_and_browser(): void
    {
        $user = User::factory()->create(['email' => 'core-smoke@example.test', 'password' => 'Smoke-password-2026', 'name' => 'Core Smoke', 'is_active' => true, 'credit_balance' => 10000]);
        $admin = User::factory()->create(['email' => 'core-admin@example.test', 'password' => 'Smoke-password-2026', 'is_active' => true, 'role' => 'admin', 'credit_balance' => 8]);
        CreditPackage::query()->create(['name' => 'Smoke package', 'credits' => 100, 'price_cents' => 500, 'currency' => 'USD', 'is_active' => true, 'sort_order' => 1]);
        $secondPackage = CreditPackage::query()->create(['name' => 'Smoke second package', 'credits' => 200, 'price_cents' => 900, 'currency' => 'USD', 'is_active' => true, 'sort_order' => 2]);
        $server = new CoreSmokeServer($this->app, $user, $admin);
        $server->installFakes();
        $this->beforeApplicationDestroyed(fn () => $server->restoreTransport());
        $this->get(route('login'))->assertOk();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'Smoke-password-2026'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
        foreach (['create', 'dashboard', 'discover', 'credits', 'account'] as $name) {
            $this->get(route($name))->assertOk();
        }
        $this->patch(route('account.profile'), ['name' => 'Core Smoke saved', 'email' => $user->email])->assertRedirect();
        $this->assertSame('Core Smoke saved', $user->fresh()->name);
        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
        $this->actingAs($admin);
        foreach (['admin.dashboard', 'admin.jobs.index', 'admin.clips.index', 'admin.settings.index'] as $name) {
            $this->get(route($name))->assertOk();
        }
        Auth::logout();
        Http::assertNothingSent();
        echo "PASS PHP: login/logout, Create/My Clips/Discover/Credits/Account, profile save, Admin pages\n";
        if (getenv('SHRANG_CORE_SMOKE_BROWSER') !== '1') {
            return;
        }
        // The pricing browser uses an admin to buy a song at the regular member rate.
        DB::table("admin_settings")->updateOrInsert(["key" => \App\Services\OwnerSongs::CREATE], ["value"=>"off","cast"=>"string","label"=>"Paid song smoke"]);
        app(\App\Services\AdminSettingsService::class)->flush(\App\Services\OwnerSongs::CREATE);
        \Illuminate\Support\Facades\Route::get('/__smoke/legal/{enabled}', function (string $enabled) {
            $key = \App\Services\LegalSettings::LIVE;
            DB::table('admin_settings')->updateOrInsert(['key' => $key], [
                'value' => $enabled, 'cast' => 'bool', 'label' => 'Smoke legal pages',
            ]);
            app(\App\Services\AdminSettingsService::class)->flush($key);

            return response('OK');
        })->whereIn('enabled', ['0', '1']);
        \Illuminate\Support\Facades\Route::get('/__smoke/home-urdu/{enabled}', function (string $enabled) use ($admin) {
            app(\App\Services\LanguageService::class)->setInterfaceEnabled('ur', $enabled === '1', $admin->id);

            return response('OK');
        })->whereIn('enabled', ['0', '1']);
        \Illuminate\Support\Facades\Route::get('/__smoke/pricing-locales/{enabled}', function (string $enabled) use ($admin) {
            foreach (['ar', 'ps'] as $locale) {
                app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, $enabled === '1', $admin->id);
            }

            return response('OK');
        })->whereIn('enabled', ['0', '1']);
        $this->instance(\App\Services\TurnstileVerifier::class, new class extends \App\Services\TurnstileVerifier
        {
            public function passes(mixed $token, ?string $ip, ?string $action = null): bool
            {
                return $token === 'smoke-signup';
            }
        });
        // The loopback browser shares one IP across all six independent signups.
        \Illuminate\Support\Facades\RateLimiter::for('registration', fn () => \Illuminate\Cache\RateLimiting\Limit::perMinute(10));
        \Illuminate\Support\Facades\Route::get('/__smoke/pricing-verification/{enabled}', function (string $enabled) {
            $key = \App\Services\EmailVerificationPolicy::MASTER;
            DB::table('admin_settings')->updateOrInsert(['key' => $key], ['value' => $enabled, 'cast' => 'bool', 'label' => 'Smoke verification']);
            app(\App\Services\AdminSettingsService::class)->flush($key);

            return response('OK');
        })->whereIn('enabled', ['0', '1']);
        // Signed local link for the existing verification step. No external mail transport.
        \Illuminate\Support\Facades\Route::get('/__smoke/verify-signup', function () {
            $user = User::where('email', request()->query('email'))->firstOrFail();

            return redirect()->to(\Illuminate\Support\Facades\URL::temporarySignedRoute('verification.verify', now()->addMinutes(5), [
                'id' => $user->id,
                'hash' => sha1($user->getEmailForVerification()),
            ]));
        });
        $testProfile = User::factory()->create([
            'name' => 'Profile fixture', 'email' => 'profile@example.test', 'is_active' => true,
            'role' => 'user', 'credit_balance' => 20, 'is_test' => true, 'email_verified_at' => null,
            'signup_country' => 'CA', 'main_song_language' => 'ps',
        ]);
        $result = $server->run();
        $this->assertSame(20, $testProfile->refresh()->credit_balance);
        $this->assertTrue($testProfile->is_active);
        $this->assertTrue($testProfile->is_test);
        file_put_contents((getenv('SHRANG_CORE_SMOKE_LOG') ?: sys_get_temp_dir().'/shrang-core-browser.log').'.jobs.json', GenerationJob::get(['job_class', 'status', 'progress_stage', 'error_message'])->toJson());
        $this->assertSame(0, $result, 'Core browser smoke failed; see itemized PASS/FAIL output.');
        // The four Discover fixtures have completed jobs but never call a worker or reserve credits.
        $examples = Clip::whereIn('slug', ['example-ps', 'example-fa', 'example-ur', 'example-ar'])->pluck('id');
        $done = GenerationJob::where('status', 'done');
        $this->assertSame(4, (clone $done)->whereIn('clip_id', $examples)->count());
        $this->assertSame(17, $done->whereNotIn('clip_id', $examples)->count());
        $this->assertSame(12, CreditTransaction::where('type', 'debit')->count());
        $this->assertSame(4, GenerationJob::whereNotNull('parent_generation_job_id')->where('credits_charged', 0)->count());
        $this->assertSame(12, DB::table('credit_reservations')->count());
        $this->assertSame(0,(int)CreditTransaction::where('reason','reel_generation')->sum('amount'));
        $this->assertSame(12,(int)CreditTransaction::where('reason','bed_music_generation')->sum('amount'));
        $this->assertSame(24,(int)CreditTransaction::where('reason','song_generation')->sum('amount'));
        $this->assertSame(12,(int)CreditTransaction::where('reason','cover_generation')->sum('amount'));
        $this->assertSame(48,(int)CreditTransaction::where('type','debit')->sum('amount'));
        // Six separate guest buyers plus the same member resuming the same open pack across tabs and languages.
        $this->assertSame(7, PaymentOrder::where('status', 'pending')->count());
        $this->assertSame(7, PaymentOrder::where('status', 'pending')->distinct()->count('user_id'));
        $this->assertSame(6, PaymentOrder::where('credit_package_id', $secondPackage->id)->count());
        $this->assertSame(0, CreditTransaction::where('type', 'credit')->where('reason', '!=', 'signup_bonus')->count());
        $this->assertSame(0, PaymentOrder::where('status', 'paid')->count());
        Http::assertNothingSent();
        echo "PASS PHP: real worker output/billing paths with fake providers; no paid orders or external HTTP\n";
    }

    public function test_conversion_journey(): void
    {
        if (! getenv('SHRANG_CONVERSION')) {
            foreach (array_keys(config('interface.locales')) as $locale) {
                $this->assertSame(array_keys(require resource_path('lang/en/conversion.php')),
                    array_keys(require resource_path('lang/'.$locale.'/conversion.php')));
            }
            return;
        }
        $user = User::factory()->create(['email' => 'core-smoke@example.test', 'password' => 'Smoke-password-2026', 'name' => 'Core Smoke', 'is_active' => true, 'credit_balance' => 4]);
        $admin = User::factory()->create(['email' => 'core-admin@example.test', 'password' => 'Smoke-password-2026', 'is_active' => true, 'role' => 'admin']);
        $scenario = getenv('SHRANG_CONVERSION');
        if (in_array($scenario,['edge','privacy'],true)) {
            User::factory()->create(['email' => 'other-smoke@example.test', 'password' => 'Smoke-password-2026', 'name' => 'Core Smoke', 'is_active' => true, 'credit_balance' => 4]);
            foreach ([['Mini',30,149],['Starter',70,299],['Creator',200,799],['Pro',450,1699]] as $i=>[$name,$credits,$price]) {
                CreditPackage::query()->create(compact('name','credits')+['price_cents'=>$price,'currency'=>'USD','is_active'=>true,'sort_order'=>$i+1]);
            }
        } else {
            CreditPackage::query()->create(['name' => 'Smoke package', 'credits' => 100, 'price_cents' => 500, 'currency' => 'USD', 'is_active' => true, 'sort_order' => 1]);
            $secondPackage = CreditPackage::query()->create(['name' => 'Smoke second package', 'credits' => 200, 'price_cents' => 900, 'currency' => 'USD', 'is_active' => true, 'sort_order' => 2]);
        }
        $server = new CoreSmokeServer($this->app, $user, $admin);
        $server->installFakes();
        $this->beforeApplicationDestroyed(fn () => $server->restoreTransport());

        foreach (array_keys(config('interface.locales')) as $locale) {
            app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, true, $admin->id);
        }
        config(['analytics.google_measurement'=>true]);
        $clip = \App\Models\Clip::where('slug', 'core-smoke-homepage')->firstOrFail();
        $clip->update(['title'=>'Evening rain']);
        $clip->mediaAssets()->where('type','song_audio')->update(['duration_seconds'=>180]);
        \Illuminate\Support\Facades\Route::get('/__smoke/case/{locale}/{balance}', function ($locale, $balance) use ($user, $clip) {
            $user->refresh()->update(['preferred_language'=>$locale, 'credit_balance'=>(int)$balance]);
            return response()->json(['studio'=>route('studio.show', $clip, false)]);
        });
        \Illuminate\Support\Facades\Route::get('/__smoke/paid', function () use ($user) {
            $order = \App\Models\PaymentOrder::where('user_id', $user->id)->where('status','pending')->get()->last();
            $action = app(\App\Actions\TopUpCreditsAction::class);
            $intent = 'pi_'.\Illuminate\Support\Str::random();
            $action->execute($intent, $order->stripe_payment_intent_id);
            $action->execute($intent, $order->stripe_payment_intent_id);
            return redirect()->route('credits', ['success'=>1, 'order'=>$order->id]);
        });
        \Illuminate\Support\Facades\Route::get('/__smoke/orders', function () use ($user) {
            $orders = \App\Models\PaymentOrder::where('user_id', $user->id)->get();
            return response()->json(['count'=>$orders->count(),'paid'=>$orders->where('status','paid')->count(),
              'jobs'=>\App\Models\GenerationJob::where('user_id',$user->id)->count(),
              'pending'=>$orders->where('status','pending')->last()?->id]);
        });
        \Illuminate\Support\Facades\Route::get('/__smoke/expire', function () use ($user) {
            $o=\App\Models\PaymentOrder::where('user_id',$user->id)->where('status','pending')->get()->last();
            $o->update(['status'=>'failed','stripe_response'=>['checkout_outcome'=>'expired_unpaid']]);
            return response()->json(['expired'=>$o->fresh()->checkoutNotCompleted()]);
        });
        $script = match ($scenario) {
            'edge' => 'EdgeJourney.py',
            'privacy' => 'PrivacyJourney.py',
            default => 'Conversion.test.py',
        };
        if ($scenario === 'edge') {
            $dictionary = app(\App\Services\Pashto\WordDictionary::class);
            $dictionary->save('شپه', 'شُپَه');
        }
        $this->assertSame(0, $server->run('tests/Frontend/'.$script));
        if ($scenario === 'edge') {
            $entry = $dictionary->lookup('شپه')['شپه'];
            $this->assertSame('admin', $entry['source']);
            $this->assertSame('شُپَه', $entry['marked']);
        }
        if (getenv('SHRANG_CONVERSION') === 'after') {
            $this->assertDatabaseCount('payment_orders', 4);
            $this->assertSame(4, \App\Models\PaymentOrder::where('status','paid')->count());
        }
        Http::assertNothingSent();
    }
}
