<?php

namespace Tests\Feature\Admin;

use App\Models\Clip;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\SongTestStore;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

final class SongTestsPageTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private string $testStorage;
    private User $owner;
    private Clip $clip;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rebuildIsolatedMediaSchema();
        $this->useIsolatedMediaDisks();
        $this->testStorage = storage_path('framework/testing/song-tests-'.Str::uuid());
        File::ensureDirectoryExists($this->testStorage.'/app/private');
        $this->app->useStoragePath($this->testStorage);
        $this->owner = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->clip = $this->clip();
        File::put(storage_path('app/private/song-test-seed.json'), json_encode([
            'owner' => $this->owner->id,
            'group' => ['title' => 'Timing trial', 'songs' => [
                1 => ['clip' => $this->clip->id, 'way' => 'C', 'start' => 7.56, 'end' => 160],
                2 => ['clip' => $this->clip()->id, 'way' => 'B', 'start' => 3, 'end' => 162],
            ]],
        ], JSON_THROW_ON_ERROR));
    }

    protected function tearDown(): void
    {
        if (isset($this->testStorage)) {
            File::deleteDirectory($this->testStorage);
        }
        parent::tearDown();
    }

    public function test_owner_can_review_in_any_order_and_reveal_results_after_both_answers(): void
    {
        $url = '/admin/song-tests/timing';
        $this->get($url)->assertRedirect();
        $this->actingAs(User::factory()->create(['is_active' => true]))->get($url)->assertForbidden();
        $otherAdmin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($otherAdmin)->get($url)->assertNotFound();
        $this->get($url.'/1/audio')->assertNotFound();
        $this->post($url.'/1', $this->answer())->assertNotFound();
        $this->post($url.'/dictionary')->assertNotFound();

        $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('Timing trial')->assertSee('لمر')
            ->assertDontSee('Results by way')->assertDontSee('7.56')->assertDontSee($this->clip->id);
        $this->get($url.'/1/audio')->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        $this->post($url.'/2', ['none' => '1'] + $this->answer())->assertRedirect();
        $this->get($url)->assertSee('1 of 2 answered')->assertDontSee('Results by way');
        $this->post($url.'/1', ['skipped' => [3]] + $this->answer())->assertSessionHasErrors('skipped.0');
        $this->post($url.'/1', ['skipped' => [2]] + ['none' => '1'] + $this->answer())->assertRedirect();
        $this->get($url)->assertSee('Results by way')->assertSee('7.56');
        $this->post($url.'/1', ['none' => '1', 'overall' => 4] + ['none' => '1'] + $this->answer())->assertRedirect();
        $this->post($url.'/dictionary')->assertRedirect();
        $this->post($url.'/dictionary')->assertRedirect();
        $state = app(SongTestStore::class)->read();
        self::assertSame(4, $state['answers']['timing'][1]['overall']);
        self::assertSame([], $state['answers']['timing'][1]['skipped']);
        self::assertSame(['لمر' => true], $state['waiting']);
    }

    public function test_owner_can_add_another_group_using_private_songs(): void
    {
        $this->actingAs($this->owner)->post('/admin/song-tests', [
            'title' => 'Follow-up',
            'songs' => [['clip' => $this->clip->id, 'way' => 'B', 'start' => 1, 'end' => 120]],
        ])->assertRedirect();
        $this->get('/admin/song-tests')->assertSeeInOrder(['Timing trial', 'Follow-up']);
    }

    private function answer(): array
    {
        return ['start' => 'good', 'end' => 'tail', 'overall' => 5, 'words' => 'لمر'];
    }

    private function clip(): Clip
    {
        $clip = Clip::create([
            'user_id' => $this->owner->id, 'title' => 'Private fixture', 'lyrics_input' => "لمر\n\nاسمان",
            'language' => 'ps', 'script_direction' => 'rtl', 'status' => 'ready', 'visibility' => 'private',
        ]);
        $key = 'audio/'.$clip->id.'.mp3';
        Storage::disk('media_private')->put($key, 'isolated test audio');
        MediaAsset::create([
            'user_id' => $this->owner->id, 'clip_id' => $clip->id, 'type' => 'song_audio', 'storage_disk' => 'media_private',
            'storage_key' => $key, 'mime_type' => 'audio/mpeg', 'is_primary' => true, 'is_temp' => false, 'lifecycle_status' => 'ready',
        ]);

        return $clip;
    }
}
