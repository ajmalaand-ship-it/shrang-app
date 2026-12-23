<?php

namespace Tests\Feature\Admin;

use App\Models\MusicLabSong;
use App\Models\User;
use App\Services\AI\PoemVoice;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

final class PoemVoiceTest extends TestCase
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

    public function test_retired_voice_tests_are_not_available(): void
    {
        $admin = User::factory()->create(['role'=>'admin', 'is_active'=>true]);
        $this->actingAs($admin)->get('/admin/music-lab?section=lab_voice')->assertOk()
            ->assertDontSee('Poem voice test')->assertDontSee('Compare voices');
        $this->post('/admin/music-lab/review', ['provider'=>'gemini_tts'])->assertNotFound();
        $this->get('/admin/music-lab/compare-voices')->assertNotFound();
        foreach (['retired', 'ready'] as $status) {
            $song = MusicLabSong::create(['admin_id'=>$admin->id, 'language'=>'ps', 'title'=>'Voice sample',
                'source'=>'test','exposure_key'=>hash('sha256',$status),'seconds'=>30,
                'storage_key'=>'admin/music-lab/test.wav','status'=>$status]);
            $this->get(route('admin.music-lab.show',$song))->assertNotFound();
        }
        $this->get('/admin/music-lab?section=lab_library')->assertOk()->assertDontSee('Voice sample');
        Http::assertNothingSent();
    }

    public function test_voice_price_changes_in_january(): void
    {
        self::assertSame('$0.013500', PoemVoice::price(60 * 25 * 18));
        $this->travelTo(now('UTC')->setDate(2027, 1, 1));
        self::assertSame('$0.027000', PoemVoice::price(60 * 25 * 18));
    }

}
