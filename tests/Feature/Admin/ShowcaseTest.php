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
        $owner = User::factory()->create(['is_test' => true, 'is_active' => true, 'name' => 'Example Creator']);
        $shrang = $this->song($admin, 'Shrang example', 'public', 'ur');
        $this->song($owner, 'Allowed example', 'public', 'ur');
        $private = $this->song($admin, 'Private Shrang example', 'private', 'ur');
        $hidden = $this->song($owner, 'Hidden user song', 'public', 'ur');
        $hidden->update(['moderation_status' => 'hidden']);
        $unapproved = $this->song(User::factory()->create(), 'Never listed', 'public', 'ur');
        $privateUser = $this->song($owner, 'Private user song', 'private', 'ur');
        $this->song($admin, 'Background only', type: 'bed_audio');
        ClipFeature::create(['clip_id' => $unapproved->id, 'featured_by' => $admin->id]);

        $this->actingAs($admin)->get('/admin/discover?homepage=ur')->assertOk()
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

    public function test_discover_requires_publication_but_not_a_cover_and_orders_by_creation_even_with_old_pins(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['is_test' => true, 'is_active' => true]);
        $old = $this->song($admin, 'Old pinned song');
        $old->forceFill(['created_at' => now()->subDay()])->save();
        ClipFeature::create(['clip_id' => $old->id, 'featured_by' => $admin->id, 'is_pinned' => true]);
        $new = $this->song($owner, 'New approved song');
        $this->get('/discover')->assertDontSeeText($new->title);
        app(HomepageContent::class)->save('en', null, [$new->id], $admin->id);
        $missing = $this->song($admin, 'Eligible song without a cover');
        $missing->forceFill(['created_at' => now()->subHour()])->save();
        $missing->mediaAssets()->where('type', 'cover_image')->update(['is_primary' => false]);
        $this->song($owner, 'No permission');
        $this->song($admin, 'Private example', 'private');
        $this->assertSame([$new->id, $missing->id, $old->id], $this->get('/discover')->assertOk()->viewData('clips')->pluck('id')->all());
        $this->get('/player/'.$new->slug)->assertOk();
        $this->postJson('/discover/'.$new->slug.'/like')->assertOk();
        $new->update(['visibility' => 'private']);
        $this->get('/discover')->assertDontSeeText($new->title);
        $this->get('/player/'.$new->slug)->assertNotFound();
    }

    public function test_localized_automatic_lists_require_admin_approval_and_internal_owner(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['is_test' => true, 'is_active' => true]);
        $clip = $this->song($owner, 'Urdu example', language: 'ur');
        $home = app(HomepageContent::class);
        $local = fn () => app(\App\Services\DiscoverService::class)->getFeatured([], 'ur')->total();
        $this->assertSame(0, $local());
        $this->assertCount(0, $home->forPage('ur')['featured']);
        ClipFeature::create(['clip_id' => $clip->id, 'featured_by' => $admin->id]);
        $this->assertSame(1, $local());
        $clip->user->forceFill(['is_test' => false])->save();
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
        $this->assertSame($initial['songs'], $home->forPage('en')['featured']->take(2)->modelKeys());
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
        $this->assertNull($home->forPage('en')['heroClip']);
    }

    public function test_pashto_search_normalizes_both_title_and_lyrics(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $title = $this->song($admin, 'ي کِتابـ ۀ، یېۍ', 'public', 'ps');
        $lyrics = $this->song($admin, 'Lyrics result', 'public', 'ps');
        $lyrics->update(['lyrics_input' => 'ې كُتابـ ة، يیې']);
        $this->actingAs($admin)->getJson('/admin/discover?'.http_build_query(['homepage' => 'ps', 'search' => 'ۍ کتاب ه، ییی']))
            ->assertOk()->assertJsonCount(2, 'ids')->assertJsonFragment([$title->id])->assertJsonFragment([$lyrics->id]);
    }

    public function test_homepage_slots_fall_back_after_owner_reclassification_privacy_or_deletion(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['is_test' => true, 'is_active' => true]);
        $fallback = $this->song($admin, 'Newest Discover song', 'public', 'en', reel: true);
        $approved = $this->song($owner, 'Approved example with reel', 'public', 'en', reel: true);
        $other = $this->song($admin, 'Another example', 'public', 'en', reel: true);
        $bed = $this->song($admin, 'Background music example', reel: true, type: 'bed_audio');
        ClipFeature::create(['clip_id' => $bed->id, 'featured_by' => $admin->id, 'is_pinned' => true]);

        $this->actingAs($admin);
        $this->postJson(route('admin.discover.homepage'), [
            'scope' => 'en', 'hero' => $approved->id, 'songs' => [$fallback->id, $other->id, $approved->id],
        ])->assertOk();
        $homepage = app(HomepageContent::class);
        $this->assertSame([$fallback->id, $other->id, $approved->id], $homepage->selection('en')['songs']);
        $this->assertNull($homepage->forPage('en')['heroClip']);
        $this->get('/')->assertDontSeeText($bed->title);
        $this->assertSame([$fallback->id, $other->id, $approved->id], $homepage->forPage('en')['featured']->modelKeys());

        $this->postJson(route('admin.discover.homepage'), ['scope' => 'ur', 'songs' => [$other->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('songs');

        app(AdminSettingsService::class)->set(LegalSettings::LIVE, '1');
        $owner->forceFill(['is_test' => false])->save();
        $this->get('/discover')->assertDontSeeText($approved->title);
        $this->get('/')->assertDontSeeText($approved->title);
        $this->assertNull($homepage->forPage('en')['heroClip']);
        $this->assertSame([$fallback->id, $other->id], $homepage->forPage('en')['featured']->modelKeys());

        $other->update(['visibility' => 'private']);
        $this->get('/')->assertDontSeeText($other->title);
        $fallback->delete();
        $this->get('/')->assertDontSeeText($fallback->title);
        $this->get('/discover')->assertDontSeeText($fallback->title);
    }

    public function test_versions_resolve_before_fill_and_wrong_language_snapshot_is_preserved(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $first = $this->song($admin, 'First');
        $first->forceFill(['created_at' => now()->subWeek()])->save();
        $copy = $this->song($admin, 'Renamed');
        $copy->forceFill(['lyrics_input' => " sample  lyrics First ", 'created_at' => now()->subDay()])->save();
        $new = $this->song($admin, 'New');
        $new->update(['title' => 'Renamed']);
        $new->mediaAssets()->where('type', 'cover_image')->update(['is_primary' => false]);
        $foreign = $this->song($admin, 'Foreign', language: 'ar');
        $other = $this->song(User::factory()->create(['role' => 'admin']), 'Different');
        $other->update(['title' => 'First']);
        $ids = [$foreign->id, $first->id, $new->id];
        \App\Models\AdminSetting::create(['key' => 'homepage_start_en', 'value' => json_encode(['hero' => $foreign->id, 'songs' => $ids]),
            'group' => 'discover', 'label' => 'Starting songs', 'cast' => 'json']);
        $home = app(HomepageContent::class);
        $page = $home->forPage('en');
        self::assertSame([$copy->id, $other->id], $page['featured']->modelKeys());
        self::assertNull($page['heroClip']);
        $picker = $this->actingAs($admin)->get('/admin/discover')->assertOk();
        self::assertSame([$other->id, $copy->id], $picker->viewData('songs')->modelKeys());
        self::assertSame([$copy->id], $picker->viewData('current'));
        $this->getJson('/admin/discover?search=sample')->assertExactJson(['ids' => [$other->id, $copy->id]]);
        self::assertSame($ids, $home->selection('en')['songs']);
    }

    public function test_repeated_refrains_and_pashto_pronunciation_variants_keep_the_newest_covered_take(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $original = $this->song($admin, 'Original', language: 'ps');
        $original->forceFill(['lyrics_input' => "Intro\nOne\nTwo\nThree\nFour\nIntro\nOne", 'created_at' => now()->subDay()])->save();
        $take = $this->song($admin, 'New take', language: 'ps');
        $take->update(['lyrics_input' => "Intro!\nOne\nTwo\nThree\nFour\nIntro\nOne\nTwo"]);
        $marked = $this->song($admin, 'Marked', language: 'ps');
        $marked->update(['title' => 'کِتاب']);
        $plain = $this->song($admin, 'Plain', language: 'ps');
        $plain->forceFill(['title' => 'کتاب', 'created_at' => now()->subDay()])->save();
        $home = app(HomepageContent::class);
        $home->save('ps', null, [$original->id, $plain->id], $admin->id);
        self::assertSame([$take->id, $marked->id], $home->forPage('ps')['featured']->modelKeys());
    }

    public function test_foreign_placement_alone_cannot_approve_a_member_song_for_automatic_fill(): void
    {
        $member = User::factory()->create(['role' => 'user']);
        $arabic = $this->song($member, 'Member song', language: 'ar');
        \App\Models\AdminSetting::create(['key' => 'homepage_featured_en', 'cast' => 'json',
            'group' => 'discover', 'label' => 'Legacy English picks',
            'value' => json_encode(['ordered' => true, 'songs' => [$arabic->id]])]);
        $home = app(HomepageContent::class);
        self::assertSame([$arabic->id], $home->selection('en')['songs']);
        self::assertCount(0, $home->forPage('en')['featured']);
        self::assertCount(0, $home->forPage('ar')['featured']);
    }

    private function song(
        User $owner,
        string $title,
        string $visibility = 'public',
        string $language = 'en',
        bool $reel = false,
        string $type = 'song_audio',
    ): Clip {
        $clip = Clip::create([
            'user_id' => $owner->id, 'title' => $title, 'slug' => Str::slug($title), 'lyrics_input' => 'sample lyrics '.$title,
            'language' => $language, 'status' => 'ready', 'visibility' => $visibility, 'moderation_status' => 'active',
        ]);
        if ($type === 'song_audio') {
            $clip->update(['lyrics_public' => true]);
            $clip->generationJobs()->create(['user_id' => $owner->id,
                'job_class' => \App\Jobs\GenerateSongJob::class, 'status' => 'done']);
        }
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
