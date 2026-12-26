<?php

namespace Tests\Feature\Admin;

use App\Models\MusicLabSong;
use App\Models\User;
use App\Support\ListeningTrial as L;
use App\Support\SpokenText;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

final class ListeningTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private const URL = 'https://generativelanguage.googleapis.com/v1beta/interactions';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['ai.gemini.api_key' => 'fake', 'ai.pashto.openai_key' => 'fake',
            'ai.pashto.providers' => ['main' => 'openai', 'backup' => null]]);
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (!str_ends_with($path, 'add_uploaded_video_to_media_assets_type.php')) {
                (require $path)->up();
            }
        }
        $this->useIsolatedMediaDisks();
        $this->travelTo(now()->setDate(2026, 12, 22));
    }

    public function test_only_admins_can_listen_and_save_each_word_and_answer(): void
    {
        $url = '/admin/music-lab/listen';
        $member = User::factory()->create(['role'=>'user','is_active'=>true]);
        $admin = User::factory()->create(['role'=>'admin','is_active'=>true]);
        $this->actingAs($member)->get($url)->assertForbidden();
        $this->postJson($url)->assertForbidden();
        $this->actingAs($admin)->get('/admin/music-lab')->assertOk()->assertSee($url);
        self::assertNotSame(L::ORDER[1],L::ORDER[2]);
        foreach (L::ORDER as $q=>$items) {
            foreach ($items as $i=>$method) {
                MusicLabSong::create(['admin_id'=>$admin->id,'title'=>'Private listening · test','language'=>'ps',
                    'source'=>$q<=2? SpokenText::prepare(L::TEXT,$method):($q===3?L::NEWS[$i]:'ازمایښت'),
                    'seconds'=>30,'status'=>'ready','exposure_key'=>L::key("$q-$i")]);
            }
        }
        $this->postJson($url,['question'=>1,'wrong'=>['5-1']])->assertUnprocessable();
        $this->postJson($url,['question'=>4,'choice'=>3])->assertUnprocessable();
        $this->get($url.'?q=5')->assertDontSee('<details>',false);
        foreach (L::ORDER as $q=>$items) {
            $page=$this->get($url.'?q='.$q)->assertOk()->assertDontSee('Orus')->assertDontSee('LETTERS');
            if($dir=getenv("SHRANG_WIZARD_BROWSER_DIR")) file_put_contents("$dir/listen$q.html",$page->getContent());
            self::assertSame(count($items),substr_count($page->getContent(),'data-audio="'));
            $data=['question'=>$q,'choice'=>1,'wrong'=>$q<3?['0-0','1-3']:[],'note'=>$q===4?'ښه':null];
            $this->postJson($url,$data)->assertNoContent();
            self::assertSame($data['wrong'],$this->get($url.'?q='.$q)->viewData('answers')[$q]['wrong']);
        }
        if($dir=getenv("SHRANG_WIZARD_BROWSER_DIR")) file_put_contents("$dir/listen5.html",$this->get($url."?q=5")->getContent());
        $this->get($url.'?q=5')->assertOk()->assertSee('LETTERS')->assertSee('Sulafat')->assertSee('/d͡zanˈɡla/');
        Http::assertNothingSent();
    }

    public function test_pop_players_and_votes_are_private_and_blind_until_saved(): void
    {
        $url = '/admin/music-lab/pop';
        $member = User::factory()->create(['role'=>'user','is_active'=>true]);
        $admin = User::factory()->create(['role'=>'admin','is_active'=>true]);
        $this->get($url.'/2')->assertRedirect();
        $this->actingAs($member)->get($url.'/3')->assertForbidden();
        $this->postJson($url)->assertForbidden();
        $this->actingAs($admin)->get('/admin/music-lab')->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertSee('Song 3')->assertDontSee('Lyria');
        $this->get($url.'/4')->assertNotFound();
        $scores = array_fill(1, 3, ['sound'=>4, 'words'=>3, 'note'=>'<script>unsafe</script>']);
        $scores[1]['words'] = 6;
        $this->postJson($url, compact('scores'))->assertUnprocessable();
        $scores[1]['words'] = 5;
        $this->post($url, compact('scores'))->assertRedirect($url);
        $this->get($url)->assertSee('Lyria 3.5')->assertSee('Lyria 4')->assertSee($scores[1]['note']);
    }

    public function test_lyria_trial_is_private_and_reveals_models_only_after_valid_ratings(): void
    {
        $url = '/admin/music-lab/lyria-4-test';
        $member = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->get("$url/1")->assertRedirect();
        $this->actingAs($member)->get($url)->assertForbidden();
        $this->get("$url/1")->assertForbidden();
        $this->postJson($url)->assertForbidden();
        $this->actingAs($admin)->get('/admin/music-lab')->assertOk()->assertSee($url);
        $page = $this->get($url)->assertOk()->assertSee('Dari A')->assertSee('Dari B')
            ->assertSee('Play the changed part')->assertDontSee('Lyria 3.5');
        foreach (range(1, 8) as $track) {
            $page->assertSee("$url/$track");
        }
        $this->get("$url/9")->assertNotFound();
        $path = storage_path('app/private/lyria-test/1.mp3');
        \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($path));
        $this->assertFileDoesNotExist($path);
        try {
            file_put_contents($path, 'dummy audio');
            $this->get("$url/1", ['Range' => 'bytes=0-3'])->assertStatus(206)
                ->assertHeader('Content-Type', 'audio/mpeg')->assertHeader('Cache-Control', 'no-store, private');
        } finally {
            unlink($path);
        }
        $scores = array_fill(1, 8, ['rating' => 4, 'note' => 'Clear']);
        $scores[8]['rating'] = 6;
        $this->postJson($url, compact('scores'))->assertUnprocessable();
        $this->get($url)->assertDontSee('Lyria 3.5');
        $scores[8]['rating'] = 5;
        $this->post($url, compact('scores'))->assertRedirect($url);
        $this->get($url)->assertSee('Dari A  · Lyria 3.5')->assertSee('Dari B  · Lyria 4')->assertSee('Clear');
        $other = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($other)->get($url)->assertDontSee('Lyria 3.5')->assertDontSee('Clear');
        Http::assertNothingSent();
    }

    private function trialInput(): array
    {
        return ['poem'=>"  one\ntwo\nthree\nfour  ", 'language'=>'ps', 'voice'=>'male', 'style'=>'modern_emotional',
            'seconds'=>60, 'marks'=>false, 'system'=>false];
    }

    public function test_lab_switches_and_language_availability(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'admin','is_active'=>true]));
        $url = '/admin/music-lab/lyria/prepare';
        Http::fake(['*/v1/responses' => function ($request) {
            $marked = str_replace('کتاب', 'کِتاب', $request['input']);
            return Http::response(['output'=>[['content'=>[['text'=>json_encode(['marked_lyrics'=>$marked])]]]]]);
        }]);
        $this->postJson($url, ['style'=>'', 'seconds'=>300,'voice'=>'no_preference','poem'=>"one\ntwo\nthree\nfour"]+$this->trialInput())
            ->assertOk()->assertJsonPath('words',"one\ntwo\nthree\nfour");
        $input = ['poem'=>"کتاب کتاب\nکتاب کتاب"] + $this->trialInput();
        foreach ([false,true] as $marks) {
            foreach ([false,true] as $system) {
                $body = compact('marks','system') + $input;
                $before = Http::recorded()->count();
                $result = $this->postJson($url,$body)->assertOk()->assertJsonStructure(['words','music','ticket','left','repeated']);
                if (!$marks) {
                    self::assertSame($before, Http::recorded()->count());
                } else {
                    self::assertGreaterThan($before, Http::recorded()->count());
                }
                if (!$marks && !$system) {
                    self::assertSame($input['poem'], $result->json('words'));
                }
                if ($marks && !$system) {
                    self::assertStringContainsString('کِتاب',$result->json('words'));
                }
            }
        }
        $prompts = app(\App\Services\PromptService::class);
        foreach (['fa_ir','fa_af','en'] as $language) {
            $style = array_key_first($prompts->createChoices($language));
            $body = compact('language','style') + $input;
            $this->postJson($url,['system'=>true]+$body)->assertStatus($language==='fa_af'?200:422);
            $this->postJson($url,['marks'=>true]+$body)->assertStatus($language==='en'?422:200);
        }
        Http::assertSent(fn ($request) => str_contains($request['instructions'] ?? '', 'Tehran'));
        self::assertSame(0, MusicLabSong::count());
    }

    public function test_singer_lab_review_keeps_both_copies_and_reuses_them_without_new_marking(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $url = '/admin/music-lab/lyria';
        $this->actingAs(User::factory()->create(['role'=>'admin','is_active'=>true]));
        $input = ['poem'=>'ګُلُونَه','language'=>'ps','seconds'=>60,'style'=>'modern_emotional',
            'system'=>true,'marks'=>false] + $this->trialInput();
        $result = $this->postJson("$url/prepare", $input)->assertOk()->json();
        self::assertNotSame($result['words'], $result['fourWords']);
        $this->post("$url/make", ['choice'=>'both', 'ticket'=>$result['ticket'], 'words'=>$result['words'],
            'four_words'=>$result['fourWords'], 'music'=>$result['music']])->assertRedirect();
        $songs = \App\Models\MusicLabSong::all();
        self::assertCount(2,$songs);
        foreach ($songs as $song) {
            $data = $song->trial();
            self::assertSame($result[$data['model']==='lyria-4'?'fourWords':'words'],$data['words']);
            self::assertSame($result['fourWords'],$data['input']['four_words']);
            self::assertSame($result['words'],$data['input']['old_words']);
        }
        Http::assertNothingSent();
    }

    public function test_lab_exact_pair_replay_private_audio_ratings_and_deletion(): void
    {
        $url = '/admin/music-lab/lyria';
        $admin = User::factory()->create(['role'=>'admin','is_active'=>true]);
        $member = User::factory()->create(['role'=>'user','is_active'=>true]);
        $this->actingAs($member)->postJson("$url/prepare")->assertForbidden();
        $this->postJson("$url/make")->assertForbidden();
        $input = $this->trialInput();
        $prepared = $this->actingAs($admin)->postJson("$url/prepare",$input)->assertOk();
        self::assertSame($input['poem'],$prepared->json('words'));
        Http::assertNothingSent();
        $this->mock(\App\Services\AudioValidationService::class, function ($mock) {
            $mock->makePartial()->shouldReceive('probeMp3')->twice()->andReturn(['duration_seconds'=>61.4]);
        });
        Http::fake([self::URL=>Http::response(['id'=>'private-handle','steps'=>[['type'=>'model_output','content'=>[
            ['type'=>'text','text'=>'private-plan'],['type'=>'audio','data'=>base64_encode(str_repeat('z',4096))],
        ]]]])]);
        $payload = ['ticket'=>$prepared->json('ticket'),'words'=>"  [Intro]\n\nEdited  \n",'music'=>"  New  \n",'choice'=>'both'];
        $this->post("$url/make",$payload)->assertRedirect();
        $this->post("$url/make",$payload)->assertRedirect();
        self::assertSame(2,MusicLabSong::count());
        Http::assertSentCount(2);
        foreach (['lyria-3.5','lyria-4'] as $model) {
            Http::assertSent(fn ($r) => $r['model']===$model && $r['input']===$payload['music']."\n\nLyrics:\n".$payload['words']);
        }
        $song = MusicLabSong::all()->first(fn ($s) => $s->trial()['model']==='lyria-4');
        self::assertSame('ready',$song->status);
        self::assertSame('private-handle',\Illuminate\Support\Facades\Crypt::decrypt($song->trial()['edit'])['id']);
        $this->get('/admin/music-lab?again='.$song->id)->assertOk()->assertSee('Edited')->assertDontSee('private-handle')->assertDontSee('private-plan');
        $audio = route('admin.music-lab.audio',$song);
        $this->actingAs($member)->get($audio)->assertForbidden();
        $this->delete("$url/$song->id")->assertForbidden();
        $this->actingAs($admin)->get($audio)->assertOk();
        $this->post("$url/$song->id/save",['words'=>5,'sound'=>3,'note'=>'ok'])->assertRedirect();
        self::assertSame('ok',$song->refresh()->trial()['ratings']['note']);
        $this->delete("$url/$song->id")->assertRedirect();
        $this->get($audio)->assertNotFound();
        $this->post("$url/make",$payload)->assertRedirect();
        Http::assertSentCount(2);
        self::assertSame(0,\App\Models\Clip::count());
        self::assertSame(0,\App\Models\GenerationJob::count());
    }

    public function test_lab_model_limits_and_failure_without_fallback(): void
    {
        $url = '/admin/music-lab/lyria';
        $this->actingAs(User::factory()->create(['role'=>'admin','is_active'=>true]));
        Http::fake([self::URL => Http::response(['steps'=>[]])]);
        foreach ([30=>'lyria-3.5',300=>'lyria-4'] as $seconds=>$valid) {
            $preview = $this->postJson("$url/prepare",compact('seconds')+$this->trialInput())->assertOk();
            $payload = $preview->json();
            foreach (array_diff(['both','lyria-3.5','lyria-4'],[$valid]) as $choice) {
                $this->postJson("$url/make",compact('choice')+$payload)->assertUnprocessable();
            }
            $this->post("$url/make",['choice'=>$valid]+$payload)->assertRedirect();
        }
        Http::assertSentCount(2);
        self::assertSame(2,MusicLabSong::whereStatus('failed')->count());
        $this->get('/admin/music-lab')->assertSee(__('trial.empty'));
    }
}
