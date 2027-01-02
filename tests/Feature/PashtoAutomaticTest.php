<?php

namespace Tests\Feature;

use App\Jobs\GenerateSongJob;
use App\Models\AdminSetting;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\Pashto\Automatic;
use App\Services\Pashto\Inspiration;
use App\Services\Pashto\ManualMusic;
use App\Services\Pashto\OpenMusic;
use App\Services\Pashto\SongPronunciation;
use App\Services\PromptService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class PashtoAutomaticTest extends TestCase
{
    private const READING = ['theme' => 'protest', 'world' => 'Afghan', 'energy' => 'high', 'speaker' => 'unknown', 'form' => 'free',
        'poemForm' => 'free', 'subject' => 'protest', 'feeling' => 'hope', 'intensity' => 'strong', 'character' => 'modern',
        'best' => 'modern_emotional', 'second' => 'modern_ghazal', 'equalFit' => false];

    private const WORDS = "د سهار رڼا\nپه باغ کې ګلونه\n\nد سیند څپې\nد غرونو لارې";

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (! str_ends_with($path, 'add_uploaded_video_to_media_assets_type.php')) {
                (require $path)->up();
            }
        }
        Http::preventStrayRequests();
        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now(), 'credit_balance' => 500]);
        $this->actingAs($admin);
        $settings = app(AdminSettingsService::class);
        $settings->setPashtoFour('admins', $admin->id);
        AdminSetting::updateOrCreate(['key' => AdminSettingsService::NEW_VOICE_CHOICES], ['value' => 'preview', 'group' => 'ai', 'label' => 'Voices', 'cast' => 'string', 'updated_by' => $admin->id]);
        $settings->savePashtoPronunciation(array_fill_keys([30, 60, 180], true), 'eastern', $admin->id);
    }

    public function test_scope_switches_and_ties(): void
    {
        $this->get(route('create'))->assertOk()->assertSee('free_music')->assertSee('voice_only');
        $this->get('/admin/jobs')->assertOk()->assertSee('Automatic may choose this style');
        $this->get('/admin/jobs/automatic')->assertNotFound();
        $this->assertEqualsCanonicalizing(OpenMusic::REFERENCE_STYLES, Automatic::allowed());
        $this->post('/admin/jobs/automatic', ['styles' => ['free_music']])->assertSessionHasErrors('styles.0');
        $this->post('/admin/jobs/automatic', ['styles' => ['patriotic']])->assertSessionHasNoErrors();
        self::assertSame(['patriotic'], Automatic::allowed());
        self::assertSame('modern_ghazal', PromptService::styleForReuse('fast_ghazal', auth()->user(), 'ps'));
        self::assertSame('', PromptService::styleForReuse('romantic', auth()->user(), 'ps'));
        $pick = fn ($r) => Automatic::decide($r, self::WORDS, OpenMusic::REFERENCE_STYLES, ['modern_emotional']);
        self::assertSame('modern_emotional', $pick(self::READING)['chosen']);
        self::assertSame('modern_ghazal', $pick(['equalFit' => true] + self::READING)['chosen']);
        self::assertSame('fallback', $pick([])['reason']);
        self::assertSame('fallback', $pick(['best' => 'free_music'] + self::READING)['reason']);
        $this->actingAs(User::factory()->create(['role' => 'user', 'is_active' => true]))->get(route('create'))->assertDontSee('free_music');
        foreach (Automatic::SIMPLE as $key) {
            self::assertTrue(PromptService::restrictedStyle($key, auth()->user(), 'ps'));
        }
    }

    public function test_identical_manual_and_automatic_requests(): void
    {
        config(['ai.gemini.api_key' => 'synthetic', 'ai.pashto.openai_enabled' => true, 'ai.pashto.providers' => ['main' => 'openai', 'backup' => 'gemini'], 'ai.pashto.openai_key' => 'synthetic']);
        $reading = self::READING;
        Http::fake(['https://api.openai.com/*' => fn ($r) => Http::response(['output' => [['content' => [['text' => json_encode(['marked_lyrics' => $r['input']])]]]]]),
            '*/v1beta/models/*' => function () use (&$reading) {
                return Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode($reading)]]]]]]);
            },
            '*/v1beta/interactions' => Http::response(['error' => ['code' => 'INVALID_ARGUMENT']], 400)]);
        foreach ([OpenMusic::STYLE => self::WORDS, 'modern_ghazal' => "د شنو ونو سیوری ښکلی دی\nزما د کلي نوم خوږ دی\nپه غره کې واوره ورېږي\nد سهار باد هم خوږ دی"] as $key => $words) {
            $reading['best'] = $key;
            $reading['second'] = $key === OpenMusic::STYLE ? 'modern_ghazal' : OpenMusic::STYLE;
            foreach (['new', 'approved'] as $version) {
                app(\App\Services\SongControls::class)->save('ps_versions.'.$key, $version, 'new', auth()->id());
                $pair = [];
                foreach (['', $key] as $style) {
                    $this->post(route('create.song'), ['visibility' => 'private', 'submission_token' => (string) Str::uuid(), 'language' => 'ps',
                        'song_length' => 180, 'style' => $style, 'voice' => 'female', 'lyrics' => $words])->assertSessionHasNoErrors();
                    $job = GenerationJob::whereStatus('pending')->where('job_class', GenerateSongJob::class)->sole();
                    // Replay with identical instrument shuffling and history.
                    mt_srand(1);
                    app()->call([Queue::pushed(GenerateSongJob::class)->last(), 'handle']);
                    mt_srand();
                    $meta = $job->refresh()->request_metadata;
                    self::assertSame($key, $meta['style']);
                    self::assertSame($style === '', isset($meta['automatic']));
                    $pair[] = $meta['song_outbound_attempts'][0]['prompt'];
                }
                self::assertTrue($pair[0] === $pair[1], $key);
                foreach ([ManualMusic::PRONUNCIATION, ManualMusic::COMPOSE] as $instruction) {
                    self::assertSame($version === 'new' ? 1 : 0, substr_count($pair[0], $instruction));
                }
                self::assertStringNotContainsString('Possible inspiration', $pair[0]);
                $lyrics[$version] = explode("Lyrics:\n", $pair[0], 2)[1];
            }
            self::assertTrue($lyrics['new'] === $lyrics['approved']);
        }
    }

    public function test_shared_pronunciation_and_minimal_requests(): void
    {
        config(['ai.gemini.api_key' => 'synthetic', 'ai.pashto.openai_enabled' => true, 'ai.pashto.providers' => ['main' => 'openai', 'backup' => 'gemini'], 'ai.pashto.openai_key' => 'synthetic']);
        Http::fake(['https://api.openai.com/*' => fn ($r) => Http::response(['output' => [['content' => [['text' => json_encode(['marked_lyrics' => $r['input']])]]]]]),
            '*/v1beta/models/*' => Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode(self::READING)]]]]]]),
            '*/v1beta/interactions' => Http::response(['error' => ['code' => 'INVALID_ARGUMENT']], 400)]);
        $styles = ['', ...Automatic::SIMPLE, ...array_diff(Automatic::STYLES, ['sitar_mangay', 'modern_tappa'])];
        foreach ($styles as $style) {
            $this->post(route('create.song'), ['visibility' => 'private', 'submission_token' => (string) Str::uuid(), 'language' => 'ps',
                'song_length' => 180, 'style' => $style, 'voice' => 'female', 'lyrics' => self::WORDS])->assertSessionHasNoErrors();
            $job = GenerationJob::whereStatus('pending')->where('job_class', GenerateSongJob::class)->sole();
            $task = Queue::pushed(GenerateSongJob::class)->last();
            app()->call([$task, 'handle']);
            $job->refresh();
            $meta = $job?->request_metadata;
            self::assertTrue(isset($meta['pashto_singing'],$meta['pronunciation']), $style.' missing shared preparation');
            if (in_array($style, Automatic::SIMPLE, true)) {
                $sent = $meta['song_outbound_attempts'][0]['prompt'];
                $words = $meta['pashto_singing']['sung_lines'];
                $expected = Automatic::minimal($style, 180, 'female', '', $words);
                if ($style === 'voice_only') {
                    $expected = str_replace("\n\n".$words, "\n".ManualMusic::PRONUNCIATION."\n\n".$words, $expected);
                }
                self::assertTrue($sent === $expected);
                self::assertStringContainsString("\n\n", $meta['pashto_singing']['sung_lines']);
                self::assertArrayNotHasKey('music_library', $meta);
            }
        }
    }

    public function test_lengths_and_admin_switches(): void
    {
        config(['ai.gemini.api_key' => 'synthetic', 'ai.pashto.openai_enabled' => true, 'ai.pashto.providers' => ['main' => 'openai', 'backup' => 'gemini'], 'ai.pashto.openai_key' => 'synthetic']);
        Http::fake(['https://api.openai.com/*' => fn ($r) => Http::response(['output' => [['content' => [['text' => json_encode(['marked_lyrics' => $r['input']])]]]]]),
            '*/v1beta/models/*' => Http::response([], 400),
            '*/v1beta/interactions' => Http::response(['error' => ['code' => 'INVALID_ARGUMENT']], 400)]);
        foreach (['', ...Automatic::SIMPLE] as $style) {
            foreach ([60, 180, 240, 300] as $index => $seconds) {
                foreach ([1, 0] as $on) {
                    $voice = ['male', 'female', 'duet', 'choir'][$index];
                    $this->post(route('create.song'), ['visibility' => 'private', 'submission_token' => (string) Str::uuid(), 'language' => 'ps', 'language_choice' => 'ps',
                        'song_length' => $seconds, 'style' => $style, 'voice' => $voice, 'lyrics' => self::WORDS, 'pronounce' => $on])->assertSessionHasNoErrors();
                    $job = GenerationJob::whereStatus('pending')->where('job_class', GenerateSongJob::class)->sole();
                    app()->call([Queue::pushed(GenerateSongJob::class)->last(), 'handle']);
                    $meta = $job->refresh()->request_metadata;
                    self::assertSame(! $on, $meta['pronunciation_off'] ?? false);
                    self::assertSame((bool) $on, isset($meta['pashto_singing']));
                    if (! $style) {
                        self::assertSame('fallback', $meta['automatic']['reason']);
                    } else {
                        self::assertSame($style, $meta['style']);
                        self::assertCount(1, $meta['song_outbound_attempts']);
                        self::assertTrue(str_contains($meta['song_outbound_attempts'][0]['prompt'], "Length: $seconds seconds.\nVoice: $voice."));
                    }
                }
            }
        }
        $this->get('/admin/jobs')->assertOk()->assertSee('Pronunciation off (Admin switch)');
    }

    public function test_pashto_provider_guard_requires_preparation_for_every_style(): void
    {
        foreach (['', ...Automatic::SIMPLE, ...Automatic::STYLES, ...PromptService::PASHTO_CHOICES] as $style) {
            $decision = new SongPronunciation(self::WORDS, 'ps', 180, true, []);
            self::assertTrue($decision->enabled);
            try {
                SongPronunciation::requirePreparation(['language' => 'ps', 'lyrics' => self::WORDS, 'style' => $style, 'pronunciation' => $decision]);
                self::fail("Unprepared style passed: $style");
            } catch (\LogicException $error) {
                self::assertStringContainsString('without pronunciation preparation', $error->getMessage());
            }
        }
    }

    public function test_review_is_only_for_its_owner(): void
    {
        $dir = storage_path('app/private');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $file = $dir.'/automatic-review.json';
        self::assertFileDoesNotExist($file);
        $proof = ['rows' => [['line' => 'sample'] + Automatic::decide(self::READING, self::WORDS, OpenMusic::REFERENCE_STYLES, [])],
            'examples' => ['free_music' => ['demo']]];
        try {
            file_put_contents($file, json_encode($proof + ['owner' => 'another']));
            $this->get('/admin/jobs/automatic')->assertNotFound();
            file_put_contents($file, json_encode($proof + ['owner' => auth()->id()]));
            $this->get('/admin/jobs/automatic')->assertOk()->assertSee('sample')->assertSee('demo')->assertSee('Shrang chose');
            touch($file, time() - 8 * 86400);
            clearstatcache();
            $this->get('/admin/jobs/automatic')->assertNotFound();
        } finally {
            unlink($file);
        }
    }

    public function test_voice_only_cards_stay_visible_in_both_directions(): void
    {
        $user = auth()->user();
        $clip = Clip::create(['user_id' => $user->id, 'title' => 'سهار', 'lyrics_input' => self::WORDS, 'language' => 'ps', 'script_direction' => 'rtl', 'status' => 'ready', 'visibility' => 'private', 'slug' => 'sample']);
        $job = GenerationJob::create(['user_id' => $user->id, 'clip_id' => $clip->id, 'job_class' => GenerateSongJob::class, 'status' => 'done',
            'request_metadata' => ['style' => 'voice_only', 'voice' => 'female']]);
        MediaAsset::create(['clip_id' => $clip->id, 'user_id' => $user->id, 'generation_job_id' => $job->id, 'type' => 'song_audio', 'storage_disk' => 'media_private',
            'storage_key' => 'audio/sample.mp3', 'mime_type' => 'audio/mpeg', 'file_size_bytes' => 2048, 'duration_seconds' => 60, 'is_primary' => true, 'is_temp' => false, 'lifecycle_status' => 'ready']);
        foreach (['en', 'ps'] as $locale) {
            $this->withSession(['interface_preview' => $locale]);
            $response = $this->get(route('studio.show', $clip))->assertOk();
            self::assertSame(3, substr_count($response->getContent(), __('automatic.no_music')));
        }
    }

    public function test_wedding_recordings_and_final_requests(): void
    {
        config(['ai.gemini.api_key' => 'synthetic']);
        $inputs = [];
        Http::fake([
            '*/v1beta/interactions' => function ($request) use (&$inputs) {
                $inputs[] = $request['input'];

                return Http::response([], count($inputs) === 4 ? 415 : 401);
            },
            '*' => Http::response([], 400),
        ]);
        $plain = 'Loud, joyful Pashto wedding party song, sung in Pashto, made for dancing, with dhol, daira, tabla, harmonium, rubab, flute, keyboard, bass and hand claps, at about 130 BPM. Full energy and fast, driving drums from the first second to the last. Between the verses the singing stops and the whole band plays a lively dance break. Free, joyful, full-voiced singing from the heart, like a singer at a real wedding party, riding on the beat. {GUESTS}';
        $guided = 'Loud, joyful Pashto wedding party song, sung in Pashto, made for dancing, in the style of this recording. Take its speed, drum groove, instruments and party energy, and make a new melody. Full energy and fast, driving drums from the first second to the last. Between the verses the singing stops and the whole band plays a lively dance break. Free, joyful, full-voiced singing from the heart, like a singer at a real wedding party, riding on the beat. {GUESTS}';
        $path = storage_path('framework/testing/'.Str::uuid());
        app()->useStoragePath($path);
        $library = app(\App\Services\MusicLibrary::class);
        try {
            foreach ([null, 'first', 'second', 'first', 'second'] as $i => $id) {
                if ($i === 1) {
                    foreach (['first' => 2, 'second' => 6] as $key => $start) {
                        $dir = $library->root().'/'.$key;
                        \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
                        (new \Symfony\Component\Process\Process(['ffmpeg', '-v', 'error', '-f', 'lavfi', '-i',
                            "sine=frequency=4{$start}0:duration=38", "$dir/music.mp3"]))->mustRun();
                        $library->change(function (&$catalog) use ($key, $start) {
                            $catalog['pieces'][$key] = ['name' => "Test $key", 'mode' => 'style', 'style' => 'wedding_song',
                                'state' => 'approved', 'on' => true, 'seconds' => 38, 'start' => $start];
                        });
                    }
                }
                if ($i === 4) {
                    $library->change(function (&$catalog) {
                        $catalog['pieces']['second']['mode'] = 'direct';
                    });
                }
                $before = count($inputs);
                $this->post(route('create.song'), [
                    'visibility' => 'private', 'submission_token' => (string) Str::uuid(),
                    'language' => 'ps', 'language_choice' => 'ps', 'song_length' => 60,
                    'style' => 'wedding_song', 'voice' => 'duet', 'lyrics' => self::WORDS, 'pronounce' => 1,
                ])->assertSessionHasNoErrors();
                $job = GenerationJob::whereStatus('pending')->where('job_class', GenerateSongJob::class)->sole();
                app()->call([Queue::pushed(GenerateSongJob::class)->last(), 'handle']);
                $meta = $job->refresh()->request_metadata;
                self::assertCount($before + ($i === 3 ? 2 : 1), $inputs);
                $input = $inputs[$before];
                if ($id) {
                    $choice = $meta['music_library'];
                    self::assertSame([$id, $id === 'first' ? 2 : 6], [$choice['id'], $choice['start']]);
                    self::assertTrue($input[1]['data'] === $library->excerpt($choice, 60));
                }
                $text = $id ? $input[0]['text'] : $input;
                self::assertTrue($text === $meta['song_outbound_attempts'][0]['prompt']);
                if ($i === 4) {
                    self::assertTrue(str_contains($text, '205 BPM') && str_contains($text, ManualMusic::PRONUNCIATION));
                    continue;
                }
                $singer = ManualMusic::singer('wedding_song', $meta['performance']);
                $words = $meta['pashto_singing']['sung_lines'];
                $form = OpenMusic::HINTS[OpenMusic::arrange(self::WORDS, self::WORDS, null)['form']];
                self::assertSame('Follow the meaning of the words.', $form);
                self::assertSame('A man and a woman sing together.', $singer);
                $expected = fn ($music) => str_replace('{GUESTS}', 'The guests clap along.', $music)
                    ."\n$form\nSing only the written lines. End soon after the last line.\nAbout 60 seconds.\n$singer\n".ManualMusic::PRONUNCIATION."\n\nLyrics:\n$words";
                self::assertTrue($text === $expected($id ? $guided : $plain));
                if ($i === 3) self::assertTrue(end($inputs) === $expected($plain));
                $header = explode("\n\nLyrics:", $i === 3 ? end($inputs) : $text)[0];
                self::assertTrue(ManualMusic::sent($meta) === $header);
                $page = $this->get('/admin/jobs')->assertOk()->getContent();
                self::assertTrue(str_contains($page, e($header)));
                if ($id) self::assertTrue(str_contains($page, "Test $id"));
            }
        } finally {
            \Illuminate\Support\Facades\File::deleteDirectory($path);
        }
    }

    public function test_manual_styles(): void
    {
        config(['ai.gemini.api_key' => 'synthetic', 'ai.pashto.openai_enabled' => true, 'ai.pashto.providers' => ['main' => 'openai', 'backup' => 'gemini'], 'ai.pashto.openai_key' => 'synthetic']);
        $sent = null;
        Http::fake(['https://api.openai.com/*' => fn ($r) => Http::response(['output' => [['content' => [['text' => json_encode(['marked_lyrics' => $r['input']])]]]]]),
            '*/v1beta/models/*' => Http::response([], 400),
            '*/v1beta/interactions' => function ($request) use (&$sent) {
                $sent = $request['input'];

                return Http::response(['error' => ['code' => 'INVALID_ARGUMENT']], 400);
            }]);

        $settings = app(AdminSettingsService::class);
        $settings->saveLyricWordLimits(['tappa' => 7], auth()->id());
        $key = \App\Services\SongControls::KEY;
        AdminSetting::updateOrCreate(['key' => $key], ['value' => json_encode(['intro' => [60 => 1, 180 => 2]]),
            'group' => 'ai', 'label' => 'Opening', 'cast' => 'json', 'updated_by' => auth()->id()]);
        $settings->flush($key);
        $pairs = implode("\n\n", array_map(fn ($i) => "د زړه غمونه لاړل $i\nزما د کلي په باغ کې ګلونه غوړېدلي $i", range(1, 9)));
        $poems = [
            "په شنه دښته کې باران شو\nد سیند غږ له غره راځي\n\nد سپرلي بادونه راغلل\nپه بڼونو کې ګلونه خاندې",
            "د کلي پر بام رڼا ده\nد چینې اوبه بهېږي\nد غره پر سر واوره ده\nد لمر وړانګې ځلېږي",
            "زما د کلي رڼا ده!\nد سیند غږ له غره راځي\nپه شنه دښته کې باران شو\nزما د کلي رڼا ده؟",
            "[Verse]\nپه شنه (دښته) کې باران شو\nد سیند غږ (د سیند غږ)\n\n[Verse 2]\nد سپرلي بادونه راغلل (های)\nد کلي پر بام رڼا ده",
        ];
        foreach (ManualMusic::TEXT as $style => $music) {
            $tappa = \App\Services\Pashto\SongShape::isTappa($style);
            foreach ([60, 180, 240, 300] as $index => $seconds) {
                foreach (['male', 'female', 'duet', 'choir'] as $i => $voice) {
                    foreach ([true, false] as $on) {
                        $words = $tappa ? $pairs : $poems[($i + $index) % 4];
                        $sent = null;
                        $this->post(route('create.song'), [
                            'visibility' => 'private', 'submission_token' => (string) Str::uuid(),
                            'language' => 'ps', 'language_choice' => 'ps', 'song_length' => $seconds,
                            'style' => $style, 'voice' => $voice, 'lyrics' => $words, 'pronounce' => (int) $on,
                            'creative_direction' => $voice === 'female' ? 'joyful piano' : '',
                        ])->assertSessionHasNoErrors();
                        $job = GenerationJob::whereStatus('pending')->where('job_class', GenerateSongJob::class)->sole();
                        app()->call([Queue::pushed(GenerateSongJob::class)->last(), 'handle']);
                        $meta = $job->refresh()->request_metadata;
                        $out = $meta['song_outbound_attempts'][0] ?? null;
                        self::assertNotNull($out, "$style $seconds $voice");
                        self::assertSame($style, $meta['style']);
                        self::assertTrue(is_string($sent) && $sent === $out['prompt']);
                        self::assertSame($on, isset($meta['pashto_singing']));
                        self::assertFalse($meta['performance']['grief']);
                        self::assertFalse(\Illuminate\Support\Facades\Context::hasHidden('manual_poem'));
                        self::assertSame(1, substr_count($sent, "\n\nLyrics:\n"));
                        [$header, $body] = explode("\n\nLyrics:\n", $sent, 2);
                        self::assertTrue($body === $out['lyrics']);
                        self::assertTrue(ManualMusic::sent($meta) === $header);
                        self::assertTrue(str_ends_with($header, ManualMusic::PRONUNCIATION));
                        self::assertSame(1, substr_count($header, ManualMusic::PRONUNCIATION));
                        self::assertSame($style === 'wedding_song' ? 0 : 1, substr_count($header, ManualMusic::COMPOSE));
                        $refrain = !$tappa && $words === $poems[2];
                        $expected = str_replace('{GUESTS}', $refrain ? "The guests clap and join in the poem's own refrain." : 'The guests clap along.', $music);
                        self::assertTrue(str_starts_with($header, $expected."\n"));
                        self::assertSame(1, substr_count($header, $expected));
                        self::assertSame($refrain, str_contains($header, ManualMusic::REFRAIN));
                        self::assertSame(str_contains($body, '['), str_contains($header, 'Do not sing the labels in brackets.'));
                        self::assertFalse((bool) preg_match('/Use the full|exactly \d+ seconds?|grieving|subdued|Follow the section labels|A refrain is repeated poetry|surnai|trumpet|saxophone/i', $header));
                        if ($style !== 'wedding_song') self::assertFalse((bool) preg_match('/BPM|flute/i', $header));
                        if ($style === 'wedding_song') {
                            self::assertSame(1, substr_count($header, 'Loud, joyful Pashto wedding party song, sung in Pashto, made for dancing,'));
                            self::assertStringContainsString('130 BPM', $header);
                            self::assertStringContainsString('flute', $header);
                        }
                        $singer = ManualMusic::singer($style, $meta['performance']);
                        self::assertTrue(str_contains($sent, "About $seconds seconds.\n$singer\n"));
                        self::assertSame($voice === 'female', str_contains($header, 'Creative direction: joyful piano'));
                        if ($tappa) {
                            self::assertSame($voice === 'duet', str_contains($header, 'alternate whole tappas'));
                            self::assertSame($voice === 'choir', str_contains($header, 'together'));
                            self::assertSame(str_contains($body, '[Call]'), str_contains($header, 'Sing the [Call] once, freely, just before the next tappa.'));
                            $count = $on && $seconds <= 180 ? ($seconds === 60 ? 3 : ($style === 'tappa' ? 7 : 8)) : 0;
                            self::assertSame($count, substr_count($body, '[Tappa '));
                        } else {
                            $marked = $meta['pashto_singing']['sung_lines'] ?? $words;
                            self::assertTrue($body === ManualMusic::parentheses($marked));
                            self::assertSame(substr_count($words, '['), substr_count($body, '['));
                            self::assertSame($style !== 'attan_wedding', str_contains($header, 'End soon after the last line.'));
                        }
                    }
                }
            }
        }
        $this->get('/admin/jobs')->assertOk()->assertSee('<details data-performance>', false);
    }

    public function test_logari_uses_its_own_recordings(): void
    {
        $storage = storage_path();
        $path = storage_path('framework/testing/'.Str::uuid());
        app()->useStoragePath($path);
        $library = app(\App\Services\MusicLibrary::class);
        try {
            $library->change(function (&$catalog) {
                foreach (['a' => 'logari', 'b' => 'attan_wedding', 'c' => 'logari'] as $id => $style) {
                    $catalog['pieces'][$id] = ['style' => $style, 'state' => 'approved', 'on' => true,
                        'mode' => 'style', 'name' => $id, 'start' => 3, 'seconds' => 36];
                }
            });
            foreach (['a', 'c', 'a'] as $id) {
                self::assertSame($id, $library->choose('logari', true)['id']);
            }
        } finally {
            app()->useStoragePath($storage);
            \Illuminate\Support\Facades\File::deleteDirectory($path);
        }
    }

    public function test_logari_uses_one_reading_and_respects_the_sound_description(): void
    {
        config(['ai.gemini.api_key' => 'synthetic']);
        $reads = 0;
        $sent = [];
        Http::fake([
            '*/v1beta/models/*' => function ($request) use (&$reads) {
                if (isset($request['generationConfig']['responseSchema']['properties']['theme'])) $reads++;
                $reading = ['moods' => ['joy'], 'theme' => 'joy'] + self::READING;
                return Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => [
                    'parts' => [['text' => json_encode($reading)]],
                ]]]]);
            },
            '*/v1beta/interactions' => function ($request) use (&$sent) {
                $sent[] = $request['input'];
                return Http::response([], 401);
            },
            '*' => Http::response([], 400),
        ]);
        foreach (['', 'Quiet flute'] as $i => $sound) {
            $this->post(route('create.song'), [
                'visibility' => 'private', 'submission_token' => (string) Str::uuid(),
                'language' => 'ps', 'language_choice' => 'ps', 'song_length' => 180,
                'style' => 'logari', 'voice' => 'male', 'lyrics' => self::WORDS, 'pronounce' => 1,
                'creative_direction' => $sound,
            ])->assertSessionHasNoErrors();
            app()->call([Queue::pushed(GenerateSongJob::class)->last(), 'handle']);
            self::assertTrue(str_starts_with($sent[$i], 'Traditional Logari song from Logar'));
            self::assertSame(1 - $i, substr_count($sent[$i], 'Possible inspiration, if it suits the poem: singer and rubab take turns.'));
            self::assertSame($i, substr_count($sent[$i], 'Quiet flute'));
        }
        self::assertSame(2, $reads);
    }

    public function test_logari_is_admin_only_and_inspiration_follows_the_reading(): void
    {
        $this->get(route('create'))->assertOk()->assertSee('Lively dance music from Logar');
        $this->get(route('admin.library', ['section' => 'logari']))->assertOk()->assertSee('Logari');
        self::assertNotContains('logari', Automatic::allowed());
        self::assertNotContains('logari', Automatic::STYLES);
        self::assertSame('logari', PromptService::styleForReuse('logari', auth()->user(), 'ps'));
        foreach (array_keys(config('interface.locales')) as $locale) {
            app()->setLocale($locale);
            $keys = array_keys(Automatic::options());
            self::assertSame('logari', $keys[array_search('attan_wedding', $keys, true) + 1]);
            foreach (['logari', 'logari_help', 'new_version', 'approved_version'] as $key) {
                self::assertTrue(app('translator')->hasForLocale('automatic.'.$key, $locale));
            }
        }
        $this->actingAs(User::factory()->create(['role' => 'user', 'is_active' => true]));
        self::assertArrayNotHasKey('logari', Automatic::options());
        self::assertTrue(PromptService::restrictedStyle('logari', auth()->user(), 'ps'));

        $tie = ['moods' => ['story', 'joy']];
        self::assertSame(0, Inspiration::choose('logari', $tie, null));
        self::assertSame(1, Inspiration::choose('logari', $tie, 0));
        self::assertSame(0, Inspiration::choose('logari', ['theme' => 'joy'], 0));
        self::assertNull(Inspiration::choose('logari', ['theme' => 'loss'], 1));
        foreach (ManualMusic::TEXT as $style => $plain) {
            self::assertNull(Inspiration::choose($style, [], null));
            foreach (['longing', 'joy', 'story', 'hope', 'love', 'pride', 'resolve', 'grief'] as $mood) {
                $id = Inspiration::choose($style, ['moods' => [$mood]], null);
                if ($id === null) continue;
                $line = Inspiration::line($style, $id, true);
                self::assertStringStartsWith('Possible inspiration, if it suits the poem: ', $line);
                self::assertDoesNotMatchRegularExpression('/BPM|speed|pace|tempo/i', $line);
            }
        }
    }

    public function test_manual_poem_and_voice_rules(): void
    {
        self::assertTrue(ManualMusic::hasRefrain("ګُل!\nرڼا\nګل؟"));
        self::assertTrue(ManualMusic::hasRefrain("[Chorus]\nغر"));
        self::assertFalse(ManualMusic::hasRefrain("غر\nغر\nسیند"));
        self::assertSame("غر (غر)\n(غر) او ګل (های)\nد چینې اوبه", ManualMusic::parentheses("غر (غر)\n(غر) او ګل (های)\nد (چینې) اوبه"));
        foreach (['male', 'female'] as $lead) {
            foreach (range(0, 5) as $colour) {
                $pick = compact('lead', 'colour');
                foreach (['attan_wedding', 'wedding_song', 'patriotic', 'tappa'] as $style) {
                    self::assertStringNotContainsString('airy', ManualMusic::singer($style, $pick));
                }
                self::assertDoesNotMatchRegularExpression('/rough|strong/', ManualMusic::singer('modern_chaharpareh', $pick));
            }
        }
        self::assertSame('tappa', PromptService::styleForReuse('tappa', auth()->user(), 'ps'));
        foreach (array_keys(config('interface.locales')) as $locale) {
            app()->setLocale($locale);
            $list = Automatic::options();
            foreach (['tappa', 'modern_tappa'] as $key) {
                self::assertTrue(app('translator')->hasForLocale("automatic.{$key}_style", $locale));
                self::assertSame(__("automatic.{$key}_style"), $list[$key]);
            }
        }
        $this->actingAs(User::factory()->create(['role' => 'user', 'is_active' => true]));
        self::assertArrayNotHasKey('tappa', Automatic::options());
        self::assertSame(__('ui.music_style_labels.ps_modern_tappa'), Automatic::options()['modern_tappa']);
    }
}
