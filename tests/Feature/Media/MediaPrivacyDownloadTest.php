<?php

namespace Tests\Feature\Media;

use App\Models\Clip;
use App\Models\MediaAsset;
use App\Models\User;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class MediaPrivacyDownloadTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rebuildIsolatedMediaSchema();
        \Illuminate\Support\Facades\Schema::create('credit_reservations', function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->uuid('id')->primary(); $table->uuid('user_id'); $table->integer('amount'); $table->string('status'); $table->timestamp('expires_at')->nullable();
        });
    }

    public function test_authenticated_non_owner_cannot_get_private_asset_download_url(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $clip = $this->createClip($owner, 'private', true, 'private-non-owner');
        $asset = $this->createAsset($clip, 'song_audio', '/storage/audio/private-non-owner.mp3');

        $response = $this->actingAs($otherUser)->getJson(route('api.download', $asset));

        $response->assertForbidden();
        $response->assertJsonMissingPath('url');
    }

    public function test_guest_cannot_get_private_asset_download_url(): void
    {
        $owner = User::factory()->create();
        $clip = $this->createClip($owner, 'private', true, 'private-guest');
        $asset = $this->createAsset($clip, 'song_audio', '/storage/audio/private-guest.mp3');

        $response = $this->getJson(route('api.download', $asset));

        $response->assertUnauthorized();
        $response->assertJsonMissingPath('url');
    }

    public function test_public_asset_with_downloads_disabled_is_not_returned_by_authenticated_api(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $clip = $this->createClip($owner, 'public', false, 'public-download-disabled');
        $asset = $this->createAsset($clip, 'song_audio', '/storage/audio/public-disabled.mp3');

        $response = $this->actingAs($otherUser)->getJson(route('api.download', $asset));

        $response->assertForbidden();
        $response->assertJsonMissingPath('url');
    }

    public function test_public_player_hides_download_links_when_downloads_are_disabled(): void
    {
        $owner = User::factory()->create();
        $clip = $this->createClip($owner, 'public', false, 'player-download-disabled');
        $this->createAsset($clip, 'song_audio', '/storage/audio/player-disabled.mp3');
        $this->createAsset($clip, 'reel_video', '/storage/reels/player-disabled.mp4');

        $response = $this->get(route('player.show', $clip->slug));

        $response->assertOk();
        $this->assertFalse(str_contains($response->getContent(), 'Download MP3'));
        $this->assertFalse(str_contains($response->getContent(), 'Download reel'));
    }

    public function test_non_owner_cannot_receive_private_asset_urls_from_clip_status_api(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $clip = $this->createClip($owner, 'private', true, 'private-status-non-owner');
        $this->createAsset($clip, 'cover_image', '/storage/covers/private-status.png');
        $this->createAsset($clip, 'reel_video', '/storage/reels/private-status.mp4');

        $response = $this->actingAs($otherUser)->getJson(route('api.clips.status', $clip));

        $response->assertForbidden();
        $response->assertJsonMissingPath('cover_url');
        $response->assertJsonMissingPath('reel_url');
    }

    public function test_owner_status_returns_canonical_authorized_delivery_urls(): void
    {
        $owner = User::factory()->create();
        $clip = $this->createClip($owner, 'private', true, 'private-owner-status');
        $coverUrl = '/storage/covers/private-owner-status.png';
        $reelUrl = '/storage/reels/private-owner-status.mp4';
        $cover = $this->createAsset($clip, 'cover_image', $coverUrl);
        $reel = $this->createAsset($clip, 'reel_video', $reelUrl);

        $response = $this->actingAs($owner)->getJson(route('api.clips.status', $clip));

        $response->assertOk();
        $response->assertJsonPath('cover_url', route('media.delivery', ['path' => $cover->storage_key]));
        $response->assertJsonPath('reel_url', route('media.delivery', ['path' => $reel->storage_key]));
    }

    private function createClip(
        User $owner,
        string $visibility,
        bool $allowDownload,
        string $slug,
    ): Clip {
        $clip = Clip::create([
            'user_id' => $owner->id,
            'title' => 'Synthetic test clip',
            'status' => 'ready',
            'visibility' => $visibility,
            'slug' => $slug,
            'allow_download' => $allowDownload,
        ]);
        if ($visibility === 'public') {
            $this->placeOnDiscover($clip);
        }

        return $clip;
    }

    private function createAsset(Clip $clip, string $type, string $url): MediaAsset
    {
        $segments = explode('/', trim($url, '/'));
        $prefix = $segments[1] ?? 'synthetic';

        return MediaAsset::create([
            'clip_id' => $clip->id,
            'user_id' => $clip->user_id,
            'type' => $type,
            'storage_disk' => 'public',
            'storage_key' => $prefix.'/synthetic-test-asset',
            'cdn_url' => $url,
            'mime_type' => $type === 'reel_video' ? 'video/mp4' : 'audio/mpeg',
            'file_size_bytes' => 1024,
            'is_primary' => true,
            'is_temp' => false,
            'lifecycle_status' => 'ready',
        ]);
    }
}
