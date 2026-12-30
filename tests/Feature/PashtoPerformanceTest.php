<?php

namespace Tests\Feature;

use App\Jobs\GenerateSongJob;
use App\Models\GenerationJob;
use App\Models\User;
use App\Services\AI\PoemReading;
use App\Services\Pashto\Performance;
use App\Services\Pashto\Prompt;
use App\Services\Pashto\SongShape;
use App\Services\PromptService;
use App\Services\SongOpening;
use App\Services\SongVoices;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PashtoPerformanceTest extends TestCase
{
    private const POP = 'modern_emotional';

    // Original, neutral two-line examples. Only structured readings are faked.
    private const CASES = [
        ['longing', 'low', 'international', "ماښام کړکۍ ته ګورم\nستا د راتلو په تمه یم"],
        ['homeland', 'medium', 'Afghan', "زما د کلي خاوره\nزما د وطن رڼا"],
        ['hope', 'high', 'international', "ښار ته سهار راځي\nپه منډه مخ ته ځو"],
        ['faith', 'low', 'Afghan', "زما په شونډو دعا ده\nزړه مې په ذکر ارام دی"],
        ['joy', 'high', 'Afghan', "د واده شپه ده\nټول په ګډا یو"],
        ['separation', 'low', 'mixed', "لارې مو بېلې شوې\nپاتې شو تش میدان"],
        ['children', 'medium', 'international', "ماشومان رنګونه شمېري\nپر کاغذ ګلان جوړوي"],
        ['migration', 'low', 'Afghan', "مسافر په پردي ښار کې\nد خپل کور لاره یادوي"],
        ['nature', 'medium', 'mixed', "باد د ونو پاڼې ښوروي\nسیند د غره تر څنګ بهېږي"],
        ['protest', 'high', 'mixed', "موږ د حق غږ پورته کوو\nیو ځای په میدان کې ولاړ یو"],
        ['family', 'low', 'Afghan', "مور مې په کور کې ناسته ده\nد چای پیاله یې توده ده"],
        ['love', 'medium', 'international', "د ښار په روښانه کوڅه کې\nزما او ستا مینه غوړېږي"],
        ['loss', 'low', 'Afghan', "جګړه تېره شوه\nد کلي لارې چوپې دي"],
        ['humour', 'high', 'mixed', "پیشو په بوټ کې ویده شوه\nموږ ټول ورته وخندل"],
        ['hope', 'high', 'international', "له هرې کړکۍ رڼا راځي\nراځئ چې سبا جوړ کړو"],
        ['joy', 'high', 'Afghan', "ناوې په خندا راغله\nانګړ له چکچکو ډک شو"],
        ['nature', 'medium', 'mixed', "وریځې د غره پر سر دي\nباران پر پټي اوري"],
        ['love', 'medium', 'international', "زړه مې په تا پسې ځي\nښار له رڼا ډک دی"],
        ['children', 'high', 'international', "کوچنیان په لوبه بوخت دي\nتوپ په هوا کې ګرځي"],
        ['family', 'medium', 'mixed', "کور ته ټول راغلي یو\nد مور تر څنګ ناست یو"],
    ];

    public function test_twenty_readings_rotation_retries_and_admin_summary(): void
    {
        $this->assertIsolatedTestDatabase();
        config(['ai.gemini.api_key' => 'synthetic', 'ai.gemini.base_url' => 'http://localhost']);
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (! str_ends_with($path, 'add_uploaded_video_to_media_assets_type.php')) {
                (require $path)->up();
            }
        }
        $owner = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now()]);
        $this->actingAs($owner);
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $poem = json_decode($request['contents'][0]['parts'][0]['text'], true)['poem'];
            $index = array_search($poem, array_column(self::CASES, 3), true);
            [$theme,$energy,$world] = self::CASES[$index];
            $text = json_encode(compact('theme', 'energy', 'world') + ['speaker' => 'unknown']);

            return Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => $text]]]]]]);
        });
        $service = new Performance;
        foreach (self::CASES as $i => [$theme,$energy,$world,$poem]) {
            $this->travel(1)->seconds();
            $job = GenerationJob::create(['user_id' => $owner->id, 'job_class' => GenerateSongJob::class, 'status' => 'running', 'request_metadata' => []]);
            $style = $i < 10 ? '' : self::POP;
            $shape = $style ?: SongShape::pashtoStyle('', $poem, 60);
            $base = Prompt::build($poem, 60, 'Pashto', null, null, '', false, $shape);
            $args = [$job, 'lyria-4', 'ps', $shape, $base, $poem, $style, null, '', false];
            $music = $service->forJob(...$args);
            $job->refresh();
            $pick = $job->request_metadata['performance'];
            $job->update(['status' => 'done']);
            $this->assertSame($music, $service->forJob(...$args));
            $this->assertSame($theme, $pick['theme']);
            $this->assertSame($i % 2 ? 'female' : 'male', $pick['lead']);
            $this->assertSame($i, $pick['turn']);
            $this->assertStringEndsWith("Lyrics:\n".$poem, $music);
            $this->assertStringContainsString('Use one '.$pick['lead'].' singer', $music);
            if ($i < 10) {
                if ($energy === 'low') {
                    $this->assertLessThanOrEqual(88, Performance::speed($pick));
                }
                if ($energy === 'high') {
                    $this->assertGreaterThanOrEqual(100, Performance::speed($pick));
                }
            } else {
                $this->assertSame(self::POP, Performance::BANDS[$pick['band']][0]);
                $this->assertStringContainsString('New music,', $music);
            }
            $picks[] = $pick;
        }
        Http::assertSentCount(20);
        $repeat = GenerationJob::create(['user_id' => $owner->id, 'job_class' => GenerateSongJob::class, 'status' => 'running',
            'request_metadata' => ['recovery_of' => $job->id]]);
        $args[0] = $repeat;
        self::assertSame($music, $service->forJob(...$args));
        Http::assertSentCount(20);
        $repeat->update(['status' => 'failed']);
        $next = GenerationJob::create(['user_id' => $owner->id, 'job_class' => GenerateSongJob::class, 'status' => 'running', 'request_metadata' => []]);
        $args[0] = $next;
        $args[9] = true;
        $service->forJob(...$args);
        self::assertNotSame($pick['band'], $next->request_metadata['performance']['band']);
        Http::assertSentCount(21);
        // Four explicit selections must not erase the last automatic turn.
        $next->update(['status' => 'done']);
        foreach (['male', 'male', 'male', 'male', null] as $requested) {
            $this->travel(1)->seconds();
            $args[0] = GenerationJob::create(['user_id' => $owner->id, 'job_class' => GenerateSongJob::class,
                'status' => 'running', 'request_metadata' => []]);
            $args[7] = $requested;
            $args[9] = false;
            $service->forJob(...$args);
            self::assertSame($requested ?? 'female', $args[0]->fresh()->request_metadata['performance']['lead']);
            $args[0]->update(['status' => 'done']);
        }
        Http::assertSentCount(26);
        $auto = array_slice($picks, 0, 10);
        self::assertGreaterThanOrEqual(5, count(array_unique(array_column($auto, 'band'))));
        self::assertGreaterThanOrEqual(5, count(array_unique(array_map(fn ($p) => $p['lead'].$p['colour'], $auto))));
        self::assertGreaterThanOrEqual(4, count(array_unique(array_column(array_slice($picks, 10), 'band'))));
        $this->get('/admin/jobs')->assertOk()->assertSee(Performance::summary($pick));
        foreach (array_keys(config('interface.locales')) as $locale) {
            app()->setLocale($locale);
            foreach (['labels' => 12, 'voices' => 12, 'themes' => 14, 'bands' => 45] as $key => $count) {
                self::assertCount($count, __('performance.'.$key));
            }
        }
    }

    public function test_pashto_music_choices_keep_their_instruments_and_vary_the_rhythm(): void
    {
        foreach (['modern_emotional', 'modern_chaharpareh'] as $style) {
            $base = Prompt::build('Sample', 60, '', null, styleKey: $style);
            $recent = [];
            $bands = [];
            foreach (self::CASES as [$theme, $energy, $world]) {
                $pick = Performance::choose($style, null, '', compact('theme', 'energy', 'world'), $recent);
                $bands[] = $pick['band'];
                $recent = array_slice([$pick, ...$recent], 0, 3);
                $music = strtolower(Performance::render($base, $style, $pick, ''));
                self::assertDoesNotMatchRegularExpression('/\b(?:pop|rap|reggaeton|dance beat|synth|rock)\b|r&b/', $music);
                $required = $style === 'modern_emotional'
                    ? ['rubab', 'harmonium', 'tabla', 'light drums', 'bass', 'keyboard']
                    : ['rubab', 'very soft tabla', 'light strings'];
                foreach ($required as $instrument) {
                    self::assertStringContainsString($instrument, $music);
                }
                self::assertMatchesRegularExpression('/harmonium|piano/', $music);
            }
            self::assertGreaterThanOrEqual(3, count(array_unique($bands)));
        }
    }

    public function test_automatic_never_sends_retired_music_even_with_a_legacy_shape(): void
    {
        $recent = [];
        foreach (self::CASES as [$theme, $energy, $world]) {
            $pick = Performance::choose('', null, '', compact('theme', 'energy', 'world'), $recent);
            $recent = array_slice([$pick, ...$recent], 0, 3);
            foreach (['modern_emotional', 'modern_chaharpareh'] as $shape) {
                $base = Prompt::build("Clouds rise\nLight returns", 60, '', null, styleKey: $shape);
                $text = Performance::render($base, $shape, $pick, '');
                self::assertDoesNotMatchRegularExpression('/\\b(?:pop|rap|reggaeton|dance beat|synth|rock)\\b|R&B/i', $text);
                self::assertStringEndsWith("Clouds rise\nLight returns", $text);
            }
        }
    }

    public function test_all_styles_preserve_words_voices_and_opening_rules(): void
    {
        $service = app(PromptService::class);
        $lyrics = "[Intro]\n\n[Verse 1]\nلومړۍ کرښه\nدویمه کرښه\n[Call]\nدرېیمه کرښه";
        foreach ($service->getStylesForLanguage('ps') as $style => $name) {
            $recent = [];
            foreach (['male', 'female', 'duet', 'choir', null] as $voice) {
                $ghazal = in_array($style, ['slow_ghazal', 'fast_ghazal'], true);
                $base = Prompt::build($lyrics, 180, $name, $voice, $service->songIntro(180, $ghazal, $style), '', $ghazal, $style);
                $pick = Performance::choose($style, $voice, '', [], $recent);
                if ($recent) {
                    self::assertNotSame($recent[0]['band'], $pick['band']);
                }
                $recent = array_slice([$pick, ...$recent], 0, 3);
                $actual = Performance::render($base, $style, $pick, '');
                self::assertStringEndsWith("Lyrics:\n".$lyrics, $actual);
                if (in_array($style, ['tappa', 'modern_tappa', 'modern_ghazal', 'slow_ghazal', 'fast_ghazal', 'attan_wedding', 'rubab_tabla'])) {
                    self::assertDoesNotMatchRegularExpression('/piano|guitar|synth|cajon|cello/i', $actual);
                }
                if (isset(SongVoices::PROMPTS[$voice])) {
                    if (str_contains($base, SongVoices::PROMPTS[$voice])) {
                        self::assertStringContainsString(SongVoices::PROMPTS[$voice], $actual);
                    }
                    if ($style === 'tappa') {
                        self::assertStringContainsString('alternate whole tappas', $actual);
                    }
                } else {
                    self::assertSame(1, substr_count($actual, 'Use one '.$pick['lead'].' singer'), $style);
                    if ($voice) {
                        self::assertSame($voice, $pick['lead']);
                    }
                }
                foreach ([0, 2, 15] as $seconds) {
                    [$prompt,$words] = SongOpening::apply($actual, $lyrics, $seconds);
                    self::assertSame(1, substr_count($prompt, SongOpening::direction($seconds)));
                    self::assertSame(SongOpening::apply($base, $lyrics, $seconds)[1], $words);
                }
            }
        }
    }

    public function test_second_reader_preserves_grief_inside_pop_and_other_arrangements(): void
    {
        config(['ai.gemini.api_key'=>'synthetic','ai.gemini.base_url'=>'http://localhost']);
        Http::preventStrayRequests();
        $response = ['theme'=>['family','loss'],'energy'=>'low','speaker'=>'unknown','world'=>'Afghan','grief'=>true];
        Http::fake(['*'=>Http::sequence()->push([],503)->push(['candidates'=>[['finishReason'=>'STOP',
            'content'=>['parts'=>[['text'=>json_encode($response)]]]]]])]);
        $reading = (new PoemReading)->read(new GenerationJob, 'نمونه', '');
        Http::assertSentCount(2);
        Http::assertSent(fn ($request)=>str_contains($request->url(),'gemini-3.5-flash-lite'));
        self::assertSame('family',$reading['theme']);
        self::assertTrue($reading['grief']);
        $pop = Performance::choose(self::POP,null,'',$reading,[]);
        self::assertSame(self::POP, Performance::BANDS[$pop['band']][0]);
        foreach (Performance::BANDS as $id=>[$kind]) {
            if (in_array($kind,['ghazal','tappas'],true)) continue; // Locked arrangements have their own payload tests.
            $pick = array_replace($pop,['band'=>$id]);
            $base = Prompt::build('نمونه',180,'Pop','male',0,'',false,self::POP);
            $result = Performance::render($base,self::POP,$pick,'');
            self::assertDoesNotMatchRegularExpression('/playful|cheerful|party|joyful|upbeat/i',$result);
            self::assertStringContainsString('grieving',$result);
        }
    }

    public function test_malformed_readings_and_timeouts_take_turns_without_blocking(): void
    {
        config(['ai.gemini.api_key' => 'synthetic', 'ai.gemini.base_url' => 'http://localhost']);
        Http::preventStrayRequests();
        Http::fake(['*' => Http::sequence()->push(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => '{}']]]]]])
            ->push([], 503)->push([], 429)->push([], 503)->push([], 429)->push([], 503)]);
        $recent = [];
        foreach (['male', 'female', 'male'] as $lead) {
            $reading = (new PoemReading)->read(new GenerationJob, 'نمونه', '');
            self::assertSame([], $reading);
            $pick = Performance::choose(self::POP, null, '', $reading, $recent);
            self::assertSame('turn', $pick['by']);
            self::assertSame($lead, $pick['lead']);
            self::assertNotContains($pick['band'], array_column($recent, 'band'));
            array_unshift($recent, $pick);
        }
        Http::assertSentCount(6);
    }

    public function test_named_style_requests_keep_safe_sound_features_without_the_reference(): void
    {
        $direction = 'fast guitar in the style of sample-reference';
        $pick = Performance::choose('romantic', 'female', $direction, [], []);
        $base = Prompt::build('الف', 60, 'Romantic', 'female', null, $direction, false, 'romantic');
        $actual = Performance::render($base, 'romantic', $pick, $direction);
        self::assertStringNotContainsString('sample-reference', $actual);
        self::assertStringContainsString('guitar', $actual);
        self::assertStringContainsString('Romantic song', $actual);
        self::assertStringContainsString('female singer', $actual);
    }

    public function test_locked_backing_keeps_the_original_sections_and_calls(): void
    {
        $prompts = app(PromptService::class);
        $names = $prompts->getStylesForLanguage('ps');
        foreach (['slow_ghazal', 'fast_ghazal', 'tappa', 'modern_tappa'] as $shape) {
            $isGhazal = str_ends_with($shape, 'ghazal');
            $lyrics = $isGhazal ? "[Intro - short vocal alaap \"aaa\", about 3 seconds]\n[Verse 1]\nالف\n[Instrumental - harmonium and tabla solo, about 8 seconds]\nب" : "[Intro]\n[Verse 1]\nالف\nب\n[Call]\nج";
            $base = Prompt::build($lyrics, 180, $names[$shape], null, $prompts->songIntro(180, $isGhazal, $shape), '', $isGhazal, $shape);
            $recent = [];
            for ($i = 0; $i < 3; $i++) {
                $pick = Performance::choose($shape, null, '', [], $recent);
                $output = Performance::render($base, $shape, $pick, '');
                self::assertStringContainsString(Performance::BANDS[$pick['band']][3], $output);
                self::assertStringEndsWith("Lyrics:\n".$lyrics, $output);
                self::assertStringNotContainsString('BPM', $output);
                self::assertStringContainsString($isGhazal ? PromptService::GHAZAL_OPENING : 'Sing the supplied middle [Call] once', $output);
                self::assertNotContains($pick['band'], array_column($recent, 'band'));
                array_unshift($recent, $pick);
            }
        }
    }

    public function test_direction_beats_poem_and_selection_and_other_routes_bypass(): void
    {
        $reading = ['theme' => 'loss', 'energy' => 'low', 'world' => 'Afghan', 'speaker' => 'male'];
        $request = 'female, fast, guitar';
        $pick = Performance::choose(self::POP, 'male', $request, $reading, []);
        $base = Prompt::build('کرښه', 60, 'Pop', 'male', null, $request, false, self::POP);
        $result = Performance::render($base, self::POP, $pick, $request);
        self::assertStringContainsString('Use one female singer', $result);
        self::assertStringContainsString('guitar', $result);
        self::assertStringNotContainsString('one male', $result);
        self::assertStringNotContainsString('rubab', $result);
        self::assertGreaterThanOrEqual(110, Performance::speed($pick));
        self::assertSame('male',Performance::choose('',null,'',$reading,[])['lead']);
        $first = Performance::choose('',null,'',['speaker' => 'female'],[]);
        self::assertSame('male', $first['lead']);
        self::assertSame('female', Performance::choose('',null,'',$reading,[$first])['lead']);
        foreach ([['lyria-4', 'fa'], ['lyria-3.5', 'ps'], ['lyria-4', 'ur']] as [$model,$language]) {
            self::assertSame($base,(new Performance)->forJob(new GenerationJob,$model,$language,self::POP,$base,'','',null,'',false));
        }
    }

    public function test_voice_profiles_come_first_and_leave_the_same_pop_arrangement_and_words(): void
    {
        $base = Prompt::build('الف', 60, 'Pop', null, null, '', false, self::POP);
        $recent = [];
        $profiles = [];
        $music = [];
        for ($i = 0; $i < 8; $i++) {
            $pick = Performance::choose(self::POP, null, '', ['speaker' => 'male'], $recent);
            $pick['band'] = 3;
            $pick['key'] = 'G major';
            $result = Performance::render($base, self::POP, [...$pick, 'turn' => 0], '');
            $lead = $i % 2 ? 'female' : 'male';
            self::assertStringStartsWith("Use one $lead singer", $result);
            self::assertSame(1, substr_count($result, 'Sung in Pashto.'));
            self::assertDoesNotMatchRegularExpression('/native Pashto|Pashto region|folk voice/i', $result);
            self::assertMatchesRegularExpression('/Keep the same [^.]+ throughout\.\nLyrics:\nالف$/u', $result);
            [$profiles[], $rest] = explode("\n", $result, 2);
            $music[] = explode('Keep the same ', $rest)[0];
            array_unshift($recent, $pick);
            $recent = array_slice($recent, 0, 3);
        }
        self::assertCount(8, array_unique($profiles));
        self::assertCount(1, array_unique($music));
        $forced = Performance::choose(self::POP, 'female', '', ['speaker' => 'male', 'lead' => 'male'], []);
        self::assertSame('female', $forced['lead']);
        $next = Performance::choose(self::POP, null, '', [], [$forced], ['lead' => 'male']);
        self::assertSame('female', $next['lead']);
    }
}
