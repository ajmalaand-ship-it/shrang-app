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
}
