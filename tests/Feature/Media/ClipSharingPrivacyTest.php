<?php

namespace Tests\Feature\Media;

use App\Actions\CreateClipAction;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\ClipFeature;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\ClipShareService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

final class ClipSharingPrivacyTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->rebuildIsolatedMediaSchema();
        $this->useIsolatedMediaDisks();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('s', 32)), 'analytics.posthog_token' => null, 'logging.default' => 'null']);
        Http::preventStrayRequests();
        Bus::fake();
        Schema::table('generation_jobs', function (Blueprint $t): void {
            $t->string('ai_provider')->nullable(); $t->integer('credits_reserved')->default(0);
            $t->json('request_metadata')->nullable();
        });
        Schema::table('clip_features', fn (Blueprint $t) => $t->integer('sort_order')->default(0));
        Schema::create('credit_reservations', function (Blueprint $t): void {
            $t->uuid('id')->primary(); $t->uuid('user_id'); $t->uuid('generation_job_id')->unique();
            $t->integer('amount'); $t->string('status'); $t->timestamp('expires_at')->nullable();
            $t->timestamp('committed_at')->nullable(); $t->timestamp('released_at')->nullable(); $t->timestamps();
        });
        (require database_path('migrations/2026_05_24_133957_create_audit_logs_table.php'))->up();
        Schema::table('clips', fn (Blueprint $t) => $t->boolean('allow_shrang_feature')->default(false));
    }

    private function clip(string $visibility = 'private'): array
    {
        $owner = User::factory()->create(['is_active' => true, 'credit_balance' => 100]);
        $clip = Clip::create(['user_id' => $owner->id, 'title' => 'Synthetic share title', 'slug' => (string) Str::uuid(),
            'language' => 'en', 'status' => 'ready', 'visibility' => $visibility, 'moderation_status' => 'active']);
        return [$clip, $owner];
    }

    private function asset(Clip $clip, string $type = 'song_audio'): MediaAsset
    {
        $disk = $clip->visibility === 'public' ? 'public' : 'media_private';
        $key = 'audio/'.Str::uuid().'.mp3';
        Storage::disk($disk)->put($key, 'synthetic-media-content');
        return MediaAsset::create(['clip_id' => $clip->id, 'user_id' => $clip->user_id, 'type' => $type,
            'storage_disk' => $disk, 'storage_key' => $key, 'mime_type' => $type === 'cover_image' ? 'image/png' : 'audio/mpeg',
            'file_size_bytes' => 23, 'is_temp' => false, 'is_primary' => true, 'lifecycle_status' => 'ready']);
    }

    private function url(Clip $clip): string
    {
        return app(ClipShareService::class)->ownerUrl($clip);
    }

    public function test_tokens_are_lazy_random_unique_stable_and_owner_only(): void
    {
        [$clip, $owner] = $this->clip();
        $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk();
        self::assertNull($clip->fresh()->share_token);
        $response = $this->postJson(route('studio.share', $clip))->assertOk();
        $this->post(route('studio.share', $clip))->assertRedirect($response->json('url'));
        $token = $clip->fresh()->share_token;
        self::assertTrue(is_string($token) && preg_match('/\A[a-f0-9]{24}\z/', $token) === 1);
        self::assertFalse(str_contains($clip->id, $token));
        self::assertFalse(array_key_exists('share_token', $clip->fresh()->toArray()));
        self::assertTrue(str_ends_with($response->json('url'), '/s/'.$token));
        self::assertTrue($this->postJson(route('studio.share', $clip))->json('url') === $response->json('url'));
        [$other] = $this->clip();
        $this->url($other);
        self::assertTrue($token !== $other->fresh()->share_token);
        $this->actingAs($other->user)->postJson(route('studio.share', $clip))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->postJson(route('studio.share', $clip))->assertUnauthorized();
    }

    public function test_owner_can_stop_sharing_and_reissue_a_new_link(): void
    {
        [$clip, $owner] = $this->clip();
        $asset = $this->asset($clip);
        $clip->forceFill(['allow_shrang_feature' => true])->save();
        $oldUrl = $this->url($clip);
        $oldToken = $clip->fresh()->share_token;
        $oldMedia = route('media.shared', ['share_token' => $oldToken, 'asset' => $asset->id]);
        [, $other] = $this->clip();
        $this->actingAs($other)->delete(route('studio.share.stop', $clip))->assertForbidden();
        $this->actingAs($owner)->delete(route('studio.share.stop', $clip))
            ->assertRedirect(route('studio.show', $clip))->assertSessionHas('success', 'Sharing stopped.');
        self::assertNull($clip->fresh()->share_token);
        self::assertTrue((bool) $clip->fresh()->allow_shrang_feature);
        $this->app['auth']->forgetGuards();
        $this->get($oldUrl)->assertNotFound()->assertSee('This song is no longer shared')
            ->assertDontSee($clip->title)->assertHeader('X-Robots-Tag', 'noindex');
        $this->get($oldMedia)->assertNotFound();
        $newUrl = $this->url($clip);
        self::assertNotSame($oldUrl, $newUrl);
        $this->get($newUrl)->assertOk();
        $this->get($oldUrl)->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'clip.sharing.stopped', 'actor_id' => $owner->id, 'target_id' => $clip->id]);
    }

    public function test_stop_sharing_unpublishes_and_clears_featured_placements(): void
    {
        [$clip, $owner] = $this->clip();
        $oldShare = $this->url($clip);
        $clip->forceFill(['visibility' => 'public', 'allow_shrang_feature' => true, 'file_retention_exempt' => true])->save();
        $asset = $this->asset($clip);
        $publicUrl = route('player.show', $clip->slug);
        ClipFeature::create(['clip_id' => $clip->id, 'featured_by' => $owner->id]);
        $key = 'homepage_featured_world';
        \App\Models\AdminSetting::create(['key' => $key, 'cast' => 'json', 'value' => json_encode([
            'hero' => $clip->id, 'songs' => [$clip->id, 'other-song'],
        ])]);
        $homepage = app(\App\Services\HomepageContent::class);
        self::assertSame($clip->id, $homepage->selection('world')['hero']);

        $this->actingAs($owner)->delete(route('studio.share.stop', $clip))->assertRedirect();
        $clip->refresh();
        self::assertSame('private', $clip->visibility);
        self::assertTrue((bool) $clip->allow_shrang_feature);
        self::assertFalse($clip->file_retention_exempt);
        self::assertNotNull($clip->file_retention_reset_at);
        self::assertSame('media_private', $asset->fresh()->storage_disk);
        Storage::disk('public')->assertMissing($asset->storage_key);
        Storage::disk('media_private')->assertExists($asset->storage_key);
        $this->assertDatabaseMissing('clip_features', ['clip_id' => $clip->id]);
        self::assertSame(['hero' => null, 'songs' => ['other-song']], $homepage->selection('world'));
        $this->get($publicUrl)->assertNotFound()->assertSee('This song is no longer shared');
        $this->get($oldShare)->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'clip.sharing.stopped', 'target_id' => $clip->id]);
    }

    public function test_guest_share_page_and_media_keep_og_and_privacy_headers(): void
    {
        [$clip] = $this->clip(); $audio = $this->asset($clip); $cover = $this->asset($clip, 'cover_image');
        $url = $this->url($clip);
        $response = $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->assertHeader('Referrer-Policy', 'no-referrer');
        self::assertTrue(str_contains($response->headers->get('Cache-Control'), 'no-store'));
        self::assertTrue(str_contains($response->getContent(), 'property="og:title"'));
        self::assertTrue(str_contains($response->getContent(), 'property="og:image"'));
        self::assertFalse(str_contains($response->getContent(), 'shrang-analytics-user'));
        $token = $clip->fresh()->share_token;
        $media = route('media.shared', ['share_token' => $token, 'asset' => $audio->id]);
        $this->get($media)->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        $this->get($media, ['Range' => 'bytes=0-8'])->assertStatus(206);
        $this->get(route('media.shared', ['share_token' => $token, 'asset' => $cover->id]))->assertOk();
        $this->get(route('media.delivery', ['path' => $audio->storage_key]))->assertNotFound();
        $this->get(route('media.delivery', ['path' => $audio->storage_key, 'share_token' => $token]))->assertNotFound();
        $this->get(route('player.show', $clip->slug))->assertNotFound();
        $this->get('/s/'.str_repeat('0', 24))->assertNotFound();
        $this->get('/s/not-a-token')->assertNotFound();
        [$other] = $this->clip(); $otherAsset = $this->asset($other);
        $this->get(route('media.shared', ['share_token' => $token, 'asset' => $otherAsset->id]))->assertNotFound();
    }

    public function test_share_checks_download_moderation_status_lifecycle_and_owner_activity(): void
    {
        [$clip, $owner] = $this->clip(); $asset = $this->asset($clip); $url = $this->url($clip);
        $media = route('media.shared', ['share_token' => $clip->fresh()->share_token, 'asset' => $asset->id]);
        $this->get($media.'?download=1')->assertOk();
        $clip->update(['allow_download' => false]);
        $this->get($media.'?download=1')->assertForbidden(); $this->get($media)->assertOk();
        $asset->update(['lifecycle_status' => 'retired']); $this->get($media)->assertNotFound();
        $asset->update(['lifecycle_status' => 'ready', 'is_temp' => true]); $this->get($media)->assertNotFound();
        $asset->update(['is_temp' => false]);
        $clip->update(['moderation_status' => 'hidden']); $this->get($url)->assertNotFound(); $this->get($media)->assertNotFound();
        $clip->update(['moderation_status' => 'active', 'status' => 'processing']); $this->get($url)->assertNotFound();
        $clip->update(['status' => 'ready']); $owner->update(['is_active' => false]);
        $this->get($url)->assertNotFound(); $this->get($media)->assertNotFound();
    }

    public function test_admin_only_publication_is_audited_and_unpublish_preserves_sharing(): void
    {
        [$clip, $owner] = $this->clip(); $asset = $this->asset($clip); $share = $this->url($clip);
        $this->actingAs($owner)->post(route('admin.clips.publish', $clip))->assertForbidden();
        $this->patch('/studio/'.$clip->id.'/visibility', ['visibility' => 'public'])->assertNotFound();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->post(route('admin.clips.publish', $clip))->assertRedirect();
        self::assertSame('public', $clip->fresh()->visibility); self::assertSame('public', $asset->fresh()->storage_disk);
        ClipFeature::create(['clip_id' => $clip->id, 'featured_by' => $admin->id]);
        self::assertSame(0, app(\App\Services\DiscoverService::class)->getFeatured()->total());
        $clip->forceFill(['allow_shrang_feature' => true])->save();
        self::assertSame(1, app(\App\Services\DiscoverService::class)->getFeatured()->total());
        self::assertTrue(str_contains($this->get(route('sitemap'))->getContent(), $clip->slug));
        $this->post(route('admin.clips.unpublish', $clip))->assertRedirect();
        self::assertSame('private', $clip->fresh()->visibility); self::assertSame('media_private', $asset->fresh()->storage_disk);
        self::assertSame(0, app(\App\Services\DiscoverService::class)->getFeatured()->total());
        self::assertFalse(str_contains($this->get(route('sitemap'))->getContent(), $clip->slug));
        $this->get($share)->assertOk();
        $this->get(route('media.shared', ['share_token' => $clip->fresh()->share_token, 'asset' => $asset->id]))->assertOk();
        self::assertSame(2, DB::table('audit_logs')->where('actor_id', $admin->id)->count());
        $clip->update(['moderation_status' => 'hidden']);
        $this->post(route('admin.clips.publish', $clip))->assertUnprocessable();
        self::assertSame('private', $clip->fresh()->visibility);
    }

    public function test_public_slug_urls_and_data_stay_unchanged_and_need_no_token(): void
    {
        [$clip, $owner] = $this->clip('public'); $this->asset($clip);
        $slug = $clip->slug;
        $response = $this->actingAs($owner)->postJson(route('studio.share', $clip))->assertOk();
        self::assertTrue($response->json('url') === route('player.show', $slug));
        self::assertNull($clip->fresh()->share_token);
        $this->get(route('player.show', $slug))->assertOk();
        self::assertSame($slug, $clip->fresh()->slug); self::assertSame('public', $clip->fresh()->visibility);
    }

    public function test_creation_ignores_forged_public_and_needs_no_legal_field(): void
    {
        $owner = User::factory()->create(['is_active' => true, 'credit_balance' => 100]);
        foreach (['song', 'bed'] as $kind) {
            $this->actingAs($owner)->post(route('create.'.$kind), ['submission_token' => (string) Str::uuid(),
                'lyrics' => 'Synthetic content', 'language' => 'en', 'visibility' => 'public'])->assertRedirect()->assertSessionHasNoErrors();
        }
        self::assertSame(2, Clip::where('user_id', $owner->id)->where('visibility', 'private')->count());
        self::assertSame(0, Clip::where('visibility', 'public')->count());
        $result = app(CreateClipAction::class)->execute(['user_id' => $owner->id, 'job_class' => GenerateSongJob::class, 'visibility' => 'public']);
        self::assertSame('private', $result['clip']->visibility);
    }

    public function test_forms_have_no_legal_or_visibility_controls_and_studio_get_is_read_only(): void
    {
        [$clip, $owner] = $this->clip();
        foreach (['user', 'admin'] as $role) {
            $owner->update(['role' => $role]);
            $response = $this->actingAs($owner)->get(route('create'))->assertOk();
            self::assertFalse(str_contains($response->getContent(), 'name="legal"'));
            self::assertFalse(str_contains($response->getContent(), 'name="visibility"'));
        }
        $response = $this->get(route('studio.show', $clip))->assertOk();
        self::assertFalse(str_contains($response->getContent(), 'name="visibility"'));
        self::assertTrue(str_contains($response->getContent(), 'studio-share-form'));
        if ($fixture = getenv('SHRANG_SHARING_BROWSER_FIXTURE')) {
            file_put_contents($fixture, $response->getContent());
            chmod($fixture, 0600);
        }
        self::assertNull($clip->fresh()->share_token);
    }

    public function test_ready_studio_public_and_shared_players_export_real_audio_playback_fixtures(): void
    {
        [$private,$owner] = $this->clip();
        $privateAudio = $this->asset($private);
        $audioPath = Storage::disk($privateAudio->storage_disk)->path($privateAudio->storage_key);
        (new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg', '-y', '-f', 'lavfi', '-i', 'sine=frequency=440:duration=6', '-codec:a', 'libmp3lame', $audioPath]))->mustRun();
        $studio = $this->actingAs($owner)->get(route('studio.show', $private))->assertOk();
        $studio->assertSee('id="studioAudio"', false)->assertSee('function updateBar()', false)->assertSee("playBtn.addEventListener('click'", false);
        $studio->assertDontSee('function pollCover()', false)->assertDontSee('function pollReel()', false);
        $this->withHeader('Range', 'bytes=0-')->get($privateAudio->delivery_url)->assertStatus(206)->assertHeader('Content-Type', 'audio/mpeg');
        $shareUrl = $this->url($private);
        auth()->logout();
        $share = $this->get($shareUrl)->assertOk()->assertSee('id="pubAudio"', false)->assertSee('function updateBar()', false);
        [$public] = $this->clip('public');
        $publicAudio = $this->asset($public);
        Storage::disk($publicAudio->storage_disk)->put($publicAudio->storage_key, file_get_contents($audioPath));
        $player = $this->get(route('player.show', $public->slug))->assertOk()->assertSee('id="pubAudio"', false);
        if ($dir = getenv('SHRANG_PLAYBACK_FIXTURE_DIR')) {
            if (!is_dir($dir)) mkdir($dir, 0700, true);
            foreach (['studio'=>$studio, 'public'=>$player, 'share'=>$share] as $kind=>$response) file_put_contents($dir.'/'.$kind.'.html', $response->getContent());
            file_put_contents($dir.'/audio.mp3', file_get_contents($audioPath));
        }
        Http::assertNothingSent();
    }

    public function test_additive_migration_preserves_existing_clips_without_backfill(): void
    {
        $migration = require base_path('database/migrations/2026_11_29_060000_add_share_token_to_clips.php');
        $migration->down();
        [$clip] = $this->clip('public'); $slug = $clip->slug;
        $migration->up();
        self::assertNull($clip->fresh()->share_token);
        self::assertSame($slug, $clip->fresh()->slug); self::assertSame('public', $clip->fresh()->visibility);
        self::assertTrue(collect(Schema::getIndexes('clips'))->contains(fn ($i) => $i['unique'] && $i['columns'] === ['share_token']));
        [$another] = $this->clip();
        self::assertNull($another->fresh()->share_token);
    }
}
