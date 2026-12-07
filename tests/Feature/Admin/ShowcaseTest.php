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
        config(['app.key' => 'base64:'.base64_encode(str_repeat('s', 32)), 'analytics.posthog_token' => null]);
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
            ->assertSeeText('Made by Shrang (2)')->assertSeeText('Users who allowed (2)')
            ->assertSeeText('Shrang example')->assertDontSeeText('Allowed example')
            ->assertSeeText('Private Shrang example')->assertDontSeeText('Never listed')->assertDontSeeText('Background only')
            ->assertSee('aria-current="page"', false)
            ->assertDontSeeText('Preview feature-permission emails');
        $this->get('/admin/discover?source=users&language=ur&search=sample+lyrics')->assertOk()
            ->assertSeeText('Allowed example')->assertSeeText('Example Creator')->assertDontSeeText('Never listed')
            ->assertSeeText('Private user song')->assertDontSeeText('Hidden user song');
        $this->get('/admin/discover?tab=homepage&source=users')->assertOk()
            ->assertSeeText('Allowed example')->assertDontSeeText('Never listed');
        $this->get('/admin/discover?source=users&language=en')->assertOk()->assertDontSeeText('Allowed example');
        $preview = fn (Clip $clip) => route('admin.discover.preview', $clip->mediaAssets()->first());
        $result = $this->get($preview($shrang))->assertOk();
        $this->assertStringContainsString('no-store', $result->headers->get('Cache-Control'));
        $this->get($preview($unapproved))->assertNotFound();
        $this->get($preview($private))->assertOk();
        $this->get($preview($hidden))->assertNotFound();
        $this->postJson(route('admin.discover.feature', $private))->assertOk();
        $this->postJson(route('admin.discover.feature', $unapproved))->assertUnprocessable();
        $this->postJson(route('admin.discover.feature', $privateUser))->assertOk();

        $this->actingAs($owner)->get('/admin/discover')->assertForbidden();
        $this->get($preview($private))->assertForbidden();
        $this->postJson(route('admin.discover.feature', $private))->assertForbidden();
        $this->patchJson(route('admin.discover.reorder'), ['order' => [$private->id]])->assertForbidden();
        $this->postJson(route('admin.discover.homepage'), ['scope' => 'world', 'hero' => $private->id])->assertForbidden();
    }

    public function test_public_placements_autosave_order_and_hide_songs_that_become_private(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true]);
        $shrang = $this->song($admin, 'Public Shrang example');
        $public = $this->song($owner, 'Approved public example', 'public', 'en', true);
        $this->actingAs($admin)->postJson(route('admin.discover.feature', $shrang))
            ->assertOk()->assertJsonPath('message', 'Saved');
        $this->postJson(route('admin.discover.feature', $public))->assertOk();
        $this->postJson(route('admin.discover.feature', $shrang))->assertOk();
        $this->assertDatabaseCount('clip_features', 2);
        $shrang->feature()->update(['is_pinned' => true]);

        $this->patchJson(route('admin.discover.reorder'), ['order' => [$public->id, $shrang->id]])
            ->assertOk()->assertJsonPath('message', 'Saved');
        $this->get('/discover')->assertSeeInOrder(['Approved public example', 'Public Shrang example']);
        $this->assertTrue($shrang->feature()->firstOrFail()->is_pinned);
        $this->patchJson(route('admin.discover.reorder'), ['order' => [$shrang->id]])->assertUnprocessable();
        $this->deleteJson(route('admin.discover.unfeature', $public))->assertOk()->assertJsonPath('message', 'Saved');
        $this->get('/discover')->assertDontSeeText('Approved public example');
        $this->assertSame('public', $public->fresh()->visibility);
        $shrang->update(['visibility' => 'private']);
        $this->get('/discover')->assertDontSeeText($shrang->title);
        $screen = $this->get('/admin/discover')->assertSeeText($shrang->title);
        $this->assertNotContains($shrang->id, $screen->viewData('featured')->pluck('clip_id')->all());
    }

    public function test_private_team_and_permitted_user_songs_are_listed_and_published_only_on_placement(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $superAdmin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        // Production currently stores super-admins as admin. Also exercise the explicit role alias.
        DB::statement('PRAGMA ignore_check_constraints = ON');
        $superAdmin->forceFill(['role' => 'super_admin'])->save();
        DB::statement('PRAGMA ignore_check_constraints = OFF');
        $owner = User::factory()->create(['is_active' => true, 'name' => 'Example Creator']);
        $team = $this->song($superAdmin, 'Team wave example', 'private', 'ps');
        $team->update(['lyrics_input' => 'دا د سِيند څپۍ چې مُستې مستې غورځې']);
        $discover = $this->song($owner, 'Permission on for Discover', 'private', 'ps', true);
        $homepage = $this->song($owner, 'Permission on for homepage', 'private', 'ps', true, reel: true);
        $unapproved = $this->song($owner, 'Permission off', 'private', 'ps');

        $this->actingAs($admin)->get('/admin/discover?'.http_build_query(['search' => 'دا د سیند خپې چې مستې مستې غورځې']))
            ->assertOk()->assertSeeText('Made by Shrang (1)')->assertSeeText($team->title);
        $this->get('/admin/discover?source=users')->assertSeeText($discover->title)->assertSeeText($homepage->title)
            ->assertDontSeeText($unapproved->title);
        $this->get('/admin/discover?tab=homepage&homepage=ps&source=users')
            ->assertSeeText($homepage->title)->assertDontSeeText($unapproved->title);
        $this->get('/discover')->assertDontSeeText($team->title)->assertDontSeeText($discover->title);

        $this->postJson(route('admin.discover.feature', $team))->assertOk();
        $this->postJson(route('admin.discover.feature', $discover))->assertOk();
        $this->postJson(route('admin.discover.homepage'), [
            'scope' => 'world', 'hero' => $homepage->id, 'publish' => null,
        ])->assertUnprocessable();
        $this->assertSame('private', $homepage->fresh()->visibility);
        $this->postJson(route('admin.discover.homepage'), [
            'scope' => 'world', 'hero' => $homepage->id, 'publish' => $homepage->id,
        ])->assertOk();

        foreach ([$team, $discover, $homepage] as $clip) {
            $this->assertSame('public', $clip->fresh()->visibility);
            foreach ($clip->mediaAssets()->get() as $asset) {
                Storage::disk(config('media.public_disk'))->assertExists($asset->storage_key);
                Storage::disk(config('media.private_disk'))->assertMissing($asset->storage_key);
            }
        }

        $this->get('/discover')->assertSeeText($team->title)->assertSeeText($discover->title);
        $this->assertSame($homepage->id, app(HomepageContent::class)->forPage('world')['heroClip']->id);
        $this->postJson(route('admin.discover.feature', $unapproved))->assertUnprocessable();
        $this->postJson(route('admin.discover.homepage'), ['scope' => 'world', 'songs' => [$unapproved->id]])
            ->assertUnprocessable();
        $this->assertSame('private', $unapproved->fresh()->visibility);
    }

    public function test_pashto_search_normalizes_both_title_and_lyrics(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $title = $this->song($admin, 'ي کِتابـ ۀ، یېۍ', 'private', 'ps');
        $lyrics = $this->song($admin, 'Lyrics result', 'private', 'ps');
        $lyrics->update(['lyrics_input' => 'ې كُتابـ ة، يیې']);
        $this->actingAs($admin)->get('/admin/discover?'.http_build_query(['search' => 'ۍ کتاب ه، ییی']))
            ->assertOk()->assertSeeText($title->title)->assertSeeText($lyrics->title);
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

        $this->actingAs($admin)->postJson(route('admin.discover.feature', $approved))->assertOk();
        $this->postJson(route('admin.discover.feature', $fallback))->assertOk();
        $this->postJson(route('admin.discover.homepage'), [
            'scope' => 'world', 'hero' => $approved->id, 'songs' => [null, $other->id, $approved->id],
        ])->assertOk()->assertJsonPath('message', 'Saved');
        $homepage = app(HomepageContent::class);
        $this->assertSame([null, $other->id, $approved->id], $homepage->selection('world')['songs']);
        $this->assertSame($approved->id, $homepage->forPage('world')['heroClip']->id);
        $this->get('/')->assertDontSeeText($bed->title);
        $this->assertSame([$fallback->id, $other->id, $approved->id], $homepage->forPage('world')['featured']->modelKeys());

        $this->postJson(route('admin.discover.homepage'), ['scope' => 'ur', 'songs' => [$other->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('songs');
        $this->postJson(route('admin.discover.homepage'), ['scope' => 'ur', 'songs' => [$approved->id]])->assertOk();
        app(AdminSettingsService::class)->set(LegalSettings::LIVE, '1');
        $this->actingAs($owner)->patch(route('studio.feature-permission', $approved), ['allow_shrang_feature' => 0])
            ->assertRedirect();
        $this->get('/discover')->assertDontSeeText($approved->title);
        $this->get('/')->assertDontSeeText($approved->title);
        $this->assertSame($fallback->id, $homepage->forPage('world')['heroClip']->id);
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
        foreach ($reel ? [$type, 'reel_video'] : [$type] as $mediaType) {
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
