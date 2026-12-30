<?php

namespace Tests\Feature;

use App\Jobs\GenerateReelJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\Reels\ClipLyricTiming;
use App\Services\Reels\LyricTiming;
use App\Services\Reels\LyricWaveRenderer;
use App\Services\Reels\ReelHeader;
use App\Services\Reels\ReelTemplates;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process as LocalProcess;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

final class LyricWaveTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    public function test_reel_occurrences_preserve_each_written_variant(): void
    {
        config(['app.key'=>'base64:'.base64_encode(str_repeat('x',32))]);
        foreach (["دَ ګل، رنګ\nد ګل رنګ!", "Mi canción!\nMi canción?", "星。\n星！", "किताब।\nकिताब!"] as $pair) {
            [$first, $last] = explode("\n", $pair);
            $cues = LyricTiming::merge(LyricTiming::lines($pair), [
                ['line_id'=>1,'start'=>1,'end'=>2], ['line_id'=>2,'start'=>3,'end'=>4],
            ], [], 30);
            self::assertSame($cues, LyricWaveRenderer::displayText(compact('cues'))['cues']);
            $source = "$first\nMoon\n$last";
            $plan = "$last\nMoon\n$first".str_repeat("\n$first", 80);
            $expected = $source.str_repeat("\n$last", 80);
            self::assertSame($expected, \App\Services\Pashto\OpenMusic::captions($source, $source, encrypt(['plan'=>$plan])));
            self::assertNull(\App\Services\Pashto\OpenMusic::captions($source, $source, encrypt(['plan'=>$pair])));
        }
        self::assertNull(\App\Services\Pashto\OpenMusic::captions("one\ntwo", "same\nsame", encrypt(['plan'=>"same\nsame"])));
    }

    public function test_reel_listens_once_for_unknown_order_and_keeps_only_heard_occurrences(): void
    {
        $this->rebuildIsolatedMediaSchema();
        foreach (['2026_05_24_134033_create_ai_usage_logs_table','2026_11_29_210000_add_lyrics_usage_capability_and_model','2026_11_30_020000_add_lyrics_attempt_metadata'] as $name) {
            (require database_path("migrations/$name.php"))->up();
        }
        Http::preventStrayRequests();
        config(['ai.gemini.api_key'=>'synthetic', 'ai.gemini.base_url'=>'https://gemini.test']);
        $segments = array_map(fn ($i) => ['line_id'=>$i%2 ? 3 : 1, 'start'=>$i*.5, 'end'=>$i*.5+.4], range(0, 49));
        Http::fake(['gemini.test/*'=>Http::response(['candidates'=>[['finishReason'=>'STOP',
            'content'=>['parts'=>[['text'=>json_encode(compact('segments'))]]]]]])]);
        $owner = User::factory()->create();
        $clip = Clip::create(['user_id'=>$owner->id,'title'=>'Test','lyrics_input'=>"First!\nSkip\nLast?".str_repeat("\nSkip", 200),
            'ai_metadata'=>['open_order_known'=>false], 'language'=>'en','script_direction'=>'ltr','status'=>'ready','visibility'=>'private','slug'=>(string) Str::uuid()]);
        $job = GenerationJob::create(['clip_id'=>$clip->id,'user_id'=>$owner->id,'job_class'=>GenerateReelJob::class,'status'=>'running']);
        $dir = sys_get_temp_dir().'/listen-'.bin2hex(random_bytes(8));
        mkdir($dir,0700);
        try {
            $audio = "$dir/test.wav";
            (new Process(['/usr/bin/ffmpeg','-v','error','-f','lavfi','-i','anullsrc','-t','1',$audio]))->mustRun();
            $passes = [];
            LocalProcess::fake(function () use ($dir,$segments,&$passes) {
                $passes[] = json_decode(file_get_contents("$dir/mms-input.json"),true);
                file_put_contents("$dir/mms-output.json",json_encode($segments));
                return LocalProcess::result();
            });
            $timing = app(ClipLyricTiming::class);
            $first = $timing->resolve($clip,'audio',$job->id,$audio,$dir,300,false);
            self::assertSame(array_column($segments,'line_id'),array_column($first,'line_id'));
            self::assertSame(['First!','Last?'],array_values(array_unique(array_map(fn ($cue) => $cue['words'][0]['text'],$first))));
            foreach (ReelTemplates::PICTURE + ReelTemplates::LYRICS + ReelTemplates::PHOTO + \App\Services\Reels\ReelScenes::PRICES as $name=>$label) {
                self::assertSame($first,$timing->resolve($clip->fresh(),'audio',$job->id,$audio,$dir,300,isset(ReelTemplates::LYRICS[$name])));
            }
            Http::assertSentCount(1);
            self::assertCount(1,$passes);
            self::assertSame(array_column($segments,'line_id'),$passes[0]['occurrences']);
            // An edit listener previously cached two impossible forty-second holes.
            $legacy = $clip->fresh()->ai_metadata['reel_lyric_timing_v1'];
            unset($legacy['reel_checked_v2']);
            $legacy['heard'] = $legacy['edit_confirmed'] = true;
            $legacy['gemini'] = [
                ['line_id'=>1,'start'=>18.06,'end'=>85.98], ['line_id'=>3,'start'=>126.13,'end'=>183],
                ['line_id'=>1,'start'=>223.16,'end'=>295.69],
            ];
            $clip->update(['ai_metadata'=>['open_order_known'=>false,'reel_lyric_timing_v1'=>$legacy]]);
            self::assertSame($first,$timing->resolve($clip,'audio',$job->id,$audio,$dir,300,false));
            self::assertSame([],$passes[1]['onsets']);
            self::assertSame([1,3,1],$passes[1]['occurrences']);
            self::assertSame($first,$timing->resolve($clip->fresh(),'audio',$job->id,$audio,$dir,300));
            self::assertCount(2,$passes);
            Http::assertSentCount(1);
        } finally {
            File::deleteDirectory($dir);
        }
    }
    public function test_primary_pashto_chorus_uses_source_words_in_recorded_order(): void
    {
        $this->rebuildIsolatedMediaSchema();
        \Illuminate\Support\Facades\Schema::table("generation_jobs", fn ($table) => $table->json("request_metadata")->nullable());
        $owner = User::factory()->create();
        $lines = ['سور ګل', 'شین باغ', 'خوږ غږ', 'سپین غر'];
        $source = implode("\n", $lines);
        foreach (array_keys(\App\Services\Pashto\SongShape::CHORUS) as $style) {
            foreach ([30, 60, 180] as $seconds) {
                $clip = Clip::create(['user_id' => $owner->id, 'title' => 'Synthetic', 'lyrics_input' => $source,
                    'language' => 'ps', 'script_direction' => 'rtl', 'status' => 'ready', 'visibility' => 'private', 'slug' => (string) Str::uuid()]);
                $arranged = \App\Services\Pashto\SongShape::pashto($source, str_replace('ګل', 'ګُل', $source), $style, $seconds, 50);
                $job = GenerationJob::create(['clip_id' => $clip->id, 'user_id' => $owner->id,
                    'job_class' => \App\Jobs\GenerateSongJob::class, 'status' => 'done', 'request_metadata' => [
                        'style' => $seconds === 60 ? '' : $style, 'requested_duration' => $seconds, 'song_outbound_attempts' => [
                            ['lyrics' => $arranged['lyrics'], 'social_sections' => $arranged['sections']],
                        ],
                    ]]);
                $asset = \App\Models\MediaAsset::create(['clip_id' => $clip->id, 'user_id' => $owner->id,
                    'generation_job_id' => $job->id, 'type' => 'song_audio', 'storage_disk' => 'local',
                    'storage_key' => $job->id, 'is_primary' => true]);
                $expected = $seconds === 30 ? $lines : [...$lines, ...array_slice($lines, 0, 2)];
                self::assertSame($expected, array_column(LyricTiming::lines(ClipLyricTiming::lyrics($clip)), 'text'));
                $asset->update(['is_primary' => false]);
                self::assertSame($source, ClipLyricTiming::lyrics($clip));
            }
        }
    }


    public function test_mms_fills_missing_lines_and_preserves_gemini_and_word_timing(): void
    {
        $lines = LyricTiming::lines("[Verse]\nFirst line\nSecond line\nMissing altogether");
        $gemini = [['line_id' => 1, 'start' => 1, 'end' => 3]];
        $mms = [['line_id' => 1, 'start' => 0, 'end' => 1], ['line_id' => 2, 'start' => 2.5, 'end' => 4]];
        $timing = LyricTiming::merge($lines, $gemini, $mms, 6);

        $this->assertSame([1, 2], array_column($timing, 'line_id'));
        $this->assertSame(['gemini', 'mms'], array_column($timing, 'source'));
        $this->assertSame([1.0, 2.0], array_column($timing[0]['words'], 'start'));
        $this->assertSame(2.5, $timing[1]['start']);
        $this->assertSame(4.0, $timing[1]['words'][1]['end']);
    }

    public function test_mms_word_onsets_preserve_gemini_window_and_apply_configurable_lead(): void
    {
        $lines = LyricTiming::lines('Three known words');
        $gemini = [
            ['line_id' => 1, 'start' => 1, 'end' => 4],
            ['line_id' => 1, 'start' => 5, 'end' => 8],
        ];
        $mms = [['line_id' => 1, 'start' => .8, 'end' => 3.6, 'words' => [
            ['index' => 0, 'text' => 'Three', 'start' => .8, 'end' => 1.4],
            ['index' => 1, 'text' => 'known', 'start' => 1.6, 'end' => 2.2],
            ['index' => 2, 'text' => 'words', 'start' => 2.65, 'end' => 3.6],
        ]]];
        [$matched, $repeated] = LyricTiming::merge($lines, $gemini, $mms, 8, 50);

        $this->assertSame([1.0, 4.0], [$matched['start'], $matched['end']]);
        $this->assertEqualsWithDelta(1.55, $matched['words'][1]['start'], .0001);
        $this->assertSame(.8, $matched['words'][0]['reference_start']);
        $this->assertSame(1.0, $matched['words'][0]['start']);
        $this->assertSame(4.0, $matched['words'][2]['end']);
        $this->assertSame('mms', $matched['word_source']);
        $this->assertSame('even_split', $repeated['word_source']);
        $this->assertSame([5.0, 6.0, 7.0], array_column($repeated['words'], 'start'));
    }

    public function test_mms_words_remain_inside_a_short_gemini_window_when_bounds_conflict(): void
    {
        $lines = LyricTiming::lines('First second third');
        $gemini = [['line_id' => 1, 'start' => 2, 'end' => 2.5]];
        $mms = [['line_id' => 1, 'start' => 1, 'end' => 4.5, 'words' => [
            ['index' => 0, 'text' => 'First', 'start' => 1, 'end' => 1.8],
            ['index' => 1, 'text' => 'second', 'start' => 2.2, 'end' => 3],
            ['index' => 2, 'text' => 'third', 'start' => 3.8, 'end' => 4.5],
        ]]];
        [$cue] = LyricTiming::merge($lines, $gemini, $mms, 5, 150);
        $previous = $cue['start'];
        foreach ($cue['words'] as $word) {
            $this->assertGreaterThanOrEqual($previous, $word['start']);
            $this->assertGreaterThan($word['start'], $word['end']);
            $this->assertLessThanOrEqual($cue['end'], $word['end']);
            $previous = $word['end'];
        }
    }

    public function test_default_off_rejects_a_direct_lyric_wave_submission(): void
    {
        $this->rebuildIsolatedMediaSchema();
        $this->useIsolatedMediaDisks();
        Http::preventStrayRequests();
        Bus::fake();
        $owner = User::factory()->create(['is_active' => true]);
        $clip = Clip::create(['user_id' => $owner->id, 'title' => 'Synthetic song', 'lyrics_input' => 'Test words',
            'language' => 'en', 'script_direction' => 'ltr', 'status' => 'ready', 'visibility' => 'private', 'slug' => (string) Str::uuid()]);

        foreach (['song_audio' => 'audio.wav', 'cover_image' => 'cover.png'] as $type => $key) {
            Storage::disk('media_private')->put($key, 'synthetic fixture');
            $clip->mediaAssets()->create(['user_id' => $owner->id, 'type' => $type, 'storage_disk' => 'media_private',
                'storage_key' => $key, 'lifecycle_status' => 'ready', 'is_primary' => true]);
        }
        $settings = app(AdminSettingsService::class);
        foreach (array_keys(ReelTemplates::LYRICS) as $template) {
            $this->assertFalse($settings->reelTemplateEnabled($template));
            $this->actingAs($owner)->post(route('studio.reel', $clip), ['template' => $template])
                ->assertRedirect(route('studio.show', $clip))->assertSessionHasErrors('reel');
        }
        Bus::assertNotDispatched(GenerateReelJob::class);
        $settings->set(AdminSettingsService::LYRIC_WAVE_KEY, 1);
        $this->assertTrue($settings->lyricWaveEnabled());
        $this->assertFalse($settings->reelTemplateEnabled('vinyl_spin'));
    }

    public function test_shaped_highlight_moves_in_reading_order_inside_safe_zones(): void
    {
        foreach (['ps', 'fa_af', 'ur', 'ar'] as $language) {
            $this->assertSame('rtl', LyricTiming::direction($language));
        }
        $this->assertSame('ltr', LyricTiming::direction('en'));
        $workspace = sys_get_temp_dir().'/lyric-wave-test-'.bin2hex(random_bytes(8));
        mkdir($workspace, 0700);
        try {
            $audio = $workspace.'/test.wav';
            (new Process(['/usr/bin/ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'sine=d=1', $audio]))->mustRun();
            $cue = ['line_id' => 1, 'start' => .1, 'end' => .9, 'source' => 'gemini', 'words' => [
                ['text' => 'سلام', 'start' => .1, 'end' => .5],
                ['text' => 'دنیا', 'start' => .5, 'end' => .9],
            ]];
            $renderer = app(LyricWaveRenderer::class);
            $renderer->render($workspace, public_path('images/default-reel-bg.png'), $audio, "$workspace/test.mp4", [
                'title' => 'Synthetic test', 'direction' => 'rtl', 'duration' => 1, 'cues' => [$cue],
            ], 25);
            $first = $this->orangeCenter("$workspace/lyric-1.png");
            $second = $this->orangeCenter("$workspace/lyric-2.png");
            $this->assertGreaterThan($second, $first, 'The first word highlights on the right.');
            $this->assertSame([1080, 1180], array_slice(getimagesize("$workspace/intro.png"), 0, 2));
            $this->assertAssetBounds("$workspace/lyric-2.png", 0, 670, 912, 510);
            $this->assertAssetBounds("$workspace/badge.png", 72, 192, 680, 72);
            $this->assertSame('1080x1920', trim((new Process(['/usr/bin/ffprobe', '-v', 'error', '-select_streams', 'v:0',
                '-show_entries', 'stream=width,height', '-of', 'csv=s=x:p=0', "$workspace/test.mp4"]))->mustRun()->getOutput()));
        } finally {
            File::deleteDirectory($workspace);
        }
    }

    public function test_intro_keeps_title_and_only_explicit_opening_lines(): void
    {
        $clip = new Clip(['title' => 'Untitled Clip', 'lyrics_input' => "[Verse]\nFirst lyric line\nNext line"]);
        $user = (new User)->forceFill(['name' => 'Display Name', 'username' => 'synthetic_handle']);
        $clip->setRelation('user', $user);
        $this->assertSame('First lyric line', ReelHeader::intro($clip)['title']);
        $clip->title = null;
        $this->assertSame('First lyric line', ReelHeader::intro($clip)['title']);
        $clip->title = 'A Longer Title';
        $this->assertSame('A Longer Title', ReelHeader::intro($clip)['title']);
        $this->assertSame([], ReelHeader::intro($clip)['opening_lines']);
        $this->assertSame(['Poet name', str_repeat('字', 60)], ReelHeader::intro($clip, true, [
            'opening_line_1' => "Poet\nname", 'opening_line_2' => str_repeat('字', 61),
        ])['opening_lines']);
        $this->assertSame('A Longer Title', ReelHeader::title($clip));
    }

    public function test_second_reel_uses_stored_clip_timing_without_another_provider_request(): void
    {
        $this->rebuildIsolatedMediaSchema();
        (require base_path('database/migrations/2026_05_24_134033_create_ai_usage_logs_table.php'))->up();
        (require base_path('database/migrations/2026_11_29_210000_add_lyrics_usage_capability_and_model.php'))->up();
        (require base_path('database/migrations/2026_11_30_020000_add_lyrics_attempt_metadata.php'))->up();
        Http::preventStrayRequests();
        config(['ai.gemini.api_key' => 'synthetic-key', 'ai.gemini.base_url' => 'https://gemini.test']);
        Http::fake(['gemini.test/*' => Http::sequence()->push([
            'modelVersion' => 'gemini-2.5-flash',
            'usageMetadata' => ['promptTokenCount' => 200, 'candidatesTokenCount' => 20,
                'thoughtsTokenCount' => 10, 'promptTokensDetails' => [
                    ['modality' => 'TEXT', 'tokenCount' => 100], ['modality' => 'AUDIO', 'tokenCount' => 100],
                ]],
            'candidates' => [[
            'finishReason' => 'STOP',
            'content' => ['parts' => [['text' => '{"segments":[{"line_id":1,"start":0.1,"end":0.9}]}']]],
        ]]])->push([], 429)]);
        $owner = User::factory()->create();
        $clip = Clip::create(['user_id' => $owner->id, 'title' => 'Synthetic song', 'lyrics_input' => 'Known words',
            'language' => 'en', 'script_direction' => 'ltr', 'status' => 'ready', 'visibility' => 'private', 'slug' => (string) Str::uuid()]);
        $job = GenerationJob::create(['clip_id' => $clip->id, 'user_id' => $owner->id,
            'job_class' => GenerateReelJob::class, 'status' => 'running']);
        $workspace = sys_get_temp_dir().'/lyric-cache-test-'.bin2hex(random_bytes(8));
        mkdir($workspace, 0700);
        try {
            $audio = $workspace.'/test.wav';
            (new Process(['/usr/bin/ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'sine=d=1', $audio]))->mustRun();
            LocalProcess::fake(function () use ($workspace) {
                file_put_contents($workspace.'/mms-output.json', json_encode([
                    ['line_id' => 1, 'start' => .1, 'end' => .9, 'words' => [
                        ['index' => 0, 'text' => 'Known', 'start' => .1, 'end' => .3],
                        ['index' => 1, 'text' => 'words', 'start' => .4, 'end' => .9],
                    ]],
                ], JSON_THROW_ON_ERROR));

                return LocalProcess::result();
            });
            $timing = app(ClipLyricTiming::class);
            $first = $timing->resolve($clip, 'audio-asset', $job->id, $audio, $workspace, 1);
            $second = $timing->resolve($clip->fresh(), 'audio-asset', $job->id, $audio, $workspace, 1);
            $this->assertSame($first, $second);
            $this->assertEqualsWithDelta(.35, $second[0]['words'][1]['start'], .0001);
            $this->assertSame(.4, $clip->fresh()->ai_metadata['reel_lyric_timing_v1']['mms'][0]['words'][1]['start']);
            config(['reels.word_lead_ms' => 100]);
            $retimed = $timing->resolve($clip->fresh(), 'audio-asset', $job->id, $audio, $workspace, 1);
            $this->assertEqualsWithDelta(.30, $retimed[0]['words'][1]['start'], .0001);
            Http::assertSentCount(1);
            LocalProcess::assertRanTimes(fn () => true, 1);
            $this->assertDatabaseCount('ai_usage_logs', 1);
            $this->assertDatabaseHas('ai_usage_logs', ['generation_job_id' => $job->id, 'capability' => 'lyrics',
                'status' => 'success', 'provider_cost_usd' => 0.000205]);
            $timing->resolve($clip->fresh(), 'new-audio-asset', $job->id, $audio, $workspace, 1);
            $this->assertDatabaseHas('ai_usage_logs', ['generation_job_id' => $job->id,
                'status' => 'error', 'error_code' => 'provider_rate_limited', 'provider_cost_usd' => null]);
        } finally {
            File::deleteDirectory($workspace);
        }
    }

    public function test_photo_timing_uses_the_same_local_aligner_without_http(): void
    {
        $this->rebuildIsolatedMediaSchema();
        Http::fake();
        $owner = User::factory()->create();
        $clip = Clip::create(['user_id' => $owner->id, 'title' => 'Synthetic song',
            'lyrics_input' => "Known words\nNext line", 'language' => 'ps', 'script_direction' => 'rtl',
            'status' => 'ready', 'visibility' => 'private', 'slug' => (string) Str::uuid()]);
        $job = GenerationJob::create(['clip_id' => $clip->id, 'user_id' => $owner->id,
            'job_class' => GenerateReelJob::class, 'status' => 'running']);
        $workspace = sys_get_temp_dir().'/photo-timing-'.bin2hex(random_bytes(8));
        mkdir($workspace, 0700);
        try {
            $audio = $workspace.'/test.wav';
            (new Process(['/usr/bin/ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', 'sine=d=3', $audio]))->mustRun();
            LocalProcess::fake(function () use ($workspace) {
                file_put_contents($workspace.'/mms-output.json', json_encode([
                    ['line_id' => 1, 'start' => .31, 'end' => .93],
                    ['line_id' => 2, 'start' => 1.76, 'end' => 2.5],
                ], JSON_THROW_ON_ERROR));

                return LocalProcess::result();
            });
            $timing = app(ClipLyricTiming::class);
            $first = $timing->resolve($clip, 'asset', $job->id, $audio, $workspace, 3, allowProvider: false);
            $second = $timing->resolve($clip, 'asset', $job->id, $audio, $workspace, 3, allowProvider: false);
            $this->assertSame([.31, 1.76], array_column($first, 'start'));
            $this->assertSame($first, $second);
            LocalProcess::assertRanTimes(fn () => true, 1);
            Http::assertNothingSent();
        } finally {
            File::deleteDirectory($workspace);
        }
    }

    private function orangeCenter(string $path): float
    {
        $rgba = (new Process(['/usr/bin/ffmpeg', '-v', 'error', '-i', $path, '-f', 'rawvideo', '-pix_fmt', 'rgba', '-']))->mustRun()->getOutput();
        $sum = $count = 0;
        for ($i = 0, $length = strlen($rgba); $i < $length; $i += 4) {
            if (substr($rgba, $i, 4) === "\xe8\x73\x2a\xff") {
                $sum += intdiv($i, 4) % 912;
                $count++;
            }
        }
        $this->assertGreaterThan(100, $count, 'The orange highlight is present.');

        return $sum / $count;
    }

    private function assertAssetBounds(string $path, int $x, int $y, int $width, int $height): void
    {
        $size = getimagesize($path);
        $this->assertSame([$width, $height], [$size[0], $size[1]]);
        $this->assertGreaterThanOrEqual(192, $y);
        $this->assertLessThanOrEqual(1662, $y + $height);
        $this->assertLessThanOrEqual(912, $x + $width);
    }
}
