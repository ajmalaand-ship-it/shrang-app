<?php

namespace Tests\Feature;

use App\Jobs\GenerateSongJob;
use App\Jobs\SingLine;
use App\Models\GenerationJob;
use App\Models\User;
use App\Services\OwnerSongs;
use App\Services\SongTakes;
use App\Services\Reels\ClipLyricTiming;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SongEditTest extends TestCase
{
    private User $owner;
    private int $calls=0, $failAt=0;
    private array $heard = [];
    private int $refusals=0;
    private bool $blocked = false;
    private array $editResponse = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->prepareFixtureOwner();
        Http::preventStrayRequests();
        $audio = base64_encode((new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg','-v','error','-f','lavfi',
            '-i','anullsrc=r=48000:cl=stereo','-t',$this->name()==='test_far_lines'?'40':'6','-f','mp3','pipe:1']))->mustRun()->getOutput());
        config(['ai.gemini.api_key'=>'fake','ai.gemini.base_url'=>'https://gemini.test']);
        Http::fake([
            'https://gemini.test/*' => fn () => Http::response(['candidates'=>[['finishReason'=>'STOP',
                'content'=>['parts'=>[['text'=>json_encode(['segments'=>array_map(fn($cue)=>$cue+['confirmed'=>true],$this->heard)])]]]]]]),
            'https://api.openai.com/*' => fn ($r) => Http::response(['output'=>[['content'=>[
                ['text'=>json_encode(['marked_lyrics'=>str_replace('کتاب','کِتاب',$r['input'])])],
            ]]]]),
            '*/v1beta/interactions' => function ($r) use ($audio) {
                if (($r['previous_interaction_id'] ?? '') === 'expired-source') {
                    return Http::response(['error'=>['code'=>400,'message'=>'Invalid previous_interaction_id']],400);
                }
                if (isset($r["previous_interaction_id"]) && $this->refusals > 0) {
                    --$this->refusals;
                    ++$this->calls;
                    return Http::response(["error"=>["code"=>"prohibited_content","message"=>"Private diagnostic"]],400);
                }
                if ($this->blocked || (isset($r['previous_interaction_id']) && ++$this->calls === $this->failAt)) {
                    return Http::response(['error'=>['code'=>'content_blocked']],400);
                }
                if (isset($r['previous_interaction_id']) && str_starts_with($this->name(),'test_preview_') && !$this->editResponse) {
                    $audio=base64_encode((new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg','-v','error','-f','lavfi','-i','anoisesrc=r=48000:a=0.2:d=6:s=7','-f','mp3','pipe:1']))->mustRun()->getOutput());
                }
                return Http::response((isset($r['previous_interaction_id']) ? $this->editResponse : []) + ['id'=>isset($r['previous_interaction_id']) ? 'child' : 'base',
                    'steps'=>[['type'=>'model_output','content'=>[['type'=>'text','text'=>'private-plan'],['type'=>'audio','data'=>$audio]]]]]);
            },
        ]);
    }

    private function createSong(string $language = 'ps', bool $enabled = false, int $seconds = 60, string $text = "  کتاب\nکتاب  ", string $style = "romantic"): GenerationJob
    {
        $this->post(route('create.song'), ['visibility'=>'private','submission_token'=>(string)Str::uuid(),
            'language'=>$language,'song_length'=>$seconds,'lyrics'=>$text,'pronounce'=>(int)$enabled,
            'style'=>$language==='ps' ? $style : '', 'voice'=>'male',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $worker = Queue::pushed(GenerateSongJob::class)->last();
        $job = GenerationJob::whereJobClass(GenerateSongJob::class)->whereStatus('pending')->sole();
        app()->call([$worker,'handle']);
        self::assertSame('done',$job->refresh()->status);
        self::assertSame(app(\App\Services\AdminSettingsService::class)->songCreditCost($seconds), (int) $job->credits_charged);
        self::assertSame($enabled,$job->clip->ai_metadata['owner_pronounce']);
        return $job;
    }

    private function previewClip(): array
    {
        $song=$this->createSong('en',false,60,"blue morning sky\nred evening light");
        $clip=$song->clip;
        $asset=SongTakes::primary($clip);
        $plan="[0:00 - 0:01] Intro\n[0:01 - 0:02] blue morning sky\n[0:02 - 0:03] Instrumental break\n[0:03 - 0:04] red evening light\n[0:04 - 0:06] Outro";
        $song->update(['request_metadata'=>[...$song->request_metadata,'lyria_edit'=>encrypt(['id'=>'base','plan'=>$plan."\n## Instruments: piano"])]]);
        $clip->update(['ai_metadata'=>[...$clip->ai_metadata,'kept_words'=>"blue morning sky\nred evening light"]]);
        return [$clip,$asset,['studio_preview'=>1,'audio'=>$asset->id,'submission_token'=>(string)Str::uuid(),'quoted_cost'=>6]];
    }

    public function test_owner_accepted_studio_request_text_is_locked(): void
    {
        $cases=json_decode(file_get_contents(base_path('tests/Fixtures/accepted-studio-requests.json')),true,flags:JSON_THROW_ON_ERROR);
        self::assertCount(18,$cases);
        foreach ($cases as [$input,$expected]) {
            $task=\App\Services\SongChanges::task($input['song_change'],$input['detail']);
            self::assertSame($expected,\App\Services\StudioPreview::instruction($input,$task,180));
        }
    }

    public function test_instrument_refusal_keeps_private_diagnostics_and_original(): void
    {
        [$clip,$asset,$fields]=$this->previewClip();
        $this->refusals=1;
        $r=$this->post(route('studio.audio.regenerate',$clip),['song_change'=>'isolate','detail'=>'Piano']+$fields)->assertSessionHasNoErrors();
        $job=GenerationJob::findOrFail(basename($r->headers->get('Location')));
        app()->call([Queue::pushed(GenerateSongJob::class)->last(),'handle']);
        $m=$job->refresh()->request_metadata;
        Http::assertSent(fn($r)=>($r['previous_interaction_id']??null)==='base'
            && $r['input']==='Isolate only the existing "Piano" instrument. Remove all other sounds including vocals. Keep silence wherever this instrument is absent. Preserve duration and timing exactly.');
        $this->get(route('admin.jobs.index',['search'=>$job->id]))->assertOk()->assertSee('Private diagnostic');
        self::assertSame(400,$m['studio_http']);
        self::assertSame('refused',$m['studio_problem']);
        self::assertSame('Private diagnostic',decrypt($m['studio_reply'])['error.message']);
        self::assertSame('PROHIBITED_CONTENT',$m['failure']['block_reason']);
        self::assertNotSame('queue_failed',$m['failure']['error_code']);
        self::assertSame($asset->id,SongTakes::primary($clip->refresh())->id);
        $this->getJson(route('studio.job.status',$job))->assertOk()->assertSee(__('preview.isolate'))
            ->assertDontSee('Private diagnostic')->assertDontSee('Change one word');
    }

    public function test_preview_instruments_require_song_evidence(): void
    {
        $class=\App\Services\StudioPreview::class;
        self::assertSame(['tabla','sitar'],$class::instruments(['tabla','sitar','rubab'],'tabla. No rubab.','Sitar'));
        self::assertSame(['sitar','mangay'],$class::instruments(['sitar','mangay','rubab','violin'],
            'Rubab and violin','Replacing the rubab and violin with sitar and mangay.'));
        self::assertSame('Swap the sitar for flute.',$class::instruction(['song_change'=>'swap','direction'=>'','detail'=>'sitar → flute','target'=>180],'',180));
        [$clip,$asset,$fields]=$this->previewClip();
        $song=GenerationJob::findOrFail($asset->generation_job_id);
        $song->update(['request_metadata'=>[...$song->request_metadata,'song_outbound_attempts'=>[],'lyria_edit'=>encrypt(['id'=>'base','plan'=>''])]]);
        $tools=$class::tools($clip,$asset,\App\Services\SongChanges::options($clip,$asset,$this->owner));
        self::assertSame(['add'],$tools['groups']['instruments']);
        self::assertNotContains('isolate',$tools['groups']['stems']);
        $this->post(route('studio.audio.regenerate',$clip),['song_change'=>'remove','detail'=>'piano']+$fields)->assertSessionHasErrors('song_change');
    }

    public function test_preview_additions_use_prepared_readings(): void
    {
        foreach (['ps'=>'زما د زړه کتاب','fa_af'=>'به پیش امید کتاب'] as $language=>$line) {
            $job=$this->createSong($language,false,60,$line);
            $clip=$job->clip;
            $asset=SongTakes::primary($clip);
            $r=$this->post(route('studio.audio.regenerate',$clip),['studio_preview'=>1,'audio'=>$asset->id,
                'submission_token'=>(string)Str::uuid(),'quoted_cost'=>6,'target'=>36,'song_change'=>'lines','detail'=>$line])->assertSessionHasNoErrors();
            $change=GenerationJob::findOrFail(basename($r->headers->get('Location')));
            app()->call([Queue::pushed(GenerateSongJob::class)->last(),'handle']);
            $posted=Http::recorded(fn($req)=>isset($req['previous_interaction_id']))->last();
            self::assertNotNull($posted);
            $prepared=\App\Services\OwnerSongs::readings($line,$language,true,$this->owner->id,180,admin:$language==='ps',completeReading:$language==='ps');
            self::assertStringEndsWith("\n".$prepared,$posted[0]['input']);
            self::assertNotSame($line,$prepared);
        }
    }

    public function test_preview_amount_signs_and_released_balance(): void
    {
        [$clip,$asset,$fields]=$this->previewClip();
        foreach ([['manual_adjust',500],['manual_adjust',-31],['debit',17],['credit',21]] as [$type,$amount]) {
            $this->owner->creditTransactions()->create(['type'=>$type,'amount'=>$amount,'reason'=>'audit','reference_id'=>(string)Str::uuid()]);
        }
        $this->get(route('credits'))->assertOk()->assertSee('+500')->assertSee('-31')->assertSee('-17')->assertSee('+21')->assertDontSee('--31');
        $before=$this->owner->refresh()->credit_balance;
        $this->refusals=1;
        $r=$this->post(route('studio.audio.regenerate',$clip),['song_change'=>'style','direction'=>'soft']+$fields)->assertSessionHasNoErrors();
        $job=GenerationJob::findOrFail(basename($r->headers->get('Location')));
        $this->getJson(route('studio.job.status',$job))->assertJsonPath('title',__('preview.working_soft'))->assertJsonPath('failure_presentation',null);
        app()->call([Queue::pushed(GenerateSongJob::class)->last(),'handle']);
        $this->getJson(route('studio.job.status',$job))->assertJsonPath('balance_after_failure',\App\Services\InterfaceFormat::number($before))
            ->assertJsonPath('failure_presentation.help_url',null)->assertJsonPath('failure_presentation.credits_message',null);
    }

    public function test_preview_shorter_vocals_can_be_declined_without_replacing_the_original(): void
    {
        [$clip,$asset,$fields]=$this->previewClip();
        $noise=(new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg','-v','error','-f','lavfi','-i','anoisesrc=d=5.5:s=4','-f','mp3','pipe:1']))->mustRun()->getOutput();
        $this->editResponse=['steps'=>[['type'=>'model_output','content'=>[['type'=>'audio','data'=>base64_encode($noise)]]]]];
        $r=$this->post(route('studio.audio.regenerate',$clip),['song_change'=>'vocals']+$fields)->assertSessionHasNoErrors();
        $job=GenerationJob::findOrFail(basename($r->headers->get('Location')));
        app()->call([Queue::pushed(GenerateSongJob::class)->last(),'handle']);
        self::assertSame('done',$job->refresh()->status);
        self::assertFalse($job->request_metadata['studio_check']['same_timing']);
        $this->get(route('studio.change',$job))->assertOk()->assertSee(__('preview.discard'));
        $this->post(route('studio.change',$job),['choice'=>'old'])->assertRedirect();
        self::assertTrue($asset->is(SongTakes::primary($clip)));
        self::assertSame('old',$job->refresh()->request_metadata['studio_change']['choice']);
        $this->get(route('studio.show',$clip))->assertDontSee('data-saved-recording',false);
    }

    public function test_manual_passage_without_a_section_uses_the_marked_audio(): void
    {
        [$clip,$asset,$fields]=$this->previewClip();
        $this->get(route('studio.show',$clip))->assertOk()->assertSee('data-mark-part',false)->assertSee('data-from=',false)
            ->assertSee('data-handle="start"',false)->assertSee('data-handle="end"',false)
            ->assertSee(__('preview.start_here'))->assertSee(__('preview.end_here'))->assertDontSee('data-clock=',false);
        $url=route('studio.audio.regenerate',$clip);
        $input=['song_change'=>'passage','direction'=>'soft']+$fields;
        $this->post($url,$input+['part_start'=>3,'part_end'=>2])->assertSessionHasErrors('part_end');
        $this->post($url,$input+['part_start'=>1,'part_end'=>999])->assertSessionHasErrors('part_end');
        $this->post($url,$input+['part_start'=>1.25,'part_end'=>1.8])->assertSessionHasNoErrors();
        $worker=Queue::pushed(GenerateSongJob::class)->last();
        self::assertSame([1.25,1.8],(new \ReflectionProperty($worker,'params'))->getValue($worker)['change']['range']);
    }

    public function test_preview_admin_sections_identity_and_local_versions(): void
    {
        [$clip,$asset,$fields]=$this->previewClip();
        $studio=route('studio.show',$clip);
        $this->get($studio)->assertOk()->assertSeeInOrder(array_map(fn($item)=>'data-change-card="'.$item.'"',
            ['change-longer','change-part','change-music','change-instruments','studio-audio-regenerate','change-instrumental',
             'change-vocals','change-isolate','studio-cover','studio-reel-creation','change-download']),false)
             ->assertSee('data-lyric-second',false)->assertDontSee('value="chorus"',false)->assertDontSee('join_lines',false);
        $url=route('studio.audio.regenerate',$clip);
        $this->post($url,['song_change'=>'chorus','direction'=>'strong']+$fields)->assertSessionHasErrors('song_change');
        $this->post($url,['song_change'=>'add','detail'=>'drums and guitar']+$fields)->assertSessionHasErrors('song_change');
        $this->post($url,['song_change'=>'prepend','target'=>301]+$fields)->assertSessionHasErrors('target');
        $this->post($url,['song_change'=>'vocals','quoted_cost'=>0]+$fields)->assertSessionHasErrors('credits');
        $before=$this->owner->refresh()->credit_balance;
        $data=['song_change'=>'beginning','direction'=>'start_voice','quoted_cost'=>0]+$fields;
        $response=$this->post($url,$data)->assertSessionHasNoErrors()->assertRedirect();
        $job=GenerationJob::findOrFail(basename($response->headers->get('Location')));
        $this->post($url,$data)->assertRedirect(route('studio.change',$job));
        $this->get(route('studio.change',$job))->assertOk()->assertSee(__('preview.hear'));
        $this->post(route('studio.change',$job),['choice'=>'new'])->assertRedirect();
        $new=SongTakes::primary($clip);
        self::assertTrue($new->metadata['local_mix']);
        self::assertEqualsWithDelta(.18,decrypt($new->metadata['take'])['timeline'][0]['start'],.01);
        $this->get($studio)->assertSee(__('preview.previous_audio'))->assertSee(__('preview.unavailable_version'))->assertDontSee(__('changes.incompatible'))->assertSee('data-unavailable="instruments"',false)->assertSee('data-native-restore',false)->assertDontSee('change-instruments');
        $this->post(route('studio.earlier',[$clip,$asset]))->assertRedirect();
        self::assertTrue($asset->is(SongTakes::primary($clip)));
        self::assertSame($before,$this->owner->refresh()->credit_balance);
        self::assertSame(0,$this->calls);
    }

    public function test_preview_stem_saved_separately_and_paid_only_once(): void
    {
        [$clip,$asset,$fields]=$this->previewClip();
        $url=route('studio.audio.regenerate',$clip);
        $before=$this->owner->refresh()->credit_balance;
        $data=['song_change'=>'vocals']+$fields;
        $r=$this->post($url,$data)->assertSessionHasNoErrors()->assertRedirect();
        $job=GenerationJob::findOrFail(basename($r->headers->get('Location')));
        $this->post($url,$data)->assertRedirect(route('progress.show',$job));
        app()->call([Queue::pushed(GenerateSongJob::class)->last(),'handle']);
        self::assertSame('done',$job->refresh()->status,$job->error_message??'');
        $this->get(route('studio.change',$job))->assertOk()->assertSee(__('preview.keep'))->assertDontSee('value="new"',false);
        $this->post(route('studio.change',$job),['choice'=>'new'])->assertRedirect();
        self::assertTrue($asset->is(SongTakes::primary($clip)));
        self::assertSame(1,$this->calls);
        self::assertSame($before-6,$this->owner->refresh()->credit_balance);
        $this->get(route('studio.show',$clip))->assertOk()->assertSee('data-saved-recording',false);
    }

    public static function previewOutcomes(): iterable
    {
        foreach (['prepend','extend_ending','lines','beginning','ending','break','passage','outside','refused','stale','insufficient'] as $action) yield $action=>[$action];
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('previewOutcomes')]
    public function test_preview_verifies_result_before_charging_and_restores_source(string $action): void
    {
        [$clip,$asset,$fields]=$this->previewClip();
        $url=route('studio.audio.regenerate',$clip);
        $before=$this->owner->refresh()->credit_balance;
        $source=app(\App\Services\MediaStorageService::class)->path($asset);
        $original=hash_file('sha256',$source);
        $ext=in_array($action,['prepend','extend_ending','lines']);
        $duration=$ext?8:6;
        [$from,$to]=match($action) {
            'prepend','beginning'=>[.2,.7],
            'break','passage'=>[2.1,2.8],
            'ending'=>[4.4,5.4],
            'outside'=>[1.4,1.8],
            default=>[6.25,7.75],
        };
        // A short, deterministic noise burst against the silent fixture tests the edit boundaries.
        $bytes=(new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg','-v','error','-f','lavfi','-i','anoisesrc=r=48000:a=0.2:d='.$duration.':s=52','-af',"volume=0:enable='not(between(t,$from,$to))'",'-ac','2','-f','mp3','pipe:1']))->mustRun()->getOutput();
        $this->editResponse=['steps'=>[['type'=>'model_output','content'=>[
            ['type'=>'text','text'=>"[0:00 - 0:01] Intro\n[0:01 - 0:02] blue morning sky\n[0:02 - 0:03] Instrumental break\n[0:03 - 0:04] red evening light\n[0:04 - 0:06] Outro"],
            ['type'=>'audio','data'=>base64_encode($bytes)]]]]];
        if ($action==='refused') $this->refusals=1;
        if ($action==='insufficient') $this->owner->update(['credit_balance'=>0]);
        $input=$ext?['target'=>8,'detail'=>'More words']:['direction'=>'soft'];
        if ($action==='passage') $input+=['part_start'=>2,'part_end'=>3];
        $input+=['song_change'=>in_array($action,['outside','refused','stale','insufficient'])?'ending':$action]+$fields;
        $r=$this->post($url,$input);
        if ($action==='insufficient') {
            $r->assertSessionHasErrors('credits');
            self::assertSame(0,$this->calls);
            return;
        }
        $r->assertSessionHasNoErrors()->assertRedirect();
        $job=GenerationJob::findOrFail(basename($r->headers->get('Location')));
        if ($action==='stale') $job->update(['request_metadata'=>['preview_parent_hash'=>str_repeat('0',64)]+$job->request_metadata]);
        $worker=Queue::pushed(GenerateSongJob::class)->last();
        app()->call([$worker,'handle']);
        app()->call([$worker,'handle']);
        $job->refresh();
        self::assertSame($action==='stale'?0:1,$this->calls);
        if (in_array($action,['refused','stale','outside'])) {
            if ($action==='outside') self::assertSame('unsafe_part',$job->request_metadata['studio_problem']);
            self::assertSame('failed',$job->status);
            self::assertSame($before,$this->owner->refresh()->credit_balance);
            self::assertSame($original,hash_file('sha256',$source));
            return;
        }
        self::assertSame('done',$job->status,$job->request_metadata['studio_problem']??'job failed');
        self::assertSame($before-6,$this->owner->refresh()->credit_balance);
        $audit=$job->request_metadata['studio_audit'];
        self::assertFalse($audit['outside']);
        if ($action==='prepend') self::assertEqualsWithDelta(3,$job->request_metadata['studio_timeline'][0]['start'],.05);
        $screen=$this->get(route('studio.change',$job))->assertOk();
        $this->post(route('studio.change',$job),['choice'=>'new'])->assertRedirect();
        self::assertFalse($asset->is(SongTakes::primary($clip)));
        $this->get(route('studio.show',$clip))->assertOk();
        $this->post(route('studio.earlier',[$clip,$asset]))->assertRedirect();
        self::assertTrue($asset->is(SongTakes::primary($clip)));
        self::assertSame($original,hash_file('sha256',$source));
    }

    public function test_preview_refuses_unrelated_words_before_billing(): void
    {
        [$clip,$asset,$fields]=$this->previewClip();
        $before=$this->owner->refresh()->credit_balance;
        $r=$this->post(route('studio.audio.regenerate',$clip),['song_change'=>'ending','direction'=>'soft']+$fields)->assertSessionHasNoErrors();
        $job=GenerationJob::findOrFail(basename($r->headers->get('Location')));
        app()->call([Queue::pushed(GenerateSongJob::class)->last(),'handle']);
        self::assertSame('failed',$job->refresh()->status);
        self::assertSame('foreign',$job->request_metadata['studio_problem']);
        self::assertSame($before,$this->owner->refresh()->credit_balance);
        self::assertSame(0,(int)$job->credits_charged);
    }

    public function test_long_songs_use_the_same_recorded_readings_as_three_minutes(): void
    {
        foreach (['ps'=>'زما د زړه کتاب', 'fa_af'=>'به پیش امید کتاب'] as $language=>$line) {
            $poem = implode("\n\n", array_map(fn ($verse) => implode("\n", $verse),
                array_chunk(array_map(fn ($i) => "$line $i", range(1, 65)), 5)));
            $key = $language === 'ps' ? 'pashto_singing' : 'dari_pronunciation';
            foreach ([180, 240, 300] as $seconds) {
                $job = $this->createSong($language, true, $seconds, $poem);
                $meta = $job->request_metadata;
                self::assertArrayHasKey('source_hash', $meta['pronunciation']);
                self::assertArrayHasKey($key, $meta);
                $reading = $meta[$key];
                $lines = [];
                foreach (preg_split('/\R/u', $meta['song_outbound_attempts'][0]['lyrics']) as $line) {
                    if (preg_match('/^(.*?)\s+([0-9]+)$/u', trim($line), $parts)) {
                        $lines[(int) $parts[2]] = $parts[1];
                    }
                }
                if ($seconds === 180) {
                    ksort($lines);
                    self::assertSame(range(1, 65), array_keys($lines));
                    $expected = $lines;
                    self::assertNotEmpty($reading['ai_harakat']);
                    $baseline = $reading;
                    continue;
                }
                $this->get(route('admin.jobs.index', ['search' => $job->id]))->assertOk()
                    ->assertSeeText($language === 'ps' ? 'Pashto singing text' : __('admin_pronunciation.title'));
                self::assertSame($expected, $lines);
                self::assertNotEmpty($reading['line_readings']);
                self::assertSame($baseline['line_readings'], $reading['line_readings']);
                self::assertSame($poem, $job->clip->lyrics_input);
                preg_match_all('/[0-9]+/', $meta['song_outbound_attempts'][0]['lyrics'], $numbers);
                self::assertSame(range(1, 65), array_map('intval', $numbers[0]));
            }
        }
    }

    public function test_long_song_contributes_new_marks_to_learning(): void
    {
        $job = $this->createSong('fa_af', true, 300, "به پیش امید دیر هیچ کتاب
پیش امید دیر هیچ کتاب");
        $this->assertDatabaseHas('dari_word_songs', ['generation_job_id' => $job->id]);
    }

    public function test_dari_fix_lines_uses_the_poem_even_when_the_singer_receives_open_vowels(): void
    {
        app(\App\Services\AdminSettingsService::class)->updatePashtoPronunciation($this->owner->id,
            fn ($saved) => ['kabuli_vowels'=>'yeh', 'kabuli_small_words'=>'everyone'] + $saved, 'fa_af');
        $original = "به پیش امید دیر هیچ کتاب\nپیش امید دیر هیچ کتاب";
        $job = $this->createSong('fa_af', true, 300, $original);
        $sent = $job->request_metadata['song_outbound_attempts'][0];
        self::assertSame(8, substr_count($sent['lyrics'], 'ے'));
        self::assertStringContainsString('بَپےش', $sent['lyrics']);
        self::assertDoesNotMatchRegularExpression('/Persian|Farsi|Iranian|Tehran/i', $sent['prompt']);
        self::assertSame(1, substr_count($sent['prompt'], \App\Services\Pashto\KabuliDari::SINGER));
        self::assertSame($original, $job->clip->lyrics_input);
        self::assertSame($original, ClipLyricTiming::lyrics($job->clip));
        $panel = SongTakes::panel($job->clip, SongTakes::primary($job->clip));
        self::assertSame(explode("\n", $original), array_column($panel['lines'], 'text'));
        $this->get(route('studio.show', $job->clip))->assertOk()
            ->assertSee('به پیش امید دیر هیچ')->assertDontSee('اُمّےد')->assertDontSee('پےش');
    }

    public function test_switches_and_five_minute_stanzas(): void
    {
        foreach (['ps','fa_af','fa_ir'] as $language) {
            foreach ([false,true] as $enabled) {
                $job = $this->createSong($language,$enabled);
                $sent = $job->request_metadata['song_outbound_attempts'][0];
                self::assertSame('lyria-4',$sent['mode']['model']);
                if (!$enabled) {
                    self::assertSame("  کتاب\nکتاب  ",$sent['lyrics']);
                    self::assertStringEndsWith($sent['lyrics'],$sent['prompt']);
                } else {
                    self::assertMatchesRegularExpression('/\p{M}/u',$sent['lyrics']);
                }
            }
        }
        $first = trim(str_repeat('word ',298))."\nend";
        $job = $this->createSong('ps',false,300,$first."\n\ntwo\nthree");
        self::assertSame(300,$job->request_metadata['requested_duration']);
        self::assertSame($first."\n\ntwo\nthree",$job->request_metadata['song_outbound_attempts'][0]['lyrics']);
        self::assertSame($first."\n\ntwo\nthree",ClipLyricTiming::lyrics($job->clip));
        self::assertSame(1000 - 6 * 8 - 15, $this->owner->refresh()->credit_balance);
    }

    public function test_five_minute_admin_price_is_editable_and_matches_the_charge(): void
    {
        $key = 'credit_cost_song_300';
        $this->get(route('admin.settings.index'))->assertOk()->assertSee($key);
        $this->getJson(route('create.pricing'))->assertJsonPath("prices.$key", 15);
        $this->post(route('admin.settings.update'), ['key'=>$key, 'value'=>17])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('admin_settings', ['key'=>$key, 'value'=>'17', 'group'=>'pricing']);
        $this->getJson(route('create.pricing'))->assertJsonPath("prices.$key", 17);
        $this->get('/create')->assertOk()->assertSee('"300":17', false);
        $this->post(route('create.song'), [
            'visibility'=>'private', 'submission_token'=>(string) Str::uuid(), 'language'=>'ps',
            'song_length'=>300, 'lyrics'=>'کتاب', 'quoted_cost'=>15,
        ])->assertSessionHasErrors('credits');
        $job = $this->createSong('ps', false, 300);
        self::assertSame(17, (int) $job->credits_charged);
        self::assertSame(983, $this->owner->refresh()->credit_balance);
        $this->get(route('studio.show', $job->clip))->assertOk()->assertSee('value="300" data-cost="17"', false);
        $this->actingAs(User::factory()->create(['role'=>'user', 'is_active'=>true, 'credit_balance'=>100]))
            ->getJson(route('create.pricing'))->assertJsonMissingPath("prices.$key");
        $this->post(route('create.song'), ['song_length'=>300, 'quoted_cost'=>17])->assertForbidden();
    }

    public function test_preview_another_version_rejects_zero_and_reserves_the_displayed_price(): void
    {
        $clip = $this->createSong()->clip;
        $this->get(route('studio.show', $clip))->assertOk()->assertSee('value="60" data-cost="8"', false);
        $url = route('studio.audio.regenerate', $clip);
        $data = ['submission_token'=>(string) Str::uuid(), 'song_length'=>60, 'style'=>'romantic'];
        $this->post($url, $data + ['quoted_cost'=>0])->assertSessionHasErrors('credits');
        $response = $this->post($url, $data + ['quoted_cost'=>8])->assertSessionHasNoErrors()->assertRedirect();
        $id = basename($response->headers->get('Location'));
        $this->assertDatabaseHas('credit_reservations', [
            'generation_job_id'=>$id, 'amount'=>8, 'status'=>'held',
        ]);
    }

    public function test_only_admin_and_no_everyone_or_expired_edit(): void
    {
        $this->get('/create')->assertOk()->assertSee('Shrang pronunciation')->assertSee('5 minutes');
        $job = $this->createSong();
        $clip = $job->clip;
        $audio = SongTakes::primary($clip);
        $url = route('studio.line.sing',$clip);
        $data = ['token'=>(string)Str::uuid(),'audio'=>$audio->id,'index'=>0,'words'=>'example'];
        $member = User::factory()->create(['role'=>'user','is_active'=>true,'credit_balance'=>100,'email_verified_at'=>now()]);
        $this->actingAs($member)->get('/create')->assertOk()->assertDontSee('Shrang pronunciation')->assertDontSee('name="pronounce"',false);
        $this->post(route('create.song'),['song_length'=>300])->assertForbidden();
        $this->post(route('create.song'),['pronounce'=>0])->assertForbidden();
        $this->post($url,$data)->assertForbidden();
        $this->post(route('studio.line.keep',$clip))->assertForbidden();
        $this->actingAs($this->owner);
        foreach ([OwnerSongs::CREATE,OwnerSongs::FIX] as $key) {
            $this->postJson(route('admin.ai.update'),compact('key')+['value'=>'everyone'])->assertUnprocessable();
            $this->post(route('admin.ai.update'),compact('key')+['value'=>'off'])->assertRedirect();
            self::assertFalse(OwnerSongs::enabled($this->owner,$key));
        }
        $this->post($url,$data)->assertForbidden();
        $this->post(route('admin.ai.update'),['key'=>OwnerSongs::FIX,'value'=>'admins'])->assertRedirect();
        $this->get(route('studio.show',$clip))->assertOk()->assertDontSee('data-change-card="fix-line"',false)->assertDontSeeText(__('changes.fix'))->assertDontSee('private-plan');
        $this->travel(55)->days();
        $this->get(route('studio.show',$clip))->assertOk()->assertDontSee('data-change-card="fix-line"',false)->assertDontSeeText(__('changes.fix'));
        $this->post($url,$data)->assertNotFound();
        Queue::assertNotPushed(SingLine::class);
    }

    public function test_compare_keep_undo_replay_and_failure(): void
    {
        $job = $this->createSong();
        $clip = $job->clip;
        $old = SongTakes::primary($clip);
        $sing = route('studio.line.sing',$clip);
        $keep = route('studio.line.keep',$clip);
        $this->heard = [
                ['line_id'=>1,'start'=>0.5,'end'=>3],['line_id'=>2,'start'=>3.5,'end'=>5.5],
            ];
        foreach (['old','new','blocked'] as $i=>$choice) {
            $audio = SongTakes::primary($clip)->id;
            $data = ['audio'=>$audio,'words'=>$i===2?'again':'replacement','index'=>0,'token'=>(string)Str::uuid()];
            $this->post($sing,$data)->assertSessionHasNoErrors()->assertRedirect();
            $this->post($sing,$data)->assertRedirect();
            Queue::assertPushed(SingLine::class,$i+1);
            $this->blocked = $choice === 'blocked';
            app()->call([Queue::pushed(SingLine::class)->last(),'handle']);
            $edit = GenerationJob::whereJobClass(SingLine::class)->get()->first(fn($row)=>!isset($row->request_metadata['studio_change']['choice']));
            self::assertSame($audio,SongTakes::primary($clip)->id);
            if ($this->blocked) {
                self::assertSame('failed',$edit->status);
                break;
            }
            self::assertSame('done',$edit->status);
            $state = ['candidate'=>$clip->mediaAssets()->where('generation_job_id',$edit->id)->sole()->id];
            $this->get(route('studio.show',$clip))->assertOk()->assertSee('Listen and choose');
            $this->get(route('studio.change',$edit))->assertOk()->assertSee('Keep the new one');
            $this->post(route('studio.change',$edit),compact('choice'))->assertRedirect();
            if ($choice==='old') {
                self::assertSame($old->id,SongTakes::primary($clip)->id);
            } else {
                self::assertSame($state['candidate'],SongTakes::primary($clip)->id);
                self::assertStringContainsString('replacement',$clip->refresh()->lyrics_input);
                self::assertStringContainsString('replacement',ClipLyricTiming::lyrics($clip));
                self::assertFileExists(app(\App\Services\MediaStorageService::class)->path($old));
            }
        }
        Http::assertSent(fn ($r) => ($r['previous_interaction_id'] ?? null)==='child');
        $this->post(route('studio.earlier',[$clip,$old]))->assertRedirect();
        self::assertSame($old->id,SongTakes::primary($clip)->id);
        self::assertSame("  کتاب\nکتاب  ",$clip->refresh()->lyrics_input);
    }
    public function test_four_minutes_keeps_the_entire_pashto_poem(): void
    {
        $text=implode("\n",array_fill(0,20,'د کتاب رڼا'))."\nزما کتاب";
        foreach (['modern_ghazal','modern_emotional'] as $style) {
            $job=$this->createSong('ps',false,240,$text,$style);
            self::assertSame(12,(int)$job->credits_charged);
            self::assertSame(240,$job->request_metadata['requested_duration']);
            $request=Http::recorded()->last()[0];
            self::assertTrue(str_contains($request['input'],'240 seconds'));
            self::assertTrue(str_contains($request['input'],$text));
        }
    }

    public function test_new_lengths_and_master_require_consent(): void
    {
        $controls = app(\App\Services\SongControls::class);
        $key = \App\Services\StudioAccess::ALL;
        self::assertFalse(\App\Services\StudioAccess::open());
        $this->get(route('admin.settings.index'))->assertOk()->assertSee('confirm_open')->assertSee('credit_cost_song_240');
        $this->post(route('admin.settings.update'),['key'=>$key,'value'=>1])->assertSessionHasErrors('confirm_open');
        self::assertFalse(\App\Services\StudioAccess::open());
        $this->get('/create')->assertOk()->assertSee('"240":12',false)->assertSee('data-classical-name="Ghazal"', false);
        $job = $this->createSong('en',false,240,'The morning sun is on the river');
        self::assertSame(12,(int)$job->credits_charged);
        self::assertSame(240,$job->request_metadata['requested_duration']);
        Http::assertSent(fn($r)=>($r['model']??'')==='lyria-4' && str_contains($r['input'],'240 seconds'));
        self::assertFalse($controls->available('en',240,false));
        $this->post(route('admin.song-controls.update'),['language'=>'en','key'=>'hide_short','value'=>'1'])->assertSessionHasNoErrors();
        self::assertFalse($controls->available('en',30,true));
        self::assertTrue($controls->available('en',30,false));
        $this->post(route('admin.settings.update'),['key'=>$key,'value'=>1,'confirm_open'=>1])->assertSessionHasNoErrors();
        self::assertTrue($controls->available('en',240,false));
        self::assertTrue($controls->permits('vocals',false));
    }

    public function test_song_change_creates_private_sibling_and_charges_only_after_success(): void
    {
        $song = $this->createSong();
        $clip = $song->clip;
        $audio = SongTakes::primary($clip);
        $studio = $this->get(route('studio.show',$clip))->assertOk()->assertSee('change-longer')->assertSee('change-instrumental')->assertSee('change-vocals');
        $storage = app(\App\Services\MediaStorageService::class);
        $key = 'covers/'.Str::uuid().'.jpg';
        \Illuminate\Support\Facades\Storage::disk($storage->writeDisk())->put($key,'sample');
        $clip->mediaAssets()->create(['type'=>'cover_image','is_primary'=>true,'user_id'=>$clip->user_id,
            ...$storage->canonicalAssetAttributes($clip,$key),'file_size_bytes'=>6,'mime_type'=>'image/jpeg','is_temp'=>false]);
        $url = route('studio.audio.regenerate',$clip);
        $data = ['song_change'=>'instrumental','audio'=>$audio->id,'submission_token'=>(string)Str::uuid()];
        $this->post($url,$data+['quoted_cost'=>0])->assertSessionHasErrors('credits');
        $before = $this->owner->refresh()->credit_balance;
        foreach ([false,true] as $failure) {
            $this->blocked = $failure;
            $data['submission_token'] = (string)Str::uuid();
            $response = $this->post($url,$data+['quoted_cost'=>6])->assertSessionHasNoErrors()->assertRedirect();
            $job = GenerationJob::findOrFail(basename($response->headers->get('Location')));
            self::assertNotSame($clip->id,$job->clip_id);
            self::assertSame($job->clip->visibility,'private');
            $work = Queue::pushed(GenerateSongJob::class)->last();
            app()->call([$work,'handle']);
            self::assertSame($failure?'failed':'done',$job->refresh()->status);
            self::assertSame($before-6,$this->owner->refresh()->credit_balance);
            self::assertSame($audio->id,SongTakes::primary($clip)->id);
            if (!$failure) {
                $copy = $job->clip->mediaAssets()->where('type','cover_image')->sole();
                self::assertNotSame($key,$copy->storage_key);
                self::assertSame('sample',file_get_contents($storage->path($copy)));
                self::assertSame('',ClipLyricTiming::lyrics($job->clip));
                $this->get(route('studio.change',$job))->assertOk()->assertSeeText('Keep both');
                $this->post(route('studio.change',$job),['choice'=>'both'])->assertRedirect(route('studio.show',$clip));
            }
        }
        $song->update(['completed_at'=>now()->subDays(56)]);
        $this->get(route('studio.show',$clip))->assertSee(__('changes.expired'))->assertDontSee('change-longer');
    }

    public function test_section_times_cannot_replace_sung_line_times(): void
    {
        $lines = \App\Services\Reels\LyricTiming::lines("Day\nNight");
        self::assertSame([],ClipLyricTiming::sungLines($lines,'[00:03-00:10] Intro',30));
        self::assertCount(2,ClipLyricTiming::sungLines($lines,"[00:03-00:05] Day\n[00:06-00:09] Night",30));
    }

    private function prepareFixtureOwner(): User
    {
        $this->assertIsolatedTestDatabase();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('x', 32)),
            'ai.pashto.openai_enabled' => true, 'ai.pashto.providers' => ['main' => 'openai', 'backup' => 'gemini'],
            'ai.pashto.openai_key' => 'synthetic', 'ai.gemini.api_key' => 'synthetic',
        ]);
        // SQLite's original media enum already covers song and bed output for this fixture.
        $migrations = array_filter(glob(database_path('migrations/*.php')),
            fn ($path) => ! str_ends_with($path, '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php'));
        self::assertSame(0, Artisan::call('migrate', ['--path' => array_values(array_map(
            fn ($path) => 'database/migrations/'.basename($path), $migrations
        ))]));
        Queue::fake();

        $owner = User::factory()->create(['role' => 'admin', 'is_active' => true, 'email_verified_at' => now(), 'credit_balance' => 1000]);
        $this->actingAs($owner);

        return $owner;
    }

    public function test_singing_sections_and_access(): void
    {
        $choices = ['chorus','break'];
        $parts = \App\Services\SongChanges::class;
        self::assertSame([], $parts::parts($choices,'tappa',"[Chorus]\n[Chorus]","a\nb\na\nb"));
        self::assertSame([], $parts::parts($choices,'romantic','[Verse]',"a\nb"));
        self::assertSame($choices, $parts::parts($choices,'romantic','[Instrumental break]',"a\nb\na\nb"));
        $song = $this->createSong();
        $clip = $song->clip;
        $url = route('studio.sing',$clip);
        $this->get(route('admin.song-controls',['language'=>'en']))->assertOk()->assertDontSee('tools.sing');
        $this->get(route('studio.show',$clip))->assertOk()->assertDontSee($url)->assertDontSee('value="chorus"',false)->assertDontSee('value="break"',false);
        $this->get($url)->assertRedirect(route('studio.show',$clip));
        foreach (glob(resource_path('lang/*/sing.php')) as $file) {
            self::assertSame(array_keys(require resource_path('lang/en/sing.php')),array_keys(require $file));
        }
        $this->post(route('admin.song-controls.update'),['language'=>'en','key'=>'tools.sing','value'=>'everyone'])->assertSessionHasErrors('value');
        $this->post(route('admin.song-controls.update'),['language'=>'en','key'=>'tools.sing','value'=>'off'])->assertSessionHasNoErrors();
        $this->get($url)->assertRedirect(route('studio.show',$clip));
        $this->post(route('admin.settings.update'),['key'=>\App\Services\StudioAccess::ALL,'value'=>1,'confirm_open'=>1]);
        $this->get($url)->assertRedirect(route('studio.show',$clip));
        $this->owner->forceFill(['role'=>'user'])->save();
        $this->actingAs($this->owner->refresh());
        $this->get(route('studio.show',$clip))->assertOk()->assertDontSee($url);
        $this->get($url)->assertRedirect(route('studio.show',$clip));
        $this->post($url)->assertRedirect(route('studio.show',$clip));
    }

    public function test_singing_mix(): void
    {
        $song = $this->createSong();
        $clip = $song->clip;
        $audio = SongTakes::primary($clip);
        $this->post(route('studio.audio.regenerate',$clip),['song_change'=>'instrumental','audio'=>$audio->id,
            'submission_token'=>(string)Str::uuid(),'quoted_cost'=>6])->assertSessionHasNoErrors();
        app()->call([Queue::pushed(GenerateSongJob::class)->last(),'handle']);
        $before = $this->owner->refresh()->credit_balance;
        // Exercise the retained recorder through a test-only route.
        \Illuminate\Support\Facades\Route::match(['get','post'],'/test-recorder/{clip}', \App\Http\Controllers\Studio\SingController::class)->middleware('web');
        $url = '/test-recorder/'.$clip->id;
        $page = $this->get($url)->assertOk()->assertSee('id="record"',false);
        $backing = \App\Http\Controllers\Studio\SingController::backing($clip,$audio);
        $page->assertSee('data-start=""',false);
        $snapshot = SongTakes::snapshot($clip,$audio,$song);
        $snapshot['words'] = "Day\nNight";
        $snapshot['edit'] = encrypt(['id'=>'test','plan'=>"[00:00-00:02] Day\n[00:02-00:04] Night"]);
        $audio->update(['metadata'=>['take'=>encrypt($snapshot)]]);
        $timing = $url.'?timing=1&track='.$backing->id;
        $this->get($url)->assertSee(__('sing.wait'))->assertSee('id="record" disabled',false);
        $this->post($timing)->assertStatus(422);
        $storage = app(\App\Services\MediaStorageService::class);
        $tone = (new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg','-v','error','-f','lavfi',
            '-i','sine=frequency=220:sample_rate=48000','-t','6','-f','mp3','pipe:1']))->mustRun()->getOutput();
        file_put_contents($storage->path($audio),$tone);
        $this->post($timing)->assertStatus(422);
        file_put_contents($storage->path($backing),$tone);
        $this->post($timing)->assertNoContent();
        $this->get($url)->assertOk()->assertSee('data-start="2"',false)->assertDontSee(__('sing.wait'));
        $this->post($timing)->assertNoContent();
        self::assertSame($before,$this->owner->refresh()->credit_balance);
        $lines = \App\Services\Reels\LyricTiming::lines($snapshot['words']);
        self::assertFalse(\App\Services\SingingTiming::complete($lines,[
            ['line_id'=>1,'start'=>0,'end'=>3],['line_id'=>2,'start'=>2,'end'=>4],
        ]));
        $signature = hash('sha256',json_encode([$audio->id,$clip->language,$lines,round($audio->duration_seconds,3)]));
        $clip->refresh()->update(['ai_metadata'=>[...$clip->ai_metadata,'sing_timing'=>null,
            'reel_lyric_timing_v1'=>['signature'=>$signature,'gemini'=>[
                ['line_id'=>1,'start'=>0,'end'=>1],['line_id'=>2,'start'=>2,'end'=>3],
                ['line_id'=>1,'start'=>4,'end'=>5],
            ]]]]);
        $this->post($timing)->assertNoContent();
        $this->get($url)->assertSee('data-ranges="[[0,1],[4,5]]"',false);
        $snapshot['words'] = "Dawn\nDusk";
        $audio->update(['metadata'=>['take'=>encrypt($snapshot)]]);
        config(['ai.gemini.api_key'=>'synthetic','ai.gemini.base_url'=>'https://example.test']);
        Http::fake(['*/v1beta/models/*:generateContent'=>Http::response(['candidates'=>[[
            'finishReason'=>'STOP','content'=>['parts'=>[['text'=>json_encode(['segments'=>[
                ['line_id'=>1,'start'=>1,'end'=>2],['line_id'=>2,'start'=>3,'end'=>4],
            ]])]]],
        ]]])]);
        $this->post($timing)->assertNoContent();
        $this->get($url)->assertSee('data-start="3"',false);
        $this->post($timing)->assertNoContent();
        self::assertCount(1,Http::recorded(fn($r)=>str_contains($r->url(),':generateContent')));
        $this->get(route('studio.show',$backing->clip_id))->assertRedirect(route('studio.show',$clip));
        $query = ['track'=>$backing->id,'gain'=>110,'shift'=>-50,'echo'=>1,'id'=>(string)Str::uuid()];
        $this->call('POST',$url.'?'.http_build_query($query),[],[],[],['CONTENT_TYPE'=>'application/octet-stream'],'bad')->assertStatus(422);
        self::assertFalse($clip->mediaAssets()->where('metadata->private_singing',true)->exists());
        $pcm = str_repeat(pack('v*',0,1200,0,-1200),12000);
        $this->call('POST',$url.'?'.http_build_query($query),[],[],[],['CONTENT_TYPE'=>'application/octet-stream'],$pcm)->assertOk();
        $mix = $clip->mediaAssets()->where('metadata->private_singing',true)->sole();
        self::assertFalse($mix->is_primary);
        $played = $this->get($url.'?mix='.$mix->id)->assertOk()->getContent();
        $this->get($url.'?mix='.$mix->id,['Range'=>'bytes=0-1'])->assertStatus(206)->assertContent(substr($played,0,2));
        self::assertTrue(strlen($played)>1000 && $played !== file_get_contents(app(\App\Services\MediaStorageService::class)->path($mix)));
        self::assertSame($before,$this->owner->refresh()->credit_balance);
        self::assertSame($audio->id,SongTakes::primary($clip)->id);
        $this->actingAs(User::factory()->create(['role'=>'user','is_active'=>true,'email_verified_at'=>now()]));
        $this->get($url.'?mix='.$mix->id)->assertNotFound();
        $this->actingAs($this->owner);
        $path = app(\App\Services\MediaStorageService::class)->path($mix);
        $deletion = app(\App\Services\AccountDeletionMedia::class);
        $files = $deletion->manifest((string) Str::uuid(),$this->owner->id,[$clip->id],[]);
        self::assertContains($mix->storage_key,array_column($files,'key'));
        $this->delete(route('studio.delete',$clip))->assertRedirect(route('dashboard'));
        self::assertFileDoesNotExist($path);
    }

    public static function cases(): iterable
    {
        yield "lines failed" => ["lines","failed"];
        foreach (['extend_ending','beginning','add','instrumental','vocals','isolate','another','cover'] as $action) {
            foreach (['new','old','failed','both'] as $choice) {
                if ($choice==='both' && !in_array($action,['instrumental','vocals','isolate','another'])) continue;
                yield "$action $choice"=>[$action,$choice];
            }
        }
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('cases')]
    public function test_studio_choices(string $action,string $choice): void
    {
        $clip = $this->createSong()->clip;
        $clip->update(['title'=>'Studio test']);
        $original = $clip->only(['title','visibility','id']);
        $audio = SongTakes::primary($clip);
        $cover = $action==='cover';
        if ($cover) {
            $clip->generationJobs()->where('job_class',\App\Jobs\GenerateCoverImageJob::class)->update(['status'=>'done']);
            $storage = app(\App\Services\MediaStorageService::class);
            $key = 'covers/'.Str::uuid().'.png';
            \Illuminate\Support\Facades\Storage::disk($storage->writeDisk())->put($key,'sample');
            $clip->mediaAssets()->create(['type'=>'cover_image','is_primary'=>true,'user_id'=>$clip->user_id,
                ...$storage->canonicalAssetAttributes($clip,$key),'file_size_bytes'=>6,'mime_type'=>'image/png','is_temp'=>false]);
        }
        $url = route($cover?'studio.cover':'studio.audio.regenerate',$clip);
        $data = match ($action) {
            'cover'=>['style'=>'painting'],
            'another'=>['song_length'=>60,'style'=>'romantic','quoted_cost'=>8],
            default=>['song_change'=>$action,'detail'=>'flute','audio'=>$audio->id,'quoted_cost'=>6],
        };
        $before = $this->owner->refresh()->credit_balance;
        $submit = fn()=>$this->post($url,$data+['submission_token'=>(string)Str::uuid()])->assertSessionHasNoErrors()->assertRedirect();
        $job = GenerationJob::findOrFail(basename($submit()->headers->get('Location')));
        $submit()->assertRedirect(route('progress.show',$job));
        $this->get(route('progress.show',$job))->assertOk();
        $this->get(route('studio.show',$clip))->assertOk()->assertSee(route('progress.show',$job));
        $this->blocked = $choice==='failed';
        if (!$cover) {
            $work = Queue::pushed(GenerateSongJob::class)->last();
            app()->call([$work,'handle']);
        } elseif ($this->blocked) {
            app(\App\Services\GenerationTerminalService::class)->fail($job->id,'provider_unavailable');
        } else {
            $storage = app(\App\Services\MediaStorageService::class);
            $key = 'covers/'.Str::uuid().'.png';
            \Illuminate\Support\Facades\Storage::disk($storage->writeDisk())->put($key,'sample');
            $clip->mediaAssets()->create(['type'=>'cover_image','generation_job_id'=>$job->id,'is_primary'=>false,
                'user_id'=>$clip->user_id,...$storage->canonicalAssetAttributes($clip,$key),'lifecycle_status'=>'retired',
                'file_size_bytes'=>6,'mime_type'=>'image/png','is_temp'=>false,'metadata'=>['cover_version'=>true]]);
            app(\App\Services\GenerationBillingService::class)->completeAfterDurableOutput($job->id,'cover_image',[]);
        }
        $job->refresh();
        self::assertSame($audio->id,SongTakes::primary($clip)->id);
        if ($this->blocked) {
            self::assertSame('failed',$job->status);
            self::assertNotEmpty($job->error_message);
            $panel = match($action) {
                'lines','extend_ending'=>'change-longer','beginning'=>'change-part','add'=>'change-instruments',
                'instrumental','vocals','isolate'=>'change-'.$action,'another'=>'studio-audio-regenerate','cover'=>'studio-cover',
            };
            $this->get(route('progress.show',$job))->assertOk()->assertSee(route('progress.edit',$job))->assertDontSee('data-default-edit',false);
            $destination = route('studio.show',$clip).'#'.$panel;
            $this->get(route('progress.edit',$job))->assertRedirect($destination);
            $return = $this->get(route('studio.show',$clip))->assertOk();
            if ($action==='beginning') $return->assertSee(__('preview.fade'))->assertDontSee('value="beginning"',false);
            else $return->assertSee('id="'.$panel.'"',false);
            if ($action === 'lines') $return->assertSee('>flute</textarea>',false);
            $this->post(route('progress.retry',$job))->assertRedirect($destination);
            $this->getJson(route('studio.job.status',$job))->assertJsonPath('failure_presentation.message',__('studio_change.failed'));
            self::assertSame($before,$this->owner->refresh()->credit_balance);
            return;
        }
        self::assertSame('done',$job->status);
        $result = route('studio.change',$job);
        $this->getJson(route('studio.job.status',$job))->assertJsonPath('result_url',$result);
        $submit()->assertRedirect($result);
        $this->get(route('studio.show',$clip))->assertOk()->assertSee('Listen and choose');
        $page = $this->get($result)->assertOk()->assertSee('Keep the new one');
        $canBoth = in_array($action,['instrumental','vocals','isolate','another']);
        $canBoth ? $page->assertSee('Keep both') : $page->assertDontSee('Keep both');
        foreach ([1,2] as $attempt) $this->post($result,compact('choice'))->assertRedirect(route('studio.show',$clip));
        self::assertSame($before-($data['quoted_cost']??app(\App\Services\AdminSettingsService::class)->newCoverCost()),$this->owner->refresh()->credit_balance);
        self::assertSame($original,$clip->refresh()->only(array_keys($original)));
        self::assertSame($choice!=='new'||$cover,SongTakes::primary($clip)->id===$audio->id);
        $studio = $this->get(route('studio.show',$clip))->assertOk()->assertDontSee('Listen and choose');
        if ($cover) {
            self::assertSame($choice==='new',$clip->mediaAssets()->whereGenerationJobId($job->id)->where('is_primary',true)->exists());
        } elseif ($choice!=='both') {
            $prior = $clip->mediaAssets()->where('type','song_audio')->where('is_primary',false)->sole();
            $restore = route('studio.earlier',[$clip,$prior]);
            $studio->assertSee($restore);
            $this->post($restore)->assertRedirect(route('studio.show',$clip));
            self::assertSame($prior->id,SongTakes::primary($clip)->id);
        } else {
            self::assertNotSame($clip->id,$job->refresh()->clip_id);
            self::assertArrayNotHasKey('studio_draft',$job->clip->ai_metadata);
        }
    }

    public function test_explicit_reading_is_the_sung_target_but_never_rewrites_poetry(): void
    {
        $lines = [['text'=>'same word'],['text'=>'same word']];
        $change = ['index'=>1,'old'=>'same word','new'=>'same word','reading'=>'new sound'];
        $input = \App\Services\LineEditPlan::lyrics($lines,[$change],['same word','new sound']);
        $target = json_decode(substr($input,strpos($input,'[{')),true,flags:JSON_THROW_ON_ERROR)[0];
        self::assertSame('same word',$target['original']);
        self::assertSame(2,$target['occurrence']);
        self::assertSame('new sound',$target['new_lyric']);
        self::assertSame('new sound',$target['pronunciation']);
        self::assertStringNotContainsString('keeping the spelling',$target['action']);
        $poem = "same word\nsame word";
        self::assertSame($poem,\App\Services\LineChanges::replace($poem,$lines,[$change]));
    }

    public function test_explicit_word_beats_automatic_reading_without_changing_untouched_words(): void
    {
        $plan = \App\Services\LineEditPlan::class;
        self::assertSame('prepared new',$plan::marked('first new','prepared old','first old'));
        self::assertSame('prepared new',$plan::marked('first new','prepared néw','first old'));
        self::assertSame('first new sound',$plan::marked('first new sound','prepared old','first old'));
        self::assertSame('prepared same',$plan::marked('first same','prepared same','first same'));
        self::assertSame('زما کَتاب',$plan::marked('زما کَتاب','زما کِتاب','زما کتاب'));
    }

    public function test_cumulative_readings_follow_only_the_selected_version_and_current_targets(): void
    {
        $plan = \App\Services\LineEditPlan::class;
        $lines = [['text'=>'repeat'],['text'=>'repeat'],['text'=>'third']];
        $first = [['index'=>1,'old'=>'repeat','new'=>'repeat','reading'=>'accepted sound']];
        [, $saved] = $plan::prepareReadings($lines,$first,['one','automatic','three'],[]);
        $parent = decrypt(encrypt($saved));
        $next = [['index'=>2,'old'=>'third','new'=>'replacement']];
        [$readings,$child] = $plan::prepareReadings($lines,$next,['one','wrong','wrong'],$parent);
        self::assertSame(['one','accepted sound','replacement'],$readings);
        self::assertSame([1,2],array_keys($child));
        self::assertSame([1],array_keys($parent));
        $input = $plan::lyrics($lines,$next,$readings,$child);
        self::assertStringContainsString('accepted sound',$input);
        $targets = json_decode(substr($input,strpos($input,'[{')),true,flags:JSON_THROW_ON_ERROR);
        self::assertCount(1,$targets);
        self::assertSame('replacement',$targets[0]['new_lyric']);
        $redo = [['index'=>1,'old'=>'repeat','new'=>'repeat','reading'=>'updated sound']];
        [$fresh,$branch] = $plan::prepareReadings($lines,$redo,['one','automatic','three'],$parent);
        self::assertSame('updated sound',$fresh[1]);
        self::assertSame('accepted sound',$parent[1]['reading']);
        self::assertSame([1],array_keys($branch));
        self::assertStringNotContainsString('accepted sound',$plan::lyrics($lines,$redo,$fresh,$branch));
        $lines[1]['text']='unrelated';
        [$other,$clean] = $plan::prepareReadings($lines,$next,['one','independent','three'],$parent);
        self::assertSame('independent',$other[1]);
        self::assertArrayNotHasKey(1,$clean);
    }

    public function test_cumulative_auto_reading_survives_the_next_timed_passage(): void
    {
        $plan = \App\Services\LineEditPlan::class;
        $lines = [['text'=>'first'],['text'=>'second']];
        [, $saved] = $plan::prepareReadings($lines,[['index'=>0,'old'=>'first','new'=>'first']],['prepared first','second'],[]);
        $change = [['index'=>1,'old'=>'second','new'=>'second','reading'=>'another sound']];
        [$readings,$child] = $plan::prepareReadings($lines,$change,['reset','second'],$saved);
        $heard = [['source'=>'gemini','start'=>1,'end'=>4,'line_id'=>1],['source'=>'gemini','start'=>5,'end'=>7,'line_id'=>2]];
        $window = $plan::windows($heard,$change,10,true)[0];
        self::assertCount(1,$window['targets']);
        self::assertSame(2,$window['targets'][0]['line']);
        self::assertSame('prepared first',$child[0]['reading']);
        self::assertStringContainsString('prepared first',$plan::instruction($window,$heard,$readings));
        self::assertSame($plan::lyrics($lines,$change,$readings),$plan::lyrics($lines,$change,$readings,[1=>$child[1]]));
    }

    public function test_cumulative_legacy_recovery_requires_matching_version_digest_and_interaction(): void
    {
        $audio = new \App\Models\MediaAsset(['user_id'=>$this->owner->id,'clip_id'=>(string)Str::uuid(),'metadata'=>['take'=>'fixture']]);
        $ids = array_map(fn()=>(string)Str::uuid(),range(0,4));
        foreach ([[0,1,0,'first reading'],[1,2,1,'second reading'],[1,3,0,'other branch'],[2,4,1,'revised']] as [$from,$to,$index,$reading]) {
            $change=['index'=>$index,'old'=>'word','new'=>'word','reading'=>$reading];
            $input=\App\Services\LineEditPlan::lyrics([['text'=>'word'],['text'=>'word']],[$change],[$index=>$reading]);
            $trace=['source_sha256'=>'digest'.$from,'calls'=>[[
                'previous_interaction_id'=>'parent'.$from,'interaction_id'=>'parent'.$to,
                'returned_sha256'=>'digest'.$to,'input'=>$input,
            ]]];
            GenerationJob::create(['user_id'=>$audio->user_id,'clip_id'=>$audio->clip_id,'job_class'=>SingLine::class,
                'status'=>'done','request_metadata'=>['native_lyrics'=>true,'line_trace'=>encrypt($trace),
                'studio_change'=>['action'=>'fix','old'=>$ids[$from],'new'=>$ids[$to],'choice'=>'new','lines'=>[$change]]]]);
        }
        $lookup=new \ReflectionMethod(\App\Services\LineChanges::class,'priorReadings');
        $audio->id=$ids[4];
        $history=$lookup->invoke(null,$audio,'parent4','digest4');
        self::assertSame('first reading',$history[0]['reading']);
        self::assertSame('revised',$history[1]['reading']);
        self::assertSame([],$lookup->invoke(null,$audio,'parent3','digest4'));
        self::assertSame([],$lookup->invoke(null,$audio,'parent4','wrong'));
        $audio->id=$ids[1];
        self::assertCount(1,$lookup->invoke(null,$audio,'parent1','digest1'));
        $audio->user_id=(string)Str::uuid();
        self::assertSame([],$lookup->invoke(null,$audio,'parent1','digest1'));
        Http::assertNothingSent();
    }

    public function test_six_corrections_in_a_five_minute_performance(): void
    {
        $heard = $readings = $changes = [];
        $ids = [7,9,13,31,39,41];
        for ($i=1; $i<=50; ++$i) {
            $heard[] = ['line_id'=>$i,'source'=>'gemini','start'=>6*$i-5,'end'=>6*$i-1];
            $readings[] = "line $i";
            if (in_array($i,$ids,true)) {
                $changes[] = ['index'=>$i-1,'old'=>"line $i",'new'=>$i===39 ? "line $i" : "edited $i"];
            }
        }
        $normal = \App\Services\LineEditPlan::windows($heard,$changes,301,false);
        self::assertGreaterThan(1,count($normal));
        $experiment = \App\Services\LineEditPlan::windows($heard,$changes,301,true);
        self::assertCount(1,$experiment);
        foreach ([$normal,$experiment] as $plan) {
            self::assertSame($ids,array_column(array_merge(...array_column($plan,'targets')),'line'));
        }
        $prompt = \App\Services\LineEditPlan::instruction($experiment[0],$heard,$readings);
        self::assertStringContainsString('Correct the pronunciation',$prompt);
        self::assertSame('زما کَتاب',\App\Services\LineEditPlan::marked('زما کَتاب','زما کِتاب'));
        $heard[6]['source'] = 'mms';
        $this->expectException(\RuntimeException::class);
        \App\Services\LineEditPlan::windows($heard,$changes,301,false);
    }

    public function test_only_heard_occurrences_are_edited_and_the_single_window_is_opt_in(): void
    {
        $clip = $this->createSong('ps',true,60,"زما کتاب\nبل کتاب\nستا کتاب")->clip;
        $audio = SongTakes::primary($clip);
        $this->heard = [['line_id'=>3,'start'=>.2,'end'=>1.4],['line_id'=>2,'start'=>2,'end'=>3],
            ['line_id'=>3,'start'=>3.5,'end'=>4.5]];
        $submit = function () use ($clip,$audio) {
            $r = $this->post(route('studio.line.sing',$clip),['audio'=>$audio->id,'token'=>(string)Str::uuid(),
                'changes'=>[0=>'زما کَتاب',2=>'ستا کتاب'],'single_window'=>1])->assertRedirect();
            app()->call([Queue::pushed(SingLine::class)->last(),'handle']);
            return GenerationJob::findOrFail(basename($r->headers->get('Location')));
        };
        $job = $submit();
        self::assertSame('failed',$job->status);
        self::assertSame(0,$this->calls);
        self::assertSame(__('studio_change.unheard'),\App\Services\StudioChange::failure($job));
        $this->heard[] = ['line_id'=>1,'start'=>4.7,'end'=>5.8];
        $this->heard[3]['confirmed'] = false;
        self::assertSame('failed',$submit()->status);
        self::assertSame(0,$this->calls);
        $this->heard[3]['confirmed'] = true;
        $job = $submit();
        self::assertSame('done',$job->status);
        self::assertSame(1,$this->calls);
        $trace = decrypt($job->request_metadata['line_trace']);
        self::assertTrue($trace['single_window']);
        $call = $trace['calls'][0];
        self::assertSame([1,3,4],$call['replaced']);
        self::assertSame([3,3,1],array_column($call['targets'],'line'));
        self::assertStringContainsString('Correct the pronunciation',$call['input']);
        self::assertStringContainsString('کَتاب',$call['input']);
        self::assertNotEmpty($call['returned_sha256']);
        self::assertNotEmpty($call['output_sha256']);
        self::assertNotEmpty(collect($trace['usage'])->firstWhere('provider','lyria')['provider_cost_usd']);
        Http::assertSent(fn($r)=>($r['input']??null)===$call['input'] && $r['previous_interaction_id']===$call['previous_interaction_id']);
        $this->get(route('admin.jobs.index'))->assertOk()->assertSee(__('studio_change.trace'))->assertSee($call['returned_sha256']);
        $this->getJson(route('studio.job.status',$job))->assertDontSee($call['returned_sha256']);
        self::assertSame($audio->id,SongTakes::primary($clip)->id);
    }

    public function test_native_default_and_incompatible_interactions_never_require_timing(): void
    {
        $clip=$this->createSong('ps',true,60,"زما کتاب\nبل کتاب")->clip;
        $audio=SongTakes::primary($clip);
        $this->get(route('studio.show',$clip))->assertDontSee('name="join_lines"',false)->assertDontSee('name="native_lyrics"',false)->assertDontSee('name="passage"',false);
        $source=GenerationJob::findOrFail($audio->generation_job_id);
        $snapshot=SongTakes::snapshot($clip,$audio,$source);
        foreach (['expired-source','mismatched','base'] as $parent) {
            $take=[...$snapshot,'edit'=>encrypt(['id'=>$parent])];
            // Simulate corruption between validation and worker execution.
            $audio->update(['metadata'=>['take'=>encrypt($take)]]);
            $r=$this->post(route('studio.line.sing',$clip),['audio'=>$audio->id,'token'=>(string)Str::uuid(),
                'changes'=>[0=>'زما کتاب',1=>'بل کتاب']])->assertRedirect();
            $job=GenerationJob::findOrFail(basename($r->headers->get('Location')));
            self::assertTrue($job->request_metadata['native_lyrics']);
            if ($parent==='mismatched') {
                $take['native_sha256']=str_repeat('0',64);
                $audio->update(['metadata'=>['take'=>encrypt($take)]]);
                self::assertNull(SongTakes::panel($clip,$audio));
            }
            app()->call([Queue::pushed(SingLine::class)->last(),'handle']);
            $trace=decrypt($job->refresh()->request_metadata['line_trace']);
            self::assertTrue($trace['native_lyrics']);
            self::assertArrayNotHasKey('heard',$trace);
            if ($parent==='base') {
                self::assertSame('done',$job->status);
                self::assertSame('base',$trace['calls'][0]['previous_interaction_id']);
            } else {
                self::assertSame('incompatible_interaction',$job->error_message);
                self::assertSame(0,(int)$job->credits_charged);
                $this->getJson(route('studio.job.status',$job))->assertJsonPath('failure_presentation.message',__('studio_change.incompatible'));
            }
            self::assertSame($audio->id,SongTakes::primary($clip)->id);
        }
        Http::assertNotSent(fn($r)=>isset($r['contents'][0]['parts'][1]['inlineData']) || ($r['previous_interaction_id']??'')==='mismatched');
    }

    public function test_native_lyrics_uses_active_interaction_and_keeps_whole_return_without_alignment(): void
    {
        $poem = "زما کتاب\nبل کتاب\nزما کتاب";
        $clip = $this->createSong('ps',true,60,$poem)->clip;
        $this->get(route('studio.show',$clip))->assertDontSee('data-estimate',false);
        $old = SongTakes::primary($clip);
        foreach (['base','child'] as $n=>$parent) {
            $audio = SongTakes::primary($clip);
            $response = $this->post(route('studio.line.sing',$clip),['token'=>(string)Str::uuid(),
                'audio'=>$audio->id,'native_lyrics'=>1,'changes'=>[0=>'زما کَتاب',2=>'زما کتاب']])->assertRedirect();
            $job = GenerationJob::findOrFail(basename($response->headers->get('Location')));
            app()->call([Queue::pushed(SingLine::class)->last(),'handle']);
            self::assertSame('done',$job->refresh()->status);
            self::assertSame($n+1,$this->calls);
            self::assertArrayHasKey('pronunciation',$job->request_metadata);
            $trace = decrypt($job->request_metadata['line_trace']);
            self::assertTrue($trace['source_verified']);
            self::assertArrayNotHasKey('heard',$trace);
            self::assertCount(1,$trace['calls']);
            $call = $trace['calls'][0];
            self::assertSame($parent,$call['previous_interaction_id']);
            self::assertArrayNotHasKey('start',$call);
            self::assertStringContainsString('کَتاب',$call['input']);
            self::assertStringContainsString('Correct the pronunciation',$call['input']);
            if (!$n) self::assertStringContainsString('"occurrence":2',$call['input']);
            Http::assertSent(fn($r)=>($r['input']??null)===$call['input'] && $r['previous_interaction_id']===$parent);
            Http::assertNotSent(fn($r)=>str_starts_with($r->url(),'https://gemini.test/') && isset($r["contents"][0]["parts"][1]["inlineData"]));
            $new = $clip->mediaAssets()->whereGenerationJobId($job->id)->sole();
            self::assertSame($call['returned_sha256'],hash_file('sha256',app(\App\Services\MediaStorageService::class)->path($new)));
            self::assertSame($audio->id,SongTakes::primary($clip)->id);
            $this->get(route('studio.change',$job))->assertOk();
            $this->post(route('studio.change',$job),['choice'=>$n?'old':'new'])->assertRedirect();
            self::assertSame($n?$audio->id:$new->id,SongTakes::primary($clip)->id);
            self::assertSame("زما کَتاب\nبل کتاب\nزما کتاب",trim($clip->refresh()->lyrics_input));
        }
        self::assertSame($poem,trim(decrypt($old->refresh()->metadata['take'])['poem']));
    }

    public function test_native_lyrics_handles_missing_line_41_and_refusal_without_retry(): void
    {
        $poem = implode("\n",array_map(fn($i)=>"زما کتاب $i",range(1,50)));
        $clip = $this->createSong('ps',true,300,$poem)->clip;
        $clip->update(['ai_metadata'=>['open_order_known'=>false]]);
        $audio = SongTakes::primary($clip);
        $changes = [];
        foreach ([6,8,12,30,40] as $index) $changes[$index] = 'زما کتاب '.($index+1);
        $this->refusals = 1;
        foreach (['failed','done'] as $n=>$status) {
            $response = $this->post(route('studio.line.sing',$clip),['token'=>(string)Str::uuid(),
                'audio'=>$audio->id,'native_lyrics'=>1,'changes'=>$changes])->assertRedirect();
            $job = GenerationJob::findOrFail(basename($response->headers->get('Location')));
            app()->call([Queue::pushed(SingLine::class)->last(),'handle']);
            self::assertSame($status,$job->refresh()->status);
            self::assertSame($n+1,$this->calls);
            $trace = decrypt($job->request_metadata['line_trace']);
            self::assertSame(array_keys($changes),$trace['calls'][0]['targets']);
            foreach ($changes as $text) self::assertStringContainsString($text,$trace['calls'][0]['input']);
            self::assertSame(0,(int)$job->credits_charged);
            self::assertSame($audio->id,SongTakes::primary($clip)->id);
            self::assertSame($poem,trim($clip->refresh()->lyrics_input));
        }
    }

    public function test_admin_excerpt_copies_audio_without_a_new_asset_or_charge(): void
    {
        $clip=$this->createSong()->clip;
        $clip->update(['allow_download'=>true]);
        $audio=SongTakes::primary($clip);
        $path=app(\App\Services\MediaStorageService::class)->path($audio);
        $digest=hash_file('sha256',$path);
        $credits=$this->owner->refresh()->credit_balance;
        $url=$audio->download_url.'&part_start=1&part_end=3';
        $this->get(route('studio.show',$clip))->assertSee('data-download-part',false);
        $bytes=$this->get($url)->assertOk()->assertDownload('Shrang-1-3.mp3')->getContent();
        $probe=new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg','-v','error','-i','pipe:0','-ar','48000','-ac','2','-f','s16le','pipe:1']);
        $pcm=$probe->setInput($bytes)->mustRun()->getOutput();
        self::assertEqualsWithDelta(2,strlen($pcm)/192000,.1);
        $this->getJson($audio->download_url.'&part_start=3&part_end=2')->assertUnprocessable();
        $this->getJson($audio->download_url.'&part_start=0&part_end=999')->assertUnprocessable();
        self::assertSame($digest,hash_file('sha256',$path));
        self::assertSame($credits,$this->owner->refresh()->credit_balance);
        self::assertSame(1,$clip->mediaAssets()->whereType('song_audio')->count());
        $clip->update(['allow_download'=>false]);
        $this->get($url)->assertForbidden();
        $clip->update(['allow_download'=>true]);
        $this->actingAs(User::factory()->create(['role'=>'user','is_active'=>true,'email_verified_at'=>now()]));
        $this->get($url)->assertNotFound();
        self::assertSame(0,$this->calls);
    }

    public function test_incomplete_stem_edits_never_charge_or_replace_audio(): void
    {
        $clip=$this->createSong()->clip;
        $audio=SongTakes::primary($clip);
        $before=$this->owner->refresh()->credit_balance;
        $url=route('studio.audio.regenerate',$clip);
        $data=['song_change'=>'isolate','audio'=>$audio->id,'quoted_cost'=>6];
        $this->post($url,$data+['submission_token'=>(string)Str::uuid()])->assertSessionHasErrors('detail');
        foreach ([['status'=>'in_progress'],['id'=>null]] as $i=>$response) {
            $this->editResponse=$response;
            $r=$this->post($url,$data+['submission_token'=>(string)Str::uuid(),'detail'=>'flute'])->assertRedirect();
            $job=GenerationJob::findOrFail(basename($r->headers->get('Location')));
            $work=Queue::pushed(GenerateSongJob::class)->last();
            app()->call([$work,'handle']);
            app()->call([$work,'handle']);
            self::assertSame('failed',$job->refresh()->status);
            self::assertSame($i+1,$this->calls);
            self::assertSame($before,$this->owner->refresh()->credit_balance);
            self::assertSame($audio->id,SongTakes::primary($clip)->id);
        }
    }

    public function test_passage_guard_and_local_source_block(): void
    {
        $clip=$this->createSong('ps',true,60,"کتاب\nبل کتاب\nکتاب")->clip;
        $audio=SongTakes::primary($clip);
        $url=route('studio.line.sing',$clip);
        $data=['audio'=>$audio->id,'token'=>(string)Str::uuid(),'changes'=>[0=>'کتاب',2=>'کتاب']];
        $this->post($url,$data+['passage'=>1])->assertSessionHasErrors('changes');
        $job=GenerationJob::findOrFail($audio->generation_job_id);
        $take=SongTakes::snapshot($clip,$audio,$job);
        $audio->update(['metadata'=>['take'=>encrypt($take+['local_mix'=>true])]]);
        $this->post($url,$data+['passage'=>0])->assertSessionHas('error',__('studio_change.incompatible'));
        self::assertSame('incompatible',\App\Services\SongChanges::options($clip,$audio,$this->owner)['reason']);
        Queue::assertNotPushed(SingLine::class);
    }

    public function test_checked_reading_preserves_the_poem_after_acceptance(): void
    {
        $clip=$this->createSong('ps',true,60,"کتاب\nبل کتاب")->clip;
        $audio=SongTakes::primary($clip);
        $original=$clip->lyrics_input;
        $r=$this->post(route('studio.line.sing',$clip),['token'=>(string)Str::uuid(),'audio'=>$audio->id,
            'changes'=>[0=>'کَتاب'],'pronounce'=>[0=>1],'passage'=>1])->assertRedirect();
        $job=GenerationJob::findOrFail(basename($r->headers->get('Location')));
        app()->call([Queue::pushed(SingLine::class)->last(),'handle']);
        self::assertSame('done',$job->refresh()->status);
        $trace=decrypt($job->request_metadata['line_trace']);
        self::assertStringContainsString('کَتاب',$trace['calls'][0]['input']);
        self::assertCount(1,$trace['calls']);
        $this->post(route('studio.change',$job),['choice'=>'new'])->assertRedirect();
        self::assertSame($original,$clip->refresh()->lyrics_input);
        $legacy=SongTakes::snapshot($clip,SongTakes::primary($clip),GenerationJob::findOrFail($audio->generation_job_id));
        unset($legacy['native_sha256']);
        $current=SongTakes::primary($clip);
        $current->update(['metadata'=>['take'=>encrypt($legacy)]]);
        self::assertSame('incompatible',\App\Services\SongChanges::options($clip,$current,$this->owner)['reason']);
    }

    public function test_far_lines(): void
    {
        $clip = $this->createSong('ps',true,60,"زما کتاب\nیو بل کتاب\nزما کتاب")->clip;
        $clip->update(['title'=>'','visibility'=>'public','lyrics_public'=>true]);
        $identity = $clip->refresh()->only(['slug','display_title','visibility','lyrics_public']);
        $storage = app(\App\Services\MediaStorageService::class);
        $key = 'reels/'.Str::uuid().'.mp4';
        \Illuminate\Support\Facades\Storage::disk($storage->writeDisk())->put($key,'sample');
        $reel = $clip->mediaAssets()->create(['type'=>'reel_video','is_primary'=>true,'user_id'=>$clip->user_id,
            ...$storage->canonicalAssetAttributes($clip,$key),'file_size_bytes'=>6,'mime_type'=>'video/mp4','is_temp'=>false]);
        $audio = SongTakes::primary($clip);
        $this->heard = [
                ['line_id'=>1,'start'=>0.5,'end'=>11],['line_id'=>2,'start'=>12,'end'=>24],['line_id'=>3,'start'=>26,'end'=>39],
            ];
        $this->failAt=2;
        foreach (['failed','done'] as $status) {
            $response=$this->post(route('studio.line.sing',$clip),['token'=>(string)Str::uuid(),'audio'=>$audio->id,
                'native_lyrics'=>0,'changes'=>[0=>'نوی کتاب',2=>'ستا کتاب']])->assertSessionHasNoErrors()->assertRedirect();
            $job=GenerationJob::findOrFail(basename($response->headers->get('Location')));
            app()->call([Queue::pushed(SingLine::class)->last(),'handle']);
            self::assertSame($status,$job->refresh()->status);
            self::assertSame($audio->id,SongTakes::primary($clip)->id);
            self::assertSame($status==='done'?1:0,$clip->mediaAssets()->whereGenerationJobId($job->id)->count());
            self::assertArrayHasKey('pronunciation',$job->request_metadata);
            self::assertSame($status==='done'?4:2,$this->calls);
        }
        $this->get(route('studio.change',$job))->assertSee('نوی کتاب')->assertSee('ستا کتاب');
        $this->post(route('studio.change',$job),['choice'=>'new'])->assertRedirect();
        self::assertSame("نوی کتاب\nیو بل کتاب\nستا کتاب",trim($clip->refresh()->lyrics_input));
        self::assertSame($identity,$clip->only(array_keys($identity)));
        self::assertSame($reel->id,$clip->mediaAssets()->finishedReels()->sole()->id);
    }

    public function test_pronunciation_only_preserves_spelling_and_order(): void
    {
        $poem = "زما کتاب\nبل کتاب\nزما کتاب";
        $clip = $this->createSong('ps',true,60,$poem)->clip;
        $audio = SongTakes::primary($clip);
        $this->heard = [
                ['line_id'=>1,'start'=>0.5,'end'=>2],['line_id'=>2,'start'=>2.1,'end'=>4],['line_id'=>3,'start'=>4.1,'end'=>5.5],
            ];
        $url = route('studio.line.sing',$clip);
        $this->post($url,['token'=>(string)Str::uuid(),'audio'=>(string)Str::uuid(),'changes'=>[0=>'زما کتاب']])
            ->assertRedirect(route('studio.show',$clip).'#fix-line');
        foreach ([[2=>'زما کتاب'],[0=>'زما کتاب',2=>'زما کتاب']] as $selected) {
            $response = $this->post($url,['token'=>(string)Str::uuid(),'audio'=>$audio->id,'changes'=>$selected])->assertRedirect();
            $job = GenerationJob::findOrFail(basename($response->headers->get('Location')));
            self::assertSame(array_keys($selected),array_column($job->request_metadata['studio_change']['lines'],'index'));
            app()->call([Queue::pushed(SingLine::class)->last(),'handle']);
            self::assertSame('done',$job->refresh()->status);
            self::assertArrayHasKey('pronunciation',$job->request_metadata);
            $choice = route('studio.change',$job);
            $this->get($choice)->assertSee(__('studio_change.pronounce'));
            $this->post($choice,['choice'=>count($selected)===1?'old':'new'])->assertRedirect();
            self::assertSame($poem,trim($clip->refresh()->lyrics_input));
        }
    }

    public function test_word_edit_stops_on_refusal_and_keeps_unconfirmed_lyrics_separate(): void
    {
        $clip = $this->createSong('ps',true,60,"زما کتاب\nبل کتاب")->clip;
        $clip->update(['ai_metadata'=>[...$clip->ai_metadata,'open_order_known'=>false]]);
        $source=$clip->generationJobs()->findOrFail(SongTakes::primary($clip)->generation_job_id);
        $source->update(["request_metadata"=>[...$source->request_metadata,"song_outbound_attempts"=>[]]]);
        $audio = SongTakes::primary($clip);
        $studio = route('studio.show',$clip);
        $this->get($studio)->assertOk()->assertDontSee('data-edits',false)->assertDontSee(__('studio_change.tap'))->assertSee('data-studio-preview',false);
        $balance=$this->owner->refresh()->credit_balance;
        $this->heard = [
                ['line_id'=>1,'start'=>0.5,'end'=>3],['line_id'=>2,'start'=>3.5,'end'=>5.5],
            ];
        foreach ([1,0] as $refusals) {
            $this->calls=0;
            $this->refusals=$refusals;
            $response=$this->post(route('studio.line.sing',$clip),['token'=>(string)Str::uuid(),'audio'=>$audio->id,
                'changes'=>[0=>'ستر کتاب',1=>'بل کتاب']])->assertSessionHasNoErrors()->assertRedirect();
            $job=GenerationJob::findOrFail(basename($response->headers->get('Location')));
            app()->call([Queue::pushed(SingLine::class)->last(),'handle']);
            self::assertSame(1,$this->calls);
            self::assertSame($audio->id,SongTakes::primary($clip)->id);
            self::assertSame($balance,$this->owner->refresh()->credit_balance);
            self::assertArrayNotHasKey('word_edit_retry',$job->refresh()->request_metadata);
            if ($refusals) {
                $this->get($studio)->assertDontSee('name="join_lines"',false);
                $this->get(route('progress.edit',$job))->assertRedirect($studio)
                    ->assertSessionHas('studio_restore.changes',[0=>'ستر کتاب',1=>'بل کتاب']);
                $this->get($studio)->assertDontSee('name="join_lines"',false);
                $this->post(route('progress.retry',$job))->assertRedirect($studio);
                self::assertSame('failed',$job->status);
                $this->getJson(route('studio.job.status',$job))->assertJsonPath('failure_presentation.message',__('studio_change.refused'));
                $this->get($studio)->assertSee(__('studio_change.refused'));
            }
        }
        self::assertSame('done',$job->status);
        $url=route('studio.change',$job);
        $page=$this->get($url)->assertOk()->assertDontSee('<audio controls',false);
        self::assertSame(2,substr_count($page->getContent(),'data-media-controls='));
        $this->post($url,['choice'=>'new'])->assertRedirect();
        self::assertSame('',ClipLyricTiming::lyrics($clip->refresh()));
        self::assertStringContainsString('ستر کتاب',$clip->lyrics_input);
        $this->get($studio)->assertSee('data-version-audio',false)->assertDontSee('data-edits',false);
    }
    public function test_joined_groups_keep_base_and_replace_one_line_without_drift(): void
    {
        $clip=$this->createSong('ps',true,60,"alpha one\nbeta two\ngamma three")->clip;
        $original=SongTakes::primary($clip);
        $this->app->instance(\App\Services\LineJoin::class,new class extends \App\Services\LineJoin {
            public function times(string $path,string $dir,array $lines,string $language): array {
                $c=[];
                foreach ($lines as $i=>$line) {
                    $s=.5+2*$i;
                    $c[$i+1]=['start'=>$s,'end'=>$s+1,'words'=>[['start'=>$s,'end'=>$s+1]]];
                }
                return $c;
            }
        });
        $this->get(route('studio.show',$clip))->assertDontSee('name="join_lines"',false)->assertDontSee('data-estimate',false);
        $signal=(new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg','-v','error','-f','lavfi','-i',
            'anoisesrc=r=48000:seed=21:a=0.1','-t','6','-ac','2','-f','mp3','pipe:1']))->mustRun()->getOutput();
        $donor=(new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg','-v','error','-f','lavfi','-i',
            'anoisesrc=r=48000:seed=21:a=0.1','-t','6','-af',"volume=0.15:enable='between(t,0.6,1.35)+between(t,4.6,5.35)'",'-ac','2','-f','mp3','pipe:1']))->mustRun()->getOutput();
        $media=app(\App\Services\MediaStorageService::class);
        file_put_contents($media->path($original),$signal);
        $original->update(['metadata'=>['native_sha256'=>hash('sha256',$signal)]]);
        $line=['index'=>0,'new'=>'red rose'];
        $lines=[['text'=>'red rose'],['text'=>'next']];
        $cues=[1=>['start'=>.5,'end'=>1.5,'words'=>[['start'=>.5,'end'=>1.5]]],2=>['start'=>3.5,'end'=>4]];
        $other=$cues;
        $other[1]['end']=$other[1]['words'][0]['end']=2.8;
        $window=\App\Services\LineJoin::locate($line,$lines,"[0:00.4] red\n[0:01] rose",$cues,$other,6);
        self::assertFalse($window['uncertain']);
        $path=$media->path($original);
        $dir=dirname($path);
        $unchanged=\App\Services\LineJoin::render($dir,$path,[['path'=>$path,'rows'=>[1=>$window]]]);
        self::assertSame([1=>'unchanged'],$unchanged['failed']);
        $failed=new GenerationJob(['request_metadata'=>['studio_change'=>['action'=>'fix','skipped'=>$unchanged['failed']]]]);
        self::assertStringContainsString('The singer did not change this line.',\App\Services\StudioChange::failure($failed));
        foreach ([['red one','blue three'],['green one',null]] as $round=>[$one,$three]) {
            $audio=SongTakes::primary($clip);
            $this->editResponse=['steps'=>[['type'=>'model_output','content'=>[
                ['type'=>'text','text'=>"[0:00.5] $one\n[0:04.5] blue three"],
                ['type'=>'audio','data'=>base64_encode($donor)]]]]];
            $r=$this->post(route('studio.line.sing',$clip),['token'=>(string)Str::uuid(),'audio'=>$audio->id,
                'join_lines'=>1,'changes'=>array_filter([0=>$one,2=>$three])])->assertSessionHasNoErrors()->assertRedirect();
            $job=GenerationJob::findOrFail(basename($r->headers->get('Location')));
            app()->call([Queue::pushed(SingLine::class)->last(),'handle']);
            $m=$job->refresh()->request_metadata;
            self::assertSame('done',$job->status,$job->error_message??'');
            $calls=decrypt($m['line_trace'])['calls'];
            self::assertCount($round?1:2,$calls);
            foreach ($calls as $call) self::assertSame('base',$call['previous_interaction_id']);
            self::assertSame($audio->id,SongTakes::primary($clip)->id);
            $this->get(route('studio.change',$job))->assertSee('data-listen-change',false);
            $this->post(route('studio.change',$job),['choice'=>'new'])->assertRedirect();
            $current=SongTakes::primary($clip);
            $take=decrypt($current->metadata['take']);
            self::assertTrue($take['joined']);
            self::assertArrayNotHasKey('native_sha256',$take);
            self::assertSame([1,3],array_keys($take['composition']['kept']));
            self::assertSame('blue three',$take['composition']['fixes'][3]['new']);
            $pcm=file_get_contents(\App\Services\LineJoin::path($clip,...$take['composition']['archive']));
            [$x,$y]=$take['composition']['kept'][3];
            $hash=hash('sha256',substr($pcm,-8*($y-$x)));
            if ($round) self::assertSame($prior,$hash);
            $prior=$hash;
        }
        self::assertSame(3,$this->calls);
        self::assertFileExists($media->path($original));
        $this->get(route('studio.show',$clip))->assertSee(__('preview.previous_audio'))->assertSee(__('preview.unavailable_version'))->assertDontSee(__('changes.incompatible'))->assertSee('data-native-restore',false)->assertDontSee('change-instruments');
        // A separate failed request cannot discard a usable edit or change the written poem.
        $this->refusals=1;
        $this->editResponse['steps'][0]['content'][0]['text']='[0:04.5] blue THREE';
        $r=$this->post(route('studio.line.sing',$clip),['token'=>(string)Str::uuid(),'audio'=>$current->id,
            'join_lines'=>1,'changes'=>[0=>'bad one',2=>'blue THREE'],'pronounce'=>[2=>1]])->assertRedirect();
        $job=GenerationJob::findOrFail(basename($r->headers->get('Location')));
        app()->call([Queue::pushed(SingLine::class)->last(),'handle']);
        self::assertSame('done',$job->refresh()->status);
        $data=$job->request_metadata['studio_change'];
        self::assertSame([1=>'provider'],$data['skipped']);
        self::assertSame([3],array_keys($data['ranges']));
        $this->get(route('studio.change',$job))->assertSee(__('changes.cannot',['line'=>1]));
        $this->post(route('studio.change',$job),['choice'=>'new'])->assertRedirect();
        $current=SongTakes::primary($clip);
        self::assertSame("green one\nbeta two\nblue three",trim($clip->refresh()->lyrics_input));
        $this->editResponse['steps'][0]['content'][1]['data']=base64_encode($signal);
        $r=$this->post(route('studio.audio.regenerate',$clip),['audio'=>$current->id,'song_change'=>'add','detail'=>'drums',
            'submission_token'=>(string)Str::uuid(),'quoted_cost'=>6])->assertSessionHasNoErrors()->assertRedirect();
        $job=GenerationJob::findOrFail(basename($r->headers->get('Location')));
        app()->call([Queue::pushed(GenerateSongJob::class)->last(),'handle']);
        self::assertSame('done',$job->refresh()->status);
        self::assertTrue($job->request_metadata['carried_lines']);
        $this->post(route('studio.change',$job),['choice'=>'new'])->assertRedirect();
        $after=SongTakes::primary($clip);
        self::assertTrue($after->metadata['joined']);
        $snapshot=decrypt($after->metadata['take']);
        self::assertSame([1,3],array_keys($snapshot['composition']['kept']));
        self::assertFileExists(\App\Services\LineJoin::path($clip,...$snapshot['composition']['archive']));
        $this->post(route('studio.earlier',[$clip,$current]))->assertRedirect();
        self::assertSame($current->id,SongTakes::primary($clip)->id);
    }

    public function test_join_requires_local_word_evidence_and_unambiguous_repeat(): void
    {
        $row=['index'=>0,'new'=>'red rose'];
        $lines=[['text'=>'red rose'],['text'=>'red rose']];
        $a=[1=>['start'=>1,'end'=>2,'words'=>[['start'=>1,'end'=>2]]],2=>['start'=>3,'end'=>4]];
        $find=fn($b,$m=null)=>\App\Services\LineJoin::locate($row,$lines,'[0:01] red rose',$a,$b,6,$m);
        self::assertTrue($find($a)['uncertain']);
        self::assertSame('place',$find([]));
        self::assertSame('join',$find($a,[1.2,2.4]));
        self::assertSame('place',$find($a,[.5,3.2]));
        self::assertIsArray($find($a,[.5,2.4]));
        self::assertSame('timing',$find([1=>['start'=>4,'end'=>5,'words'=>[1]]]));
    }
}
