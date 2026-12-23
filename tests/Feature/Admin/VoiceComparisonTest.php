<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Admin\VoiceComparisonController as Voices;
use App\Models\MusicLabSong;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

final class VoiceComparisonTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (!str_ends_with($path, 'add_uploaded_video_to_media_assets_type.php')) {
                (require $path)->up();
            }
        }
        $this->useIsolatedMediaDisks();
    }

    public function test_interface_copy_is_present(): void
    {
        foreach (glob(resource_path("lang/*/comparison.php")) as $file) {
            $language = basename(dirname($file));
            foreach (["comparison.title", "comparison.filter", "comparison.good", "comparison.maybe", "comparison.no", "comparison.note", "comparison.retry", "comparison.unavailable", "narration.male", "narration.female", "narration.saved", "ui.common.play", "ui.common.pause"] as $key) {
                self::assertTrue(app("translator")->hasForLocale($key, $language), "$language $key");
            }
        }
    }

    public function test_private_comparison_and_saved_reviews(): void
    {
        $url = '/admin/music-lab/compare-voices';
        $member = User::factory()->create(['role'=>'user','is_active'=>true]);
        $admin = User::factory()->create(['role'=>'admin','is_active'=>true]);
        $this->actingAs($member)->get($url)->assertForbidden();
        $this->postJson($url)->assertForbidden();
        $this->actingAs($admin)->get('/admin/music-lab')->assertOk()->assertSee($url);
        $voices = array_merge(...array_values(Voices::GROUPS));
        self::assertCount(30, array_unique($voices));
        foreach ($voices as $voice) {
            $row = ['admin_id'=>$admin->id, 'language'=>'ps', 'title'=>$voice, 'source'=>Voices::TEXT, 'seconds'=>30];
            MusicLabSong::create($row + ['exposure_key'=>Voices::identity($voice,1),'status'=>'ready']);
        }
        $page = $this->get($url)->assertOk()->assertSee(Voices::TEXT);
        self::assertSame(30, substr_count($page->getContent(), 'data-play='));
        self::assertSame(1, substr_count($page->getContent(), Voices::TEXT));
        $input = ['voice'=>'Achird','rating'=>'good','note'=>'<clear>'];
        $this->postJson($url, ['voice'=>'Invalid']+$input)->assertUnprocessable();
        $this->postJson($url, ['rating'=>'invalid']+$input)->assertUnprocessable();
        $this->postJson($url, $input)->assertNoContent();
        $this->get($url)->assertSee('<clear>')->assertSee('data-rating="good" aria-pressed="true"', false);
        $this->postJson($url, ['rating'=>'maybe']+$input)->assertNoContent();
        $this->assertDatabaseHas('admin_settings', ['key'=>'lab.ps_memory.Achird','is_public'=>false]);
        MusicLabSong::create($row + ['exposure_key'=>Voices::identity($voice,2),'status'=>'failed']);
        $this->get($url)->assertSee('Recording unavailable')->assertSee('data-rating="maybe" aria-pressed="true"', false);
        Http::assertNothingSent();
    }
}
