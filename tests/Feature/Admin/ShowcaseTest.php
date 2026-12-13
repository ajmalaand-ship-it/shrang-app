<?php

namespace Tests\Feature\Admin;

use App\Models\Clip;
use App\Models\ClipFeature;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\HomepageContent;
use App\Services\LegalSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ShowcaseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('s', 32))]);
        Http::preventStrayRequests();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
        Storage::fake(config('media.public_disk'));
        Storage::fake(config('media.private_disk'));
    }

    public function test_picker_filters_and_keeps_unapproved_songs_out_of_results_and_preview(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true, 'name' => 'Example Creator']);
        $shrang = $this->song($admin, 'Shrang example', 'public', 'ur');
        $this->song($owner, 'Allowed example', 'public', 'ur', true);
        $private = $this->song($admin, 'Private Shrang example', 'private', 'ur');
        $hidden = $this->song($owner, 'Hidden user song', 'public', 'ur', true);
        $hidden->update(['moderation_status' => 'hidden']);
        $unapproved = $this->song($owner, 'Never listed', 'public', 'ur');
        $privateUser = $this->song($owner, 'Private user song', 'private', 'ur', true);
        $this->song($admin, 'Background only', type: 'bed_audio');
        ClipFeature::create(['clip_id' => $unapproved->id, 'featured_by' => $admin->id]);

        $this->actingAs($admin)->get('/admin/discover')->assertOk()
            ->assertSeeText('Shrang example')->assertSeeText('Allowed example')->assertSeeText('Example Creator')
            ->assertDontSeeText('Private Shrang example')->assertDontSeeText('Never listed')->assertDontSeeText('Background only')
            ->assertDontSeeText('Private user song')->assertDontSeeText('Hidden user song')
            ->assertDontSeeText('On Discover now')->assertDontSeeText('Add to Discover');
        $this->get('/admin/discover?homepage=ps')->assertOk()->assertDontSeeText('Allowed example');
        $preview = fn (Clip $clip) => route('admin.discover.preview', $clip->mediaAssets()->first());
        $result = $this->get($preview($shrang))->assertOk();
        $this->assertStringContainsString('no-store', $result->headers->get('Cache-Control'));
        $this->get($preview($unapproved))->assertNotFound();
        $this->get($preview($private))->assertOk();
        $this->get($preview($hidden))->assertNotFound();
        foreach ([$private, $unapproved, $privateUser] as $clip) {
            $this->postJson(route('admin.discover.homepage'), ['scope' => 'en', 'songs' => [$clip->id]])->assertUnprocessable();
        }
        $this->actingAs($owner)->get('/admin/discover')->assertForbidden();
        $this->get($preview($private))->assertForbidden();
        $this->postJson(route('admin.discover.homepage'), ['scope' => 'en', 'songs' => []])->assertForbidden();
    }

    public function test_automatic_catalog_requires_a_cover_and_orders_by_creation_even_with_old_pins(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true]);
        $old = $this->song($admin, 'Old pinned song');
        $old->forceFill(['created_at' => now()->subDay()])->save();
        ClipFeature::create(['clip_id' => $old->id, 'featured_by' => $admin->id, 'is_pinned' => true]);
        $new = $this->song($owner, 'New approved song', allow: true);
        $this->get('/discover')->assertDontSeeText($new->title);
        app(HomepageContent::class)->save('en', null, [$new->id], $admin->id);
        $missing = $this->song($admin, 'No cover');
        $missing->mediaAssets()->where('type', 'cover_image')->update(['is_primary' => false]);
        $this->song($owner, 'No permission');
        $this->song($admin, 'Private example', 'private');
        $this->assertSame([$new->id, $old->id], $this->get('/discover')->assertOk()->viewData('clips')->pluck('id')->all());
        $this->get('/player/'.$new->slug)->assertOk();
        $this->postJson('/discover/'.$new->slug.'/like')->assertOk();
        $new->update(['visibility' => 'private']);
        $this->get('/discover')->assertDontSeeText($new->title);
        $this->get('/player/'.$new->slug)->assertNotFound();
    }

    public function test_localized_automatic_lists_require_admin_approval_and_live_creator_consent(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true]);
        $clip = $this->song($owner, 'Urdu example', language: 'ur', allow: true);
        $home = app(HomepageContent::class);
        $local = fn () => app(\App\Services\DiscoverService::class)->getFeatured([], 'ur')->total();
        $this->assertSame(0, $local());
        $this->assertCount(0, $home->forPage('ur')['featured']);
        ClipFeature::create(['clip_id' => $clip->id, 'featured_by' => $admin->id]);
        $this->assertSame(1, $local());
        $clip->forceFill(['allow_shrang_feature' => false])->save();
        $this->assertSame(0, $local());
        $this->assertCount(0, $home->forPage('ur')['featured']);
    }

    public function test_discover_pages_are_stable_and_empty_homepages_show_the_newest_eight(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $ids = [];
        foreach (range(0, 24) as $index) {
            $clip = $this->song($admin, 'Page example '.$index);
            $clip->forceFill(['created_at' => now()->subMinutes($index)])->save();
            $ids[] = $clip->id;
        }
        $this->assertSame(array_slice($ids, 0, 8), app(HomepageContent::class)->forPage('en')['featured']->modelKeys());
        foreach ([1, 2] as $page) {
            $results = $this->get('/discover?page='.$page)->assertOk()->viewData('clips');
            $this->assertSame(array_slice($ids, ($page - 1) * 24, 24), $results->pluck('id')->all());
        }
    }

    public function test_snapshot_order_is_preserved_until_save_and_private_songs_are_never_published(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $songs = collect(range(1, 9))->map(fn ($i) => $this->song($admin, 'Example '.$i, reel: true));
        $home = app(HomepageContent::class);
        $this->assertCount(8, $home->forPage('en')['featured']);
        $ids = $songs->pluck('id')->all();
        $initial = ['hero' => $ids[2], 'songs' => [$ids[1], $ids[0]]];
        \App\Models\AdminSetting::create(['key' => 'homepage_start_en', 'value' => json_encode($initial),
            'group' => 'discover', 'label' => 'Starting songs', 'cast' => 'json']);
        $this->assertSame($initial['songs'], $home->forPage('en')['featured']->modelKeys());
        $this->actingAs($admin);
        $save = fn ($songs) => $this->postJson(route('admin.discover.homepage'), ['scope' => 'en', 'songs' => $songs]);
        $save($ids)->assertUnprocessable();
        $save([$ids[0], $ids[0]])->assertUnprocessable();
        $songs[8]->update(['visibility' => 'private']);
        $save([$ids[8]])->assertUnprocessable();
        $this->assertSame('private', $songs[8]->fresh()->visibility);
        $this->assertSame($initial, $home->selection('en'));
        $save(array_slice($ids, 0, 8))->assertOk();
        $this->assertSame(array_slice($ids, 0, 8), $home->forPage('en')['featured']->modelKeys());
        $this->assertSame($ids[2], $home->forPage('en')['heroClip']->id);
    }

    public function test_pashto_search_normalizes_both_title_and_lyrics(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $title = $this->song($admin, 'ي کِتابـ ۀ، یېۍ', 'public', 'ps');
        $lyrics = $this->song($admin, 'Lyrics result', 'public', 'ps');
        $lyrics->update(['lyrics_input' => 'ې كُتابـ ة، يیې']);
        $this->actingAs($admin)->getJson('/admin/discover?'.http_build_query(['search' => 'ۍ کتاب ه، ییی']))
            ->assertOk()->assertJsonFragment(['ids' => [$title->id, $lyrics->id]]);
    }

    public function test_homepage_slots_fall_back_after_revocation_privacy_or_deletion(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true]);
        $fallback = $this->song($admin, 'Newest Discover song', 'public', 'ur', reel: true);
        $approved = $this->song($owner, 'Approved example with reel', 'public', 'ur', true, reel: true);
        $other = $this->song($admin, 'Another example', 'public', 'en', reel: true);
        $bed = $this->song($admin, 'Background music example', reel: true, type: 'bed_audio');
        ClipFeature::create(['clip_id' => $bed->id, 'featured_by' => $admin->id, 'is_pinned' => true]);

        $this->actingAs($admin);
        $this->postJson(route('admin.discover.homepage'), [
            'scope' => 'en', 'hero' => $approved->id, 'songs' => [$fallback->id, $other->id, $approved->id],
        ])->assertOk();
        $homepage = app(HomepageContent::class);
        $this->assertSame([$fallback->id, $other->id, $approved->id], $homepage->selection('en')['songs']);
        $this->assertSame($approved->id, $homepage->forPage('en')['heroClip']->id);
        $this->get('/')->assertDontSeeText($bed->title);
        $this->assertSame([$fallback->id, $other->id, $approved->id], $homepage->forPage('en')['featured']->modelKeys());

        $this->postJson(route('admin.discover.homepage'), ['scope' => 'ur', 'songs' => [$other->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('songs');
        $this->postJson(route('admin.discover.homepage'), ['scope' => 'ur', 'songs' => [$approved->id]])->assertOk();
        app(AdminSettingsService::class)->set(LegalSettings::LIVE, '1');
        $this->actingAs($owner)->patch(route('studio.feature-permission', $approved), ['allow_shrang_feature' => 0])
            ->assertRedirect();
        $this->get('/discover')->assertDontSeeText($approved->title);
        $this->get('/')->assertDontSeeText($approved->title);
        $this->assertNull($homepage->forPage('en')['heroClip']);
        $this->assertSame([$fallback->id], $homepage->forPage('ur')['featured']->modelKeys());

        $other->update(['visibility' => 'private']);
        $this->get('/')->assertDontSeeText($other->title);
        $fallback->delete();
        $this->get('/')->assertDontSeeText($fallback->title);
        $this->get('/discover')->assertDontSeeText($fallback->title);
    }

    private function song(
        User $owner,
        string $title,
        string $visibility = 'public',
        string $language = 'en',
        bool $allow = false,
        bool $reel = false,
        string $type = 'song_audio',
    ): Clip {
        $clip = Clip::create([
            'user_id' => $owner->id, 'title' => $title, 'slug' => Str::slug($title), 'lyrics_input' => 'sample lyrics',
            'language' => $language, 'status' => 'ready', 'visibility' => $visibility, 'moderation_status' => 'active',
        ]);
        $clip->forceFill(['allow_shrang_feature' => $allow])->save();
        foreach ($reel ? [$type, 'reel_video', 'cover_image'] : [$type, 'cover_image'] as $mediaType) {
            $disk = config($visibility === 'public' ? 'media.public_disk' : 'media.private_disk');
            $key = $clip->id.'/'.$mediaType;
            Storage::disk($disk)->put($key, 'synthetic media');
            $clip->mediaAssets()->create([
                'user_id' => $owner->id, 'type' => $mediaType, 'storage_disk' => $disk, 'storage_key' => $key,
                'is_primary' => true, 'lifecycle_status' => 'ready', 'duration_seconds' => 30,
            ]);
        }

        return $clip;
    }
}
