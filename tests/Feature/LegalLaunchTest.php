<?php

namespace Tests\Feature;

use App\Models\Clip;
use App\Models\ClipFeature;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\LegalSettings;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class LegalLaunchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
        Http::preventStrayRequests();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
    }

    public function test_legal_pages_and_create_require_only_the_current_version_when_live(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $this->get('/terms')->assertOk()->assertSee('May 2026');
        $this->get('/privacy')->assertOk()->assertSee('May 2026');
        $this->actingAs($user)->get('/create')->assertOk()->assertDontSee('name="accept_legal"', false)
            ->assertDontSee(__('ui.legal.note'));
        $this->postJson('/create/song')->assertUnprocessable()->assertJsonMissingPath('errors.accept_legal');

        $settings = app(AdminSettingsService::class);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]))->post(route('admin.settings.update'), [
            'key' => LegalSettings::LIVE, 'value' => '1',
        ])->assertRedirect(route('admin.settings.index'));
        $this->actingAs($user);
        $this->get('/terms')->assertOk()->assertSeeInOrder(['December 7, 2026', '1. Who can use Shrang', 'Your Studio page is private.', '13. Contact']);
        $this->get('/privacy')->assertOk()->assertSeeInOrder(['December 2026', '1. What we collect', '9. Changes']);
        $this->get('/create')->assertOk()->assertDontSee('name="accept_legal"', false)
            ->assertSee('name="legal_version" value="2026-12"', false)
            ->assertSee('By pressing Create, you agree to our');
        \App\Models\AdminSetting::create([
            'key' => AdminSettingsService::CREATE_V2_KEY, 'value' => '1', 'cast' => 'bool', 'label' => 'Create V2',
        ]);
        $settings->flush(AdminSettingsService::CREATE_V2_KEY);
        $v2 = $this->get('/create')->assertOk()->getContent();
        $this->assertTrue(str_contains($v2, 'id="create-v2-song-submit"'), 'V2 submit');
        $this->assertStringNotContainsString('name="accept_legal"', $v2);
        $this->assertSame(2, substr_count($v2, 'data-legal-acceptance'));
        $this->assertSame(2, substr_count($v2, 'name="legal_version"'));
        $this->assertTrue(str_contains($v2, __('ui.legal.note')), 'V2 note');

        $clip = $this->clip($user, 'private');
        foreach (['/create/song', '/create/bed', route('studio.audio.regenerate', $clip)] as $url) {
            $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('accept_legal');
        }
        $this->assertNull($user->fresh()->terms_accepted_at);
        $this->postJson('/create/song', ['legal_version' => 'old'])
            ->assertUnprocessable()->assertJsonValidationErrors('accept_legal');
        $this->postJson('/create/song', ['legal_version' => '2026-12'])
            ->assertUnprocessable()->assertJsonMissingPath('errors.accept_legal');
        $this->assertSame('2026-12', $user->fresh()->terms_version_accepted);
        $accepted = $user->fresh()->terms_accepted_at;
        $this->assertNotNull($accepted);
        $this->travel(1)->minute();
        $this->actingAs($user->fresh())->postJson('/create/song')
            ->assertUnprocessable()->assertJsonMissingPath('errors.accept_legal');
        $this->assertSame($accepted, $user->fresh()->terms_accepted_at);
        $this->actingAs($user->fresh())->get('/create')->assertOk()->assertDontSee('name="accept_legal"', false)->assertSee(__('ui.legal.note'));

        $settings->set(LegalSettings::VERSION, '2027-01');
        $this->get('/create')->assertOk()->assertSee('name="legal_version" value="2027-01"', false);
        $this->postJson('/create/song', ['legal_version' => '2026-12'])
            ->assertUnprocessable()->assertJsonValidationErrors('accept_legal');
        $this->assertSame($accepted, $user->fresh()->terms_accepted_at);
        $this->postJson('/create/bed', ['legal_version' => '2027-01'])
            ->assertUnprocessable()->assertJsonMissingPath('errors.accept_legal');
        $this->assertSame('2027-01', $user->fresh()->terms_version_accepted);
        $this->assertNotSame($accepted, $user->fresh()->terms_accepted_at);
    }

    public function test_create_notice_links_to_current_interface_terms_before_both_actions(): void
    {
        $settings = app(AdminSettingsService::class);
        $settings->set(LegalSettings::LIVE, 1);
        \App\Models\AdminSetting::create(['key' => AdminSettingsService::CREATE_V2_KEY, 'value' => '1', 'cast' => 'bool', 'label' => 'Create V2']);
        $user = User::factory()->create(['is_active' => true, 'role' => 'user']);
        foreach (array_keys(config('interface.locales')) as $locale) {
            if ($locale !== 'en') {
                app(\App\Services\LanguageService::class)->setInterfaceEnabled($locale, true);
            }
            $user->forceFill(['preferred_language' => $locale])->save();
            $page = $this->actingAs($user)->get('/create')->assertOk();
            $dom = new \DOMDocument();
            @$dom->loadHTML($page->getContent());
            $xpath = new \DOMXPath($dom);
            $links = $xpath->query('//*[@data-legal-acceptance]/a[@target="_blank" and @rel="noopener"]');
            $this->assertSame(2, $links->length, $locale);
            foreach ($links as $link) {
                $this->assertSame(($locale === 'en' ? '' : '/'.$locale).'/terms', parse_url($link->getAttribute('href'), PHP_URL_PATH));
                $this->assertSame(__('pages.legal.terms_link', [], $locale), $link->textContent);
            }
            $this->assertSame(2, $xpath->query('//*[@data-legal-acceptance]/following-sibling::*[1][self::button and @type="submit" and not(@disabled)]')->length);
            $this->assertNull($user->fresh()->terms_accepted_at);
        }
    }

    public function test_permissions_gate_new_publishing_and_feature_placements(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true]);
        $private = $this->clip($owner, 'private');
        $public = $this->clip($owner, 'public');
        $existing = $this->clip($owner, 'public');

        $existing->forceFill(['allow_shrang_feature' => true])->save();
        $existing->mediaAssets()->create([
            'user_id' => $owner->id, 'type' => 'song_audio', 'storage_disk' => 'public', 'storage_key' => 'fixtures/existing.mp3',
            'is_primary' => true, 'lifecycle_status' => 'ready',
        ]);
        $this->actingAs($admin)->post(route('admin.discover.feature', $existing))->assertRedirect();
        $this->assertDatabaseHas('clip_features', ['clip_id' => $existing->id]);
        app(AdminSettingsService::class)->set(LegalSettings::LIVE, '1');

        $this->from(route('admin.discover.index'))->post(route('admin.discover.feature', $public))
            ->assertSessionHas('error', __('showcase.unavailable'));
        $this->post(route('admin.clips.publish', $private))->assertUnprocessable();
        $this->patch(route('studio.feature-permission', $public), ['allow_shrang_feature' => 1])->assertForbidden();
        $this->assertSame('private', $private->fresh()->visibility);
        $this->assertSame('public', $existing->fresh()->visibility);
        $this->assertTrue(ClipFeature::where('clip_id', $existing->id)->exists());
        $this->assertFalse(ClipFeature::where('clip_id', $public->id)->exists());

        $public->mediaAssets()->create([
            'user_id' => $owner->id, 'type' => 'song_audio', 'storage_disk' => 'public', 'storage_key' => 'fixtures/song.mp3',
            'is_primary' => true, 'lifecycle_status' => 'ready',
        ]);
        $save = route('admin.discover.homepage');
        $this->postJson($save, ['scope' => 'en', 'songs' => [$public->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('songs');

        $this->actingAs($owner)->patch(route('studio.feature-permission', $public), ['allow_shrang_feature' => 1])
            ->assertRedirect();
        $this->actingAs($admin)->post(route('admin.discover.feature', $public))->assertRedirect();
        $this->assertDatabaseHas('clip_features', ['clip_id' => $public->id]);
        $this->post($save, ['scope' => 'en', 'songs' => [$public->id]])->assertRedirect();
        $this->assertSame([$public->id], app(\App\Services\HomepageContent::class)->selection('en')['songs']);
    }

    private function clip(User $user, string $visibility): Clip
    {
        return Clip::create([
            'user_id' => $user->id, 'title' => 'Test clip', 'slug' => (string) \Illuminate\Support\Str::uuid(), 'language' => 'en',
            'status' => 'ready', 'visibility' => $visibility, 'moderation_status' => 'active',
        ]);
    }
}
