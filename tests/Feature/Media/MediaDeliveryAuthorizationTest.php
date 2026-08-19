<?php

namespace Tests\Feature\Media;

use App\Models\Clip;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class MediaDeliveryAuthorizationTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rebuildIsolatedMediaSchema();
        Storage::fake('public');
    }

    public function test_guest_cannot_access_private_media_through_legacy_storage_path(): void
    {
        [$asset] = $this->createMedia('private', 'ready', 'audio/private-guest.mp3');

        $this->get($this->deliveryPath($asset))->assertNotFound();
    }

    public function test_non_owner_cannot_access_private_media(): void
    {
        [$asset] = $this->createMedia('private', 'ready', 'audio/private-other.mp3');
        $otherUser = User::factory()->create();

        $this->actingAs($otherUser)
            ->get($this->deliveryPath($asset))
            ->assertNotFound();
    }

    public function test_owner_can_access_private_media(): void
    {
        [$asset, $owner] = $this->createMedia('private', 'ready', 'audio/private-owner.mp3');

        $response = $this->actingAs($owner)->get($this->deliveryPath($asset));

        $response->assertOk();
        $response->assertHeader('content-type', 'audio/mpeg');
    }

    public function test_delivery_route_restores_the_owner_session(): void
    {
        $route = Route::getRoutes()->getByName('media.delivery');

        $this->assertNotNull($route);
        $this->assertContains(\Illuminate\Cookie\Middleware\EncryptCookies::class, $route->gatherMiddleware());
        $this->assertContains(\Illuminate\Session\Middleware\StartSession::class, $route->gatherMiddleware());
    }

    public function test_guest_can_access_ready_public_media(): void
    {
        [$asset] = $this->createMedia('public', 'ready', 'audio/public-ready.mp3');

        $response = $this->get($this->deliveryPath($asset));

        $response->assertOk();
        $response->assertHeader('content-type', 'audio/mpeg');
    }

    public function test_head_request_uses_the_same_authorization_and_returns_no_body(): void
    {
        [$publicAsset] = $this->createMedia('public', 'ready', 'audio/public-head.mp3');
        [$privateAsset] = $this->createMedia('private', 'ready', 'audio/private-head.mp3');

        $publicResponse = $this->call('HEAD', $this->deliveryPath($publicAsset));

        $publicResponse->assertOk();
        $this->assertFalse($publicResponse->getContent());
        $this->call('HEAD', $this->deliveryPath($privateAsset))->assertNotFound();
    }

    public function test_non_ready_public_media_is_not_publicly_accessible(): void
    {
        [$asset] = $this->createMedia('public', 'processing', 'audio/public-processing.mp3');

        $this->get($this->deliveryPath($asset))->assertNotFound();
    }

    public function test_unknown_and_traversal_paths_are_rejected(): void
    {
        $this->get('/storage/audio/unknown.mp3')->assertNotFound();
        $this->get('/storage/%2e%2e/private/file.mp3')->assertNotFound();
        $this->get('/storage/audio%5cprivate.mp3')->assertNotFound();
    }

    private function createMedia(string $visibility, string $status, string $storageKey): array
    {
        $owner = User::factory()->create();
        $clip = Clip::create([
            'user_id' => $owner->id,
            'title' => 'Synthetic media delivery test clip',
            'status' => $status,
            'visibility' => $visibility,
            'slug' => 'media-delivery-'.str_replace(['/', '.'], '-', $storageKey),
            'allow_download' => false,
        ]);
        Storage::disk('public')->put($storageKey, 'synthetic-media-bytes');
        $asset = MediaAsset::create([
            'clip_id' => $clip->id,
            'user_id' => $owner->id,
            'type' => 'song_audio',
            'storage_disk' => 'public',
            'storage_key' => $storageKey,
            'cdn_url' => '/storage/'.$storageKey,
            'mime_type' => 'audio/mpeg',
            'file_size_bytes' => 21,
            'is_primary' => true,
            'is_temp' => false,
        ]);

        return [$asset, $owner];
    }

    private function deliveryPath(MediaAsset $asset): string
    {
        return '/storage/'.$asset->storage_key;
    }
}
