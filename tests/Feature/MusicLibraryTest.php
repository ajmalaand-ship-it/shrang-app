<?php

namespace Tests\Feature;

use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\MusicGuide;
use App\Services\Pashto\OpenMusic;
use App\Services\MusicLibrary;
use App\Services\Reels\LyricTiming;
use App\Services\SongTakes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class MusicLibraryTest extends TestCase
{
    private MusicLibrary $library;

    private User $owner;

    private string $path;

    public function test_qawwali_guides_and_refund(): void
    {
        $this->post(route('admin.ai.update'),['key'=>'pashto_lyria_four','value'=>'admins'])->assertRedirect();
        $this->patch('/admin/languages/ps', ['enabled'=>1])->assertRedirect();
        $this->get('/ps/styles/sufi-kalam')->assertStatus(301)->assertRedirect('/ps/styles');
        self::assertTrue(\App\Services\PromptService::restrictedStyle('qawwali', null, 'ps'));
        self::assertFalse(\App\Services\PromptService::restrictedStyle('qawwali', null, 'ur'));
        foreach ([65,70,75] as $duration) $this->addPiece(true,OpenMusic::QAWWALI,$duration);
        $words = trim(str_repeat("د سهار رڼا په باغ کې د غرونو لارې دي\n",10));
        $sent = [];
        config(['ai.gemini.api_key'=>'synthetic']);
        Http::fake(['*/v1beta/interactions'=>function ($request) use (&$sent,$words) {
            $input = $request['input'];
            $sent[] = strlen(base64_decode($input[1]['data']));
            self::assertStringStartsWith("My sound\nPashto qawwali party.",$input[0]['text']);
            self::assertStringEndsWith("About 155 seconds.\n".\App\Services\Pashto\ManualMusic::PRONUNCIATION."\n\nLyrics:\n".$words,$input[0]['text']);
            if (count($sent)!==3) return Http::response(['error'=>['code'=>'invalid_audio']],400);
            return Http::response(['id'=>'fixture','steps'=>[['type'=>'model_output','content'=>[
                ['type'=>'text','text'=>$words],['type'=>'audio','data'=>$input[1]['data']],
            ]]]]);
        }]);
        $balance = fn () => app(\App\Services\CreditService::class)->spendableBalance($this->owner->fresh());
        foreach (['done','failed'] as $status) {
            $before = $balance();
            $this->post(route('create.song'),['visibility'=>'private','submission_token'=>(string)Str::uuid(),
                'language'=>'ps','song_length'=>60,'style'=>'qawwali','creative_direction'=>'My sound',
                'voice'=>'female','lyrics'=>$words,'pronounce'=>0])->assertSessionHasNoErrors();
            $job = GenerationJob::whereStatus('pending')->where('job_class',GenerateSongJob::class)->sole();
            app()->call([Queue::pushed(GenerateSongJob::class)->last(),'handle']);
            self::assertSame($status,$job->refresh()->status);
            if ($status==='failed') self::assertSame($before,$balance());
            else self::assertLessThan($before,$balance());
        }
        self::assertCount(6,$sent);
        self::assertCount(3,array_unique($sent));
        self::assertGreaterThan(1500000,min($sent));
    }

    public function test_qawwali(): void
    {
        foreach ([100=>155,200=>280,270=>300] as $count=>$seconds) {
            self::assertSame($seconds, \App\Services\Pashto\Qawwali::seconds(str_repeat('غر ', $count)));
        }
        foreach (['female'=>'Strong female lead', 'duet'=>'Male and female lead', 'male'=>'Strong, high male lead'] as $voice=>$lead) {
            $text = \App\Services\Pashto\Qawwali::prompt('words', $voice, 'My sound', 42);
            self::assertStringContainsString("Then tabla and hand claps. $lead;", $text);
            self::assertStringEndsWith("In the style of this recording. About 42 seconds.\nLyrics:\nwords", $text);
        }
        $this->checkOpenStyle(OpenMusic::QAWWALI);
    }

    public function test_mangay_scope_and_sound(): void
    {
        $user = User::factory()->create(['role'=>'user','is_active'=>true]);
        self::assertSame([],OpenMusic::mangayLengths($user));
        self::assertTrue(\App\Services\PromptService::restrictedStyle(OpenMusic::MANGAY,$user,'ps'));
        self::assertFalse(OpenMusic::applies(true,'lyria-3.5','ps',OpenMusic::MANGAY));
        self::assertFalse(OpenMusic::applies(false,'lyria-4','ps',OpenMusic::MANGAY));
        self::assertFalse(OpenMusic::applies(true,'lyria-4','fa_af',OpenMusic::MANGAY));
        $this->get(route('admin.library'))->assertOk()->assertSee('Sitar and Mangay')->assertSee('summary class="sh-btn sh-btn--primary"',false);
        $last = null;
        foreach (['no_preference','no_preference','female','duet','choir'] as $i=>$voice) {
            $last = \App\Services\Pashto\Performance::choose(OpenMusic::MANGAY,$voice,'',['grief'=>true],[],$last);
            $text = OpenMusic::mangayPrompt(['lyrics'=>'words'],$last+['mangay_colour'=>$i],$voice,'',60,false);
            self::assertStringContainsString(['A man','A woman','A woman','take turns singing','his friends answer'][$i],$text);
            self::assertStringContainsString('Only two instruments',$text);
            self::assertStringNotContainsString('grieving',$text);
        }
        $pick = \App\Services\Pashto\Performance::choose(OpenMusic::MANGAY,'male','Female, violin only',[],[]);
        $text = OpenMusic::mangayPrompt(['lyrics'=>'words'],$pick+['mangay_colour'=>0],'male','Female, violin only',60,false);
        self::assertStringContainsString('A woman',$text);
        self::assertStringContainsString('Only two instruments',$text);
        self::assertStringNotContainsString('violin',$text);
        $this->actingAs($user)->get(route('create'))->assertOk()->assertDontSee('sitar_mangay');
    }

    public function test_mangay_lengths_library_and_captions(): void
    {
        $this->checkOpenStyle(OpenMusic::MANGAY);
    }

    public function test_mangay_rotation_start_and_full_guide(): void
    {
        $a = $this->addPiece(true, OpenMusic::MANGAY, 76);
        $choose = fn ($seconds) => $this->library->choose(OpenMusic::MANGAY,true,null,true,$seconds);
        $duration = function ($choice,$length) {
            $file = $this->path.'/probe.mp3';
            file_put_contents($file,base64_decode($this->library->excerpt($choice,$length)));
            return (float)(new Process(['ffprobe','-v','quiet','-show_entries','format=duration','-of','csv=p=0',$file]))->mustRun()->getOutput();
        };
        self::assertSame('direct',$choose(60)['mode']);
        $this->get(route('admin.library',['section'=>'sitar_mangay']))->assertOk()->assertSee('data-mangay',false)->assertSee('Recording start (seconds)');
        $this->post(route('admin.library.update',$a),['action'=>'save','mode'=>'direct','start'=>16])->assertSessionHasNoErrors();
        $direct = $choose(60);
        self::assertSame([$a,16,'direct'],[$direct['id'],$direct['start'],$direct['mode']]);
        self::assertEqualsWithDelta(60,$duration($direct,60),.2);
        $short = $choose(61);
        self::assertSame([0,'style'],[$short['start'],$short['mode']]);
        self::assertEqualsWithDelta(76,$duration($short,61),.2);
        $b = $this->addPiece(true,OpenMusic::MANGAY,310);
        self::assertSame($b,$choose(120)['id']);
        self::assertSame($a,$choose(60)['id']);
        self::assertSame($b,$choose(60)['id']);
        $this->post(route('admin.library.update',$b),['action'=>'save','mode'=>'style','start'=>20])->assertSessionHasNoErrors();
        $this->post(route('admin.library.update',$a),['action'=>'off'])->assertSessionHasNoErrors();
        self::assertEqualsWithDelta(300,$duration($choose(60),60),.2);
    }

    public function test_mangay_calls_and_caption_timing(): void
    {
        $last = [];
        $claps = 0;
        $words = "د سهار رڼا\nپه باغ کې ګلونه";
        for ($i=0;$i<18;$i++) {
            $prompt = OpenMusic::mangayPrompt(['lyrics'=>$words],['mangay_colour'=>0,'mangay_turn'=>$i],'male','',60,true);
            [$header,$body] = explode("Lyrics:\n",$prompt);
            self::assertSame($words,$body);
            $calls = array_filter(OpenMusic::CALLS,fn ($call)=>str_contains($header,$call));
            self::assertContains(count($calls),[1,2]);
            self::assertSame([],array_intersect($calls,$last));
            foreach ($calls as $call) self::assertSame(1,substr_count($header,$call));
            $last = $calls;
            $claps += (int)str_contains($header,'clap softly');
        }
        self::assertSame(6,$claps);
        $plain = ['او کنه!', 'مه خوارېږې!', 'شاباس، منګي ته درز ورکړه!'];
        foreach (OpenMusic::CALLS as $i=>$call) {
            self::assertNotNull(\App\Services\Pashto\Marks::additions($plain[$i],$call));
            $plan = "[0:01 - 0:04] دَ سهار رڼا\n[0:05 - 0:06] $call\n[0:08 - 0:12] په باغ کې ګلونه";
            $edit = encrypt(['plan'=>$plan]);
            self::assertSame($words,OpenMusic::captions($words,$words,$edit,true));
            self::assertNull(OpenMusic::captions($words,$words,$edit));
            $cues = \App\Services\Reels\ClipLyricTiming::sungLines(LyricTiming::lines($words),$plan,15,true);
            self::assertEquals([1,8],array_column($cues,'start'));
        }
    }

    public function test_mangay_empty_and_refusals_never_send_plain_text(): void
    {
        $this->post(route('admin.ai.update'),['key'=>'pashto_lyria_four','value'=>'admins'])->assertRedirect();
        $words = "د سهار رڼا\nپه باغ کې ګلونه\nد سیند څپې\nد غرونو لارې";
        $submit = fn () => $this->post(route('create.song'),['visibility'=>'private','submission_token'=>(string)Str::uuid(),
            'language'=>'ps','song_length'=>180,'style'=>OpenMusic::MANGAY,'voice'=>'male','lyrics'=>$words,'pronounce'=>0]);
        $submit()->assertSessionHasErrors(['style'=>'Add a recording for this style first.']);
        self::assertSame(0,DB::table('credit_reservations')->count());
        Queue::assertNothingPushed();
        $a = $this->addPiece(true,OpenMusic::MANGAY,65);
        $sent = [];
        config(['ai.gemini.api_key'=>'synthetic']);
        Http::fake(['*/v1beta/models/*'=>Http::response([],400),'*/v1beta/interactions'=>function ($request) use (&$sent,$words) {
            $sent[] = [$request['model'],is_array($request['input']),strlen($request['input'][1]['data'] ?? 0)];
            if (count($sent)!==3) return Http::response(['error'=>['code'=>'invalid_audio']],400);
            return Http::response(['id'=>'fixture','steps'=>[['type'=>'model_output','content'=>[
                ['type'=>'text','text'=>$words],['type'=>'audio','data'=>$request['input'][1]['data']],
            ]]]]);
        }]);
        $balance = fn () => app(\App\Services\CreditService::class)->spendableBalance($this->owner->fresh());
        foreach ([1,3,5] as $total) {
            if ($total===3) $b = $this->addPiece(true,OpenMusic::MANGAY,80);
            $before = $balance();
            $submit()->assertSessionHasNoErrors();
            $job = GenerationJob::whereStatus('pending')->where('job_class',GenerateSongJob::class)->sole();
            app()->call([Queue::pushed(GenerateSongJob::class)->last(),'handle']);
            self::assertCount($total,$sent);
            self::assertSame($total===3?'done':'failed',$job->refresh()->status);
            $meta = $job->request_metadata;
            if ($total===3) {
                self::assertNotSame($meta['mangay_refused'][0],$meta['music_library']['id']);
                self::assertLessThan($before,$balance());
            } else {
                self::assertSame($before,$balance());
                self::assertCount($total===1?1:2,array_unique($meta['mangay_refused']));
            }
        }
        foreach ($sent as [$model,$attached,$bytes]) {
            self::assertSame('lyria-4',$model);
            self::assertTrue($attached);
            self::assertGreaterThan(60000,$bytes);
        }
    }

    private function checkOpenStyle(string $style): void
    {
        $mangay = $style === OpenMusic::MANGAY;
        $id = $this->addPiece();
        $this->library->change(function (&$catalog) use ($id,$style) {
            $catalog['pieces'][$id]['style'] = $style;
            $catalog['pieces'][$id]['mode'] = 'direct';
        });
        $this->post(route('admin.library.update',$id), ['action'=>'save','mode'=>'direct','start'=>0])->assertSessionHasNoErrors();
        $this->post(route('admin.ai.update'), ['key'=>'pashto_lyria_four','value'=>'admins'])->assertRedirect();
        config(['ai.gemini.api_key'=>'synthetic','ai.pashto.openai_enabled'=>true,
            'ai.pashto.providers'=>['main'=>'openai','backup'=>'gemini'],'ai.pashto.openai_key'=>'synthetic']);
        $this->post(route('admin.ai.update'), ['key'=>'new_voice_choices','value'=>'on'])->assertSessionHasNoErrors();
        if ($mangay) {
            $this->get(route('create',['lang'=>'ps']))->assertOk()->assertSeeInOrder(['rubab_tabla','sitar_mangay','qawwali']);
            self::assertSame([60,180,240,300], OpenMusic::mangayLengths($this->owner));
            $data = ['style'=>$style,'language_choice'=>'ps'];
            app(\App\Services\PoemLanguage::class)->resolve($data, 'په شنه دره کې', 'ps', $this->owner);
            self::assertSame($style, $data['style']);
            $pair = "لمر راختلی\nد غره پر سر رڼا خپره شوه";
            self::assertSame($pair, OpenMusic::arrange($pair,$pair,'tappa')['lyrics']);
        }
        $audio = base64_encode(file_get_contents($this->library->root()."/$id/music.mp3"));
        $sent = [];
        Http::fake([
            'https://api.openai.com/*'=>fn($r)=>Http::response(['output'=>[['content'=>[['text'=>json_encode(['marked_lyrics'=>preg_replace('/(\p{L})(?=\p{L})/u','$1َ',$r['input'])])]]]]]),
            '*/v1beta/models/*'=>fn()=>Http::response(['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[['text'=>json_encode([
                'form'=>'free','theme'=>'loss','energy'=>'medium','speaker'=>'unknown','world'=>'Afghan','grief'=>true])]]]]]]),
            '*/v1beta/interactions'=>function ($request) use (&$sent,$audio,$mangay) {
                $input = $request['input'];
                $sent[] = $prompt = is_string($input) ? $input : $input[0]['text'];
                $words = explode("Lyrics:\n",$prompt)[1];
                if ($mangay) {
                    $call = collect(OpenMusic::CALLS)->first(fn ($line)=>str_contains($prompt,$line));
                    self::assertNotNull($call);
                    self::assertStringNotContainsString($call,$words);
                    $words .= "\n".$call;
                }
                return Http::response(['id'=>'fixture','steps'=>[['type'=>'model_output','content'=>[
                    ['type'=>'text','text'=>$words."\n".explode("\n",$words)[0]],['type'=>'audio','data'=>$audio],
                ]]]]);
            },
        ]);
        $poem = "د لمر په غېږ کې رڼا ده\nد ګل په زړه کې رڼا ده\nپر شنو پاڼو وږمه تېره شوه\nد غره په سر کې رڼا ده";
        $previous = null;
        $cases = [180=>'choir',240=>'male',300=>'no_preference'];
        if ($mangay) {
            $cases[60] = 'no_preference';
            $this->post(route('create.song'), ['visibility'=>'private','submission_token'=>(string)Str::uuid(),
                'language'=>'ps','song_length'=>30,'style'=>$style,'voice'=>'male','lyrics'=>$poem,'pronounce'=>1])
                ->assertSessionHasErrors('song_length');
        }
        foreach ($cases as $seconds=>$voice) {
            $this->post(route('create.song'), ['visibility'=>'private','submission_token'=>(string)Str::uuid(),
                'language'=>'ps','song_length'=>$seconds,'style'=>$style,'voice'=>$voice,'lyrics'=>$poem,'pronounce'=>1])
                ->assertSessionHasNoErrors();
            $job = GenerationJob::where('job_class',GenerateSongJob::class)->whereStatus('pending')->sole();
            app()->call([Queue::pushed(GenerateSongJob::class)->last(),'handle']);
            self::assertSame('done',$job->refresh()->status);
            $meta = $job->request_metadata;
            $text = end($sent);
            self::assertSame(false,str_contains($text,'scale heard in this recording'));
            self::assertSame(true,isset($meta['music_library']['id']));
            if ($mangay) {
                self::assertSame($voice==='choir',str_contains($text,'his friends answer'));
                self::assertStringContainsString('Afghan hujra',$text);
                self::assertStringContainsString('Use the whole recording',$text);
                if ($seconds===300 || $seconds===60) self::assertStringStartsWith($seconds===300?'A man':'A woman',$text);
            } else {
                self::assertStringStartsWith('Pashto qawwali party.', $text);
            }
            self::assertStringNotContainsString('grieving',$text);
            self::assertStringNotContainsString('[Verse',$text);
            if ($mangay) self::assertNotSame($previous,$meta['performance']['mangay_colour']);
            if ($mangay) $previous = $meta['performance']['mangay_colour'];
            self::assertSame($mangay ? OpenMusic::seconds($poem,$seconds) : \App\Services\Pashto\Qawwali::seconds($poem),$meta['open_music']['seconds']);
            self::assertSame($poem, $job->clip->lyrics_input);
            if (!$mangay) {
                $asset = $job->clip->mediaAssets()->where('type','song_audio')->sole();
                $this->get(route('studio.show',$job->clip))->assertOk()->assertSee('Qawwali');
                $this->get($asset->delivery_url)->assertOk();
                $this->get($asset->download_url)->assertOk()->assertDownload();
                Queue::assertPushed(\App\Jobs\GenerateCoverImageJob::class);
            }
            self::assertSame(4,count(LyricTiming::lines(explode("Lyrics:\n",$text)[1])));
            self::assertSame($poem."\n".explode("\n",$poem)[0],\App\Services\Reels\ClipLyricTiming::lyrics($job->clip));
        }
    }

    public function test_open_music_defaults_yield_to_the_sound_description(): void
    {
        $plan = ['form'=>'ghazal', 'lyrics'=>"د غره پر سر رڼا ده\nپه شنه دره رڼا ده"];
        $singer = "A man in his late thirties with a deep, warm voice sings for about 60 seconds.\n";
        $order = OpenMusic::instrumentOrder(null);
        $list = 'Choose what suits the poem from '.implode(', ', $order).', and let them take turns. ';
        $low = 'Drums and bass stay soft under the voice and rise only when needed. ';
        $end = 'Singer and music together. Find the melody, repeats and breaks yourself. Sing only the written words. End soon after the last line.'
            ."\nEvery two lines belong together; the opening couplet may return.\nLyrics:\n".$plan['lyrics'];
        foreach ([true, false] as $sample) {
            $head = $singer.'Modern Pashto studio song'.($sample ? ' in the style of this music' : '').', sung in Pashto. ';
            foreach ([
                ['', [], $list.$low],
                ['Warm and gentle', [], $list.$low],
                ['Use a harmonium', [], $low],
                ['Use a dulcimer', ['instruments'=>true], $low],
                ['Strong voice, gentle drums', ['instruments'=>true], $list.$low],
                ['sad and slow', ['mood'=>true], $list.$low],
                ['Piano only', ['instruments'=>true], $low],
                ['strong drums', ['instruments'=>true], $list],
                ['Make the drums louder', [], $list],
                ['قوي ډرمونه', [], $list],
                ['Guitar with loud drums', ['instruments'=>true], ''],
            ] as [$sound, $constraints, $defaults]) {
                $prefix = $sound === '' ? '' : "Creative direction: $sound\n";
                self::assertSame($prefix.$head.$defaults.$end,
                    OpenMusic::prompt($plan, ['instrument_order'=>$order, 'constraints'=>$constraints], 'male', $sound, 60, $sample));
            }
        }
        Http::assertNothingSent();
    }

    public function test_open_music_refuses_cut_reordered_or_extra_words_and_uncertain_captions(): void
    {
        $source = "د باغ شنې پاڼې\nیو سپین ګل\nسیوری اوږد شو";
        $plan = OpenMusic::arrange($source, $source, null);
        self::assertSame('free', $plan['form']);
        $prompt = OpenMusic::prompt($plan, ['instrument_order'=>OpenMusic::instrumentOrder(null)], 'male', 'Warm sound', 30, false);
        self::assertStringStartsWith("Creative direction: Warm sound\n", $prompt);
        self::assertStringNotContainsString('in the style of this music', $prompt);
        self::assertSame(60, OpenMusic::seconds(str_repeat($source."\n", 5), 60));
        self::assertSame(75, OpenMusic::seconds(implode("\n", array_fill(0,8,'د سپینو غرونو لارې')),180));
        foreach (["د باغ شنې پاڼې", implode("\n", array_reverse(explode("\n",$source))),
            str_replace('ګل','باد',$source), $source."\nپردی غږ"] as $wrong) {
            $bad = str_replace($source, $wrong, $prompt);
            try {
                OpenMusic::guard($source, ['lyrics'=>$wrong,'prompt'=>$bad,'song_retry_request'=>['prompt'=>$bad]]);
                self::fail('Unverified lyrics passed.');
            } catch (\LogicException) {
                self::assertNull(OpenMusic::captions($source, $source, encrypt(['plan'=>$wrong])));
            }
        }
        self::assertNull(OpenMusic::captions($source, $source, null));
        $clip = new Clip(['lyrics_input'=>$source,'ai_metadata'=>['open_order_known'=>false]]);
        self::assertSame('', \App\Services\Reels\ClipLyricTiming::lyrics($clip));
        self::assertFalse(OpenMusic::applies(false,'lyria-4','ps',OpenMusic::STYLE));
        self::assertFalse(OpenMusic::applies(true,'lyria-3.5','ps',OpenMusic::STYLE));
        self::assertFalse(OpenMusic::applies(true,'lyria-4','fa_af',OpenMusic::STYLE));
        self::assertFalse(OpenMusic::applies(true,'lyria-4','ps',''));
        Http::assertNothingSent();
    }

    public function test_open_music_follows_all_four_poems_and_uses_the_returned_order(): void
    {
        $ids = [$this->addPiece(), $this->addPiece()];
        $this->library->change(function (&$catalog) use ($ids) {
            foreach ($ids as $i => $id) {
                $catalog['pieces'][$id]['style'] = OpenMusic::STYLE;
                $catalog['pieces'][$id]['ghazal_start'] = 3 + $i;
                $catalog['pieces'][$id]['mode'] = 'direct';
            }
        });
        $this->post(route('admin.library.update', $ids[0]), ['action'=>'save','mode'=>'style','start'=>0])->assertSessionHasNoErrors();
        app(AdminSettingsService::class)->savePashtoPronunciation(array_fill_keys([30,60,180], false), 'eastern', $this->owner->id);
        $this->post(route('admin.ai.update'), ['key'=>'pashto_lyria_four','value'=>'admins'])->assertRedirect();
        config(['ai.gemini.api_key'=>'synthetic']);
        $form = '';
        $sent = [];
        Http::fake(['*/v1beta/models/*' => function ($request) use (&$form) {
            self::assertArrayHasKey('form', $request['generationConfig']['responseSchema']['properties']);
            $data = ['form'=>$form,'theme'=>'nature','energy'=>'medium','speaker'=>'unknown','world'=>'Afghan','grief'=>false];

            return Http::response(['candidates'=>[['finishReason'=>'STOP','content'=>['parts'=>[['text'=>json_encode($data)]]]]]]);
        }, '*/v1beta/interactions' => function ($request) use (&$sent) {
            $input = $request['input'];
            $sent[] = $input[0]['text'];
            $words = explode("Lyrics:\n", $input[0]['text'])[1];
            $plan = "# Studio\n> Music notes\n## Verse\n".$words."\n## Return\n".explode("\n", $words)[0];

            return Http::response(['id'=>'fixture','steps'=>[['type'=>'model_output','content'=>[
                ['type'=>'text','text'=>$plan], ['type'=>'audio','data'=>$input[1]['data']],
            ]]]]);
        }]);
        $poems = [
            'ghazal'=>"د لمر په غېږ کې رڼا ده\nد ګل په زړه کې رڼا ده\nپر شنو پاڼو وږمه تېره شوه\nد غره په سر کې رڼا ده",
            'stanza'=>"د شنو غونډیو پر سر باد لګي\nد پاڼو سیوري ورو ورو خوځي\nله لرې سپینې وریځې راځي\nد کلي ماشومان راپاڅي\nد سیند له غاړې غږ راځي\nد بڼ پر لاره ګلان خاندي\nوړې مرغۍ په څانګو کښېني\nزموږ په کلي سهار کېږي",
            'tappa'=>"د ګل په پاڼه\nد سپینو غرونو پر سر باد لګي\nد بڼ په لاره\nد کلي ماشومان سندرې وايي",
            'free'=>"پر دېوال مې سیوری لنډ شو\nیوه وړه پاڼه\nله کړکۍ ورو تېره شوه",
        ];
        $previous = null;
        foreach ($poems as $form => $poem) {
            $this->post(route('create.song'), ['visibility'=>'private','submission_token'=>(string) Str::uuid(),
                'language'=>'ps','song_length'=>180,'style'=>OpenMusic::STYLE,'voice'=>'male','lyrics'=>$poem])->assertSessionHasNoErrors();
            $queued = Queue::pushed(GenerateSongJob::class)->last();
            app()->call([$queued, 'handle']);
            $job = GenerationJob::where("clip_id", Clip::where("lyrics_input", $poem)->sole()->id)->where("job_class", GenerateSongJob::class)->sole();
            $meta = $job->request_metadata;
            self::assertSame('done', $job->status);
            self::assertSame($form, $meta['open_music']['form']);
            self::assertSame('style', $meta['music_library']['mode']);
            self::assertSame(count($sent) % 2 ? 0 : 4, $meta['music_library']['start']);
            $prompt = end($sent);
            $order = $meta['performance']['instrument_order'];
            $traditional = ['harmonium', 'rubab', 'tabla', 'flute'];
            self::assertEqualsCanonicalizing([...$traditional, 'guitar', 'keyboard', 'piano', 'strings'], $order);
            self::assertNotSame($previous, $order[0]);
            $previous = $order[0];
            for ($i = 1; $i < 8; $i++) {
                self::assertNotSame(in_array($order[$i-1], $traditional, true), in_array($order[$i], $traditional, true));
            }
            self::assertStringContainsString('Modern Pashto studio song in the style of this music, sung in Pashto. '
                .'Choose what suits the poem from '.implode(', ', $order).', and let them take turns. '
                .'Drums and bass stay soft under the voice and rise only when needed.', $prompt);
            app(\App\Services\Pashto\Performance::class)->forJob($job->fresh(), 'lyria-4', 'ps', OpenMusic::STYLE,
                $prompt, $poem, OpenMusic::STYLE, 'male', '', false);
            self::assertSame($order, $job->fresh()->request_metadata['performance']['instrument_order']);
            self::assertStringContainsString(OpenMusic::HINTS[$form], $prompt);
            self::assertStringNotContainsString('[Chorus]', $prompt);
            $lines = explode("\n", $poem);
            $size = match ($form) {'ghazal','tappa'=>2,'stanza'=>4,default=>3};
            $expected = implode("\n\n", array_map(fn ($group)=>implode("\n",$group), array_chunk($lines,$size)));
            self::assertStringEndsWith("Lyrics:\n".$expected, $prompt);
            self::assertSame($poem."\n".$lines[0], \App\Services\Reels\ClipLyricTiming::lyrics($job->clip));
            self::assertSame($poem, $job->clip->lyrics_input);
            self::assertSame(OpenMusic::seconds($poem,180), $meta['song_outbound_attempts'][0]['mode']['duration_seconds']);
            $panel = SongTakes::panel($job->clip, SongTakes::primary($job->clip));
            self::assertSame([...$lines, $lines[0]], array_column($panel['lines'], 'text'));
            $this->get(route('studio.show', $job->clip))->assertOk()->assertSee($poem."\n".$lines[0]);
        }
        self::assertCount(4, $sent);
        $this->library->change(function (&$catalog) use ($ids) {
            $catalog['pieces'][$ids[0]]['on'] = false;
        });
        self::assertSame('empty', $this->library->choose(OpenMusic::STYLE, true, open:true)['reason']);
        self::assertSame($ids[1], $this->library->choose(OpenMusic::STYLE, true, open:true)['id']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        Http::preventStrayRequests();
        $paths = array_filter(glob(database_path('migrations/*.php')), fn ($p) => ! str_ends_with($p, '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php'));
        Artisan::call('migrate', ['--realpath' => true, '--path' => array_values($paths)]);
        Queue::fake();
        $this->owner = User::factory()->create(['role' => 'admin', 'is_active' => true, 'credit_balance' => 200]);
        $this->actingAs($this->owner);
        $this->path = storage_path('framework/testing/'.Str::uuid());
        File::ensureDirectoryExists($this->path.'/app');
        app()->useStoragePath($this->path);
        $this->library = app(MusicLibrary::class);
    }

    protected function tearDown(): void
    {
        if (isset($this->path)) {
            File::deleteDirectory($this->path);
        }
        parent::tearDown();
    }

    private function addPiece(bool $approve = true, string $style = 'modern_ghazal', int $seconds = 36): string
    {
        $file = $this->path.'/sample.mp3';
        (new Process(['ffmpeg', '-loglevel', 'error', '-y', '-f', 'lavfi', '-i', "sine=frequency=440:duration=$seconds", '-metadata', 'title=private-tag', $file]))->mustRun();
        $this->post(route('admin.library.store'), [
            'recording' => new UploadedFile($file, 'sample.mp3', test: true), 'rights' => 'on', 'permission' => 'Private grant', 'instrumental' => 'on',
            'date' => today()->toDateString(), 'name' => 'Private sample', 'style' => $style,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $id = array_key_last($this->library->catalog()['pieces']);
        $this->library->change(function (&$catalog) use ($id) {
            $catalog['pieces'][$id]['state'] = 'review';
            $catalog['pieces'][$id]['review'] = false;
            $dir = $this->library->root().'/'.$id;
            copy("$dir/original.mp3", "$dir/music.mp3");
        });
        if ($approve) {
            $this->post(route('admin.library.update', $id), ['action' => 'approve'])->assertRedirect();
        }

        return $id;
    }

    public function test_library_tabs_remember_the_style_and_do_not_change_recordings(): void
    {
        $id = $this->addPiece(true, 'romantic');
        $other = $this->addPiece(false, 'qawwali');
        $this->library->change(function (&$catalog) use ($id, $other) {
            unset($catalog['pieces'][$id]['language']);
            $catalog['pieces'][$other]['name'] = 'Second sample';
        });
        $before = $this->library->catalog();
        $this->get(route('admin.library', ['section'=>'romantic']))->assertOk()
            ->assertSeeText('1 recording in use.')->assertSeeText('Private sample')->assertDontSeeText('Second sample')
            ->assertSee('class="dot"',false)->assertDontSeeText('No style yet');
        $this->get(route('admin.library'))->assertViewHas('section','romantic');
        foreach (['automatic','slow_ghazal','fast_ghazal','modern_tappa'] as $key) {
            $this->get(route('admin.library',['section'=>$key]))->assertOk()->assertDontSee('name="recording"',false);
            $this->postJson(route('admin.library.store'),['style'=>$key])->assertJsonValidationErrors('style');
            $this->postJson(route('admin.library.update',$id),['action'=>'move','style'=>$key])->assertJsonValidationErrors('style');
        }
        self::assertSame($before,$this->library->catalog());
        $this->library->change(function (&$catalog) use ($id) {unset($catalog['pieces'][$id]['style']);});
        $this->get(route('admin.library',['section'=>'unassigned']))->assertOk()->assertSeeText('No style yet');
        $this->postJson(route('admin.library.update',$id),['action'=>'move','style'=>'sad_migration'])->assertJson(['saved'=>true]);
        $this->get(route('admin.library'))->assertOk()->assertDontSeeText('No style yet');
        $before['pieces'][$id]['style']='sad_migration';
        self::assertEquals($before,$this->library->catalog());
    }

    public function test_library_languages_have_separate_lists_and_rotations_even_for_shared_style_keys(): void
    {
        $ps = $this->addPiece(true,'romantic');
        self::assertSame('ps',$this->library->catalog()['pieces'][$ps]['language']);
        $this->postJson(route('admin.library.store'),['language'=>'fa_af'])->assertStatus(422);
        config(['music-library.languages'=>['ps','fa_af']]);
        $fa = $this->addPiece(true,'romantic');
        $this->library->change(function (&$catalog) use ($ps,$fa) {
            unset($catalog['pieces'][$ps]['language']);
            $catalog['pieces'][$fa]['language']='fa_af';
            $catalog['pieces'][$fa]['name']='Dari sample';
        });
        $this->get(route('admin.library',['language'=>'fa_af','section'=>'romantic']))->assertOk()
            ->assertSeeText('Dari sample')->assertDontSeeText('Private sample');
        $this->get(route('admin.library',['language'=>'ps','section'=>'romantic']))->assertOk()
            ->assertDontSeeText('Dari sample')->assertSeeText('Private sample');
        self::assertSame($ps,$this->library->choose('romantic',true)['id']);
        self::assertSame($fa,$this->library->choose('romantic',true,language:'fa_af')['id']);
        self::assertArrayNotHasKey('id',$this->library->choose('romantic',true,['id'=>$fa]));
        self::assertArrayNotHasKey('id',$this->library->choose('romantic',true,['id'=>$ps],language:'fa_af'));
        self::assertSame(['romantic'=>$ps,'fa_af:romantic'=>$fa],$this->library->catalog()['last']);
        $this->postJson(route('admin.library.update',$fa),['action'=>'move','style'=>'qawwali'])->assertJsonValidationErrors('style');
        $this->library->change(function (&$catalog) use ($fa) {$catalog['pieces'][$fa]['style']=OpenMusic::MANGAY;});
        self::assertArrayNotHasKey('id',$this->library->choose(OpenMusic::MANGAY,true,null,true,60));
    }

    public function test_private_review_rights_rotation_and_deletion(): void
    {
        $this->get(route('admin.library'))->assertOk()->assertSeeText('Add music');
        $this->post(route('admin.library.store'), [])->assertSessionHasErrors(['rights', 'recording', 'permission', 'date']);
        $id = $this->addPiece(false);
        $this->get(route('admin.library'))->assertOk()->assertSeeText('Good, use it');
        $audio = route('admin.library.audio', [$id, 'original']);
        $this->get($audio)->assertOk();
        self::assertSame('empty', $this->library->choose('modern_ghazal', true)['reason']);
        $this->actingAs(User::factory()->create(['role' => 'user', 'is_active' => true]));
        $this->get($audio)->assertForbidden();
        $this->get(route('admin.library'))->assertForbidden();
        $this->post(route('admin.library.audience'), ['audience' => 'everyone'])->assertForbidden();
        $this->actingAs($this->owner);
        $url = route('admin.library.update', $id);
        $this->post($url, ['action' => 'approve'])->assertRedirect();
        $other = $this->addPiece();
        self::assertSame('off', $this->library->choose('modern_ghazal', false)['reason']);
        foreach ([$id, $other, $id] as $expected) {
            self::assertSame($expected, $this->library->choose('modern_ghazal', true)['id']);
        }
        $this->post($url, ['action' => 'off']);
        self::assertSame($other, $this->library->choose('modern_ghazal', true)['id']);
        $this->post($url, ['action' => 'delete'])->assertSessionHasErrors('confirm');
        $this->post($url, ['action' => 'delete', 'confirm' => 'on'])->assertRedirect();
        $this->get($audio)->assertNotFound();
        self::assertDirectoryDoesNotExist($this->library->root().'/'.$id);
    }

    public function test_owner_approved_admin_four_ghazal_payload_lock(): void
    {
        $words = implode("\n", array_map(fn ($n) => "Silver leaf $n", range(1, 12)));
        $job = new GenerationJob;
        $job->setRelation('user', $this->owner);
        // Freeze every lead and colour without storing a recording or a production request.
        $digests = [];
        foreach ([false, true] as $recorded) {
            if ($recorded) {
                $this->addPiece();
            }
            foreach ([30 => 30, 60 => 55, 180 => 166, 300 => 266] as $maximum => $seconds) {
                self::assertSame(['third' => $maximum >= 180, 'seconds' => $seconds], MusicGuide::plan($words, $maximum));
                $lyrics = MusicGuide::classicalLyrics($words, $words, $maximum);
                $odd = $words."\nUnpaired leaf";
                self::assertSame($lyrics, MusicGuide::classicalLyrics($odd, $odd, $maximum));
                foreach (['male', 'female'] as $lead) {
                    foreach (range(0, 5) as $colour) {
                        $header = MusicGuide::header(null, $seconds, true, compact('lead', 'colour'), '');
                        $digests[] = hash('sha256', $header."Lyrics:\n".$lyrics);
                    }
                }
                $job->request_metadata = [];
                $prompt = $header."Lyrics:\n".$lyrics;
                $params = app(MusicGuide::class)->prepare($job, 'modern_ghazal', $seconds, true, compact('lyrics', 'prompt'));
                self::assertSame($recorded, isset($params['music_reference']));
                $params['song_retry_request'] = compact('prompt');
                self::assertSame($lyrics, MusicGuide::guard($params, $words, $words, $maximum));
                self::assertSame($prompt, $params['song_retry_request']['prompt']);
                self::assertSame($prompt, $params['prompt']);
                self::assertSame($lyrics, $params['lyrics']);
            }
        }
        self::assertSame('1cd9815c20415acc242a09e47cd16f36d20fd0b564c3b5f6913a52886a7cea59', hash('sha256', implode('', $digests)));
    }

    public function test_same_classical_text_with_library_off_or_empty(): void
    {
        $words = implode("\n", range(1, 10));
        $job = new GenerationJob;
        $job->setRelation('user', $this->owner);
        $params = ['lyrics' => MusicGuide::classicalLyrics($words, $words, 300)];
        $params['prompt'] = MusicGuide::header(null, 266, true, [], 'male')."Lyrics:\n".$params['lyrics'];
        foreach (['empty', 'off'] as $state) {
            $job->request_metadata = [];
            if ($state === 'off') {
                $this->addPiece();
                $this->post(route('admin.library.audience'), ['audience' => 'off'])->assertSessionHasNoErrors();
            }
            self::assertSame($params, app(MusicGuide::class)->prepare($job, 'modern_ghazal', 266, true, $params));
        }
    }

    public static function pronunciationModes(): array
    {
        return [[true], [false]];
    }

    #[DataProvider('pronunciationModes')]
    public function test_both_modes_and_refusal_in_one_reservation(bool $marks): void
    {
        $id = $this->addPiece();
        $settings = app(AdminSettingsService::class);
        $settings->savePashtoPronunciation(array_fill_keys([30, 60, 180], $marks), 'eastern', $this->owner->id);
        $this->post(route('admin.ai.update'), ['key' => 'pashto_lyria_four', 'value' => 'admins'])->assertRedirect();
        $sent = [];
        config(['ai.pashto.openai_enabled' => true, 'ai.pashto.providers' => ['main' => 'openai', 'backup' => 'gemini'], 'ai.pashto.openai_key' => 'synthetic']);
        Http::fake(['https://api.openai.com/*' => fn ($r) => Http::response(['output' => [['content' => [['text' => json_encode(['marked_lyrics' => $r['input']])]]]]]), '*/v1beta/interactions' => function ($request) use (&$sent) {
            $sent[] = $request->data()['input'];
            if (count($sent) === 1) {
                return Http::response(['error' => ['code' => 'INVALID_ARGUMENT', 'message' => 'Vocals detected. Private material.']], 400);
            }

            return Http::response(['steps' => [['type' => 'model_output', 'content' => [['type' => 'audio', 'data' => base64_encode('fixture')]]]]]);
        }]);
        foreach (['style', 'direct'] as $mode) {
            $this->post(route('admin.library.update', $id), ['action' => 'save', 'mode' => $mode, 'start' => 2])->assertSessionHasNoErrors();
            $this->post(route('create.song'), ['visibility' => 'private', 'submission_token' => (string) Str::uuid(), 'language' => 'ps',
                'song_length' => 180, 'style' => 'modern_ghazal', 'voice' => 'female', 'lyrics' => "د سهار رڼا\nپه باغ کې ګلونه\nد سیند څپې\nد غرونو لارې"])->assertSessionHasNoErrors();
            app()->call([Queue::pushed(GenerateSongJob::class)->last(), 'handle']);
            $job = GenerationJob::where('request_metadata->music_library->mode', $mode)->sole();
            $meta = $job->request_metadata;
            if ($mode === 'style') {
                self::assertSame('voice_found', $meta['song_outbound_attempts'][0]['recording_reason']);
                self::assertSame(400, $meta['song_outbound_attempts'][0]['http_status']);
                self::assertStringNotContainsString('Private material', json_encode($meta));
            }
            self::assertSame($mode === 'style' ? 'declined' : null, $meta['music_library']['reason'] ?? null);
            self::assertSame($mode === 'style' ? 2 : 1, count($meta['song_outbound_attempts']));
            self::assertSame(1, DB::table('credit_reservations')->where('generation_job_id', $job->id)->count());
        }
        self::assertCount(3, $sent);
        self::assertIsString($sent[1]);
        self::assertSame($sent[0][0]['text'], $sent[1]);
        foreach ([0, 2] as $i) {
            self::assertSame('audio/mpeg', $sent[$i][1]['mime_type']);
            self::assertStringNotContainsString('private-tag', base64_decode($sent[$i][1]['data']));
            self::assertStringNotContainsString('Private', json_encode($sent[$i]));
            $prompt = $sent[$i][0]['text'];
            foreach (['About 105 seconds.', 'A woman', 'soft tabla', 'rubab', 'harmonium', '[Refrain]', '[Closing]'] as $token) {
                self::assertStringContainsString($token, $prompt);
            }
            self::assertDoesNotMatchRegularExpression('/aaa|\[Intro\]|180 seconds|BPM|behind the beat|clipped|bluesy|free timing|piano|guitar/i', $prompt);
        }
    }

    public function test_classical_only_for_admin_four_and_complete_couplets(): void
    {
        foreach (['slow_ghazal', 'fast_ghazal', 'tappa', 'modern_tappa'] as $style) {
            self::assertTrue(MusicGuide::locked($style));
        }
        self::assertTrue(MusicGuide::classical(true, 'lyria-4', 'ps', 'modern_ghazal'));
        self::assertFalse(MusicGuide::classical(false, 'lyria-4', 'ps', 'modern_ghazal'));
        self::assertFalse(MusicGuide::classical(true, 'lyria-3.5', 'ps', 'modern_ghazal'));
        $words = implode("\n", range(1, 12));
        foreach ([30 => [1, 2, 1, 2], 60 => [1, 2, 1, 2], 180 => [1, 2, 3, 3, 3, 4, 2, 11, 11, 12, 2, 1, 2], 300 => [1, 2, 3, 3, 4, 2, 5, 5, 5, 6, 2, 7, 7, 8, 2, 11, 11, 12, 2, 1, 2]] as $seconds => $order) {
            $lyrics = MusicGuide::classicalLyrics($words, $words, $seconds);
            preg_match_all('/^\d+$/m', $lyrics, $m);
            self::assertSame($order, array_map('intval', $m[0]));
            self::assertSame(intdiv(count($order), 4), substr_count($lyrics, '[Instrumental]'));
            $captions = MusicGuide::captions($words, $words, $seconds);
            $clip = new Clip(['language' => 'ps']);
            $clip->ai_metadata = ['shortened_song' => ['lyrics' => $captions]];
            $job = new GenerationJob;
            $job->created_at = now();
            $snapshot = SongTakes::snapshot($clip, new MediaAsset, $job);
            self::assertSame($captions, $snapshot['words']);
            self::assertSame($m[0], array_column(LyricTiming::lines($captions), 'text'));
        }
    }

    public function test_long_preview_keeps_the_last_pair(): void
    {
        $text = implode("\n\n", array_map(fn ($n) => ($n - 1)."\n".$n, range(2, 302, 2)));
        $preview = MusicGuide::previewSource($text, $text);
        self::assertSame("1\n2\n\n3\n4\n\n5\n6\n\n7\n8\n\n301\n302", $preview);
    }

    public function test_guard_repairs_repeats_missing_lines_and_breaks_without_changing_the_header(): void
    {
        $words = "1\n2\n3َ\n4\n5\n6";
        $expected = MusicGuide::classicalLyrics($words, $words, 300);
        $break = '[Instrumental]';
        self::assertStringContainsString("1\n2\n\n$break\n\n[Verse 2]\n3َ\n3َ\n3َ\n4\n\n[Refrain]\n2\n\n$break\n\n[Verse 3]\n5\n5\n6\n\n[Refrain]\n2\n\n$break\n\n[Closing]\n1\n2", $expected);
        $header = MusicGuide::header('style', 300, true, [], 'female')."Lyrics:\n";
        foreach (["3َ\n3َ" => '3َ', $break => '', "\n6\n" => "\n", '[Refrain]' => $break] as $needle => $replacement) {
            $broken = str_replace($needle, $replacement, $expected);
            $params = ['voice' => 'female', 'prompt' => $header.$broken, 'lyrics' => $broken, 'song_retry_request' => ['prompt' => $header.$broken]];
            self::assertSame($expected, MusicGuide::guard($params, $words, $words, 300));
            self::assertSame($header.$expected, $params['prompt']);
            self::assertSame($params['prompt'], $params['song_retry_request']['prompt']);
        }
    }

    public function test_middle_repeat_uses_only_spare_time_and_all_profiles_keep_time(): void
    {
        $words = implode("\n", range(1, 8));
        self::assertSame([30 => 1, 60 => 1, 180 => 3, 300 => 5], MusicGuide::limits());
        self::assertSame([1 => 55, 2 => 105, 3 => 166, 4 => 216, 5 => 266], MusicGuide::estimates()[300]);
        foreach ([3, 4, 5] as $count) {
            $words = implode("\n", range(1, 2 * $count));
            $lyrics = MusicGuide::classicalLyrics($words, $words, 300);
            self::assertSame(3, preg_match_all('/^'.(2 * intdiv($count, 2) + 1).'$/m', $lyrics));
            self::assertStringContainsString((2 * $count)."\n\n[Refrain]", $lyrics);
            self::assertDoesNotMatchRegularExpression('/^\\[.*[-,].*\\]$/m', $lyrics);
            self::assertSame(LyricTiming::lines($lyrics), LyricTiming::lines(MusicGuide::captions($words, $words, 300)));
        }
        foreach (['male', 'female'] as $lead) {
            $headers = [];
            foreach (range(0, 5) as $colour) {
                $header = MusicGuide::header('style', 300, true, compact('lead', 'colour'), '');
                self::assertStringContainsString($lead === 'male' ? 'A man' : 'A woman', $header);
                self::assertLessThanOrEqual(45, count(preg_split('/\s+/', trim(explode('. ', $header, 2)[1]))));
                self::assertDoesNotMatchRegularExpression('/behind the beat|clipped|bluesy|free timing|syncopation/i', $header);
                $headers[] = $header;
            }
            self::assertCount(6, array_unique($headers));
        }
    }

    public function test_classical_sample_and_manual_zero_only_override_the_intended_start(): void
    {
        $id = $this->addPiece();
        $this->library->change(function (&$catalog) use ($id) {
            $catalog['audience'] = 'everyone';
            $catalog['pieces'][$id]['start'] = 2;
            $catalog['pieces'][$id]['ghazal_start'] = 5;
        });
        self::assertSame(2, $this->library->choose('modern_ghazal', false)['start']);
        self::assertSame(5, $this->library->choose('modern_ghazal', true)['start']);
        $this->library->change(function (&$catalog) use ($id) {
            $catalog['pieces'][$id]['ghazal_start'] = null;
        });
        self::assertSame('empty', $this->library->choose('modern_ghazal', true)['reason']);
        $this->post(route('admin.library.update', $id), ['action' => 'save', 'mode' => 'style', 'start' => 0])->assertSessionHasNoErrors();
        self::assertSame(0, $this->library->choose('modern_ghazal', true)['start']);
    }
}
