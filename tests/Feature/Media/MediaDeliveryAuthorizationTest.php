<?php

namespace Tests\Feature\Media;

use App\Models\Clip;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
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
        $this->useIsolatedMediaDisks();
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
        $cache = (string) $response->headers->get('cache-control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringContainsString('no-store', $cache);
        $this->assertStringContainsString('no-cache', $cache);
    }

    public function test_delivery_route_restores_the_owner_session(): void
    {
        $route = Route::getRoutes()->getByName('media.delivery');

        $this->assertNotNull($route);
        $this->assertContains(EncryptCookies::class, $route->gatherMiddleware());
        $this->assertContains(StartSession::class, $route->gatherMiddleware());
    }

    public function test_guest_can_access_ready_public_media(): void
    {
        [$asset] = $this->createMedia('public', 'ready', 'audio/public-ready.mp3');

        $response = $this->get($this->deliveryPath($asset));

        $response->assertOk();
        $response->assertHeader('content-type', 'audio/mpeg');
        $cache = (string) $response->headers->get('cache-control');
        $this->assertStringContainsString('public', $cache);
        $this->assertStringContainsString('max-age=0', $cache);
    }

    public function test_owner_and_public_range_playback_return_correct_partial_content(): void
    {
        [$private, $owner] = $this->createMedia('private', 'ready', 'audio/private-range.mp3');
        [$public] = $this->createMedia('public', 'ready', 'audio/public-range.mp3');

        $this->actingAs($owner)->withHeader('Range', 'bytes=0-8')->get($this->deliveryPath($private))
            ->assertStatus(206)->assertHeader('content-range', 'bytes 0-8/21');
        $this->get($this->deliveryPath($public), ['Range' => 'bytes=0-8'])
            ->assertStatus(206)->assertHeader('content-range', 'bytes 0-8/21');
    }

    public function test_download_flag_is_enforced_without_breaking_inline_playback(): void
    {
        [$asset] = $this->createMedia('public', 'ready', 'audio/no-download.mp3', false);

        $this->get($this->deliveryPath($asset))->assertOk();
        $this->get($this->deliveryPath($asset).'?download=1')->assertForbidden();
    }

    public function test_download_flag_returns_attachment_when_allowed(): void
    {
        [$asset] = $this->createMedia('public', 'ready', 'audio/download.mp3', true);

        $file = $this->get($this->deliveryPath($asset).'?download=1')
            ->assertOk()->assertDownload('Synthetic media delivery test clip.mp3');
        self::assertSame('synthetic-media-bytes', file_get_contents($file->getFile()->getPathname()));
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

    public function test_non_ready_media_asset_is_blocked_even_when_clip_is_ready(): void
    {
        [$asset] = $this->createMedia('public', 'ready', 'audio/non-ready-asset.mp3');
        $asset->update(['lifecycle_status' => 'processing']);

        $this->get($this->deliveryPath($asset))->assertNotFound();
    }

    public function test_unknown_and_traversal_paths_are_rejected(): void
    {
        $this->get('/storage/audio/unknown.mp3')->assertNotFound();
        $this->get('/storage/%2e%2e/private/file.mp3')->assertNotFound();
        $this->get('/storage/audio%5cprivate.mp3')->assertNotFound();
    }

    public function test_card_copies_follow_public_authorization_and_cleanup(): void
    {
        foreach (['private', 'retired', 'deleted', 'expired', 'song-deleted'] as $change) {
            [$asset] = $this->createMedia('public', 'ready', "covers/$change.png", true);
            $asset->update(['type' => 'cover_image', 'mime_type' => 'image/png']);
            $disk = Storage::disk($asset->storage_disk);
            $original = file_get_contents(public_path('favicons/android-chrome-512x512.png'));
            $disk->put($asset->storage_key, $original);
            $cards = app(\App\Services\CardCover::class);
            $cards->build($asset->id);
            foreach ($cards::WIDTHS as $width) {
                $url = $cards::url($asset, $width);
                $this->assertStringContainsString('/card-cover/', $url);
                $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
                $this->assertTrue($response->baseResponse->headers->hasCacheControlDirective('public'));
                $this->assertSame(31536000, (int) $response->baseResponse->headers->getCacheControlDirective('max-age'));
                $this->assertFalse($disk->exists($cards::key($asset, $width)));
            }
            $this->assertSame($original, $disk->get($asset->storage_key));
            $this->get($asset->download_url)->assertOk()->assertHeader('Content-Type', 'image/png');
            $cards::disk()->delete($cards::key($asset, 960));
            $this->get($url)->assertRedirect($asset->delivery_url);
            $this->assertSame($asset->delivery_url, $cards::url($asset, 960));
            $cards->build($asset->id);
            $clip = $asset->clip;
            match ($change) {
                'private' => $clip->update(['visibility' => 'private']),
                'retired' => app(\App\Services\MediaStorageService::class)->retireClipAssets($clip->id, ['cover_image']),
                'deleted' => $asset->delete(),
                'expired' => $clip->forceFill(['file_expiry_started_at' => now()])->save(),
                'song-deleted' => $clip->delete(),
            };
            foreach ($cards::WIDTHS as $width) {
                $this->assertFalse($cards::disk()->exists($cards::key($asset, $width)), $change);
                $this->get(route('card.cover', [$asset->id, $width]))->assertNotFound();
            }
            $cards->build($asset->id);
            $this->get($url)->assertNotFound();
        }
    }

    public function test_private_card_checks_owner_revalidates_and_changes_with_cover(): void
    {
        [$asset, $owner] = $this->createMedia('private', 'ready', 'covers/private-version.png');
        $disk = Storage::disk($asset->storage_disk);
        $disk->put($asset->storage_key, file_get_contents(public_path('favicons/android-chrome-512x512.png')));
        $asset->update(['type' => 'cover_image', 'mime_type' => 'image/png']);
        $cards = app(\App\Services\CardCover::class);
        $cards->build($asset->id);
        $url = $cards::url($asset, 480);
        $this->get($url)->assertNotFound();
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $response = $this->actingAs($owner)->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->assertTrue($response->baseResponse->headers->hasCacheControlDirective('private'));
        $this->get($url, ['If-None-Match' => $response->baseResponse->headers->get('ETag')])->assertStatus(304);
        $asset->update(['checksum_sha256' => hash('sha256', 'replacement')]);
        $this->assertStringContainsString("/card-cover/", $cards::url($asset, 480));
        $this->assertNotSame($url, $cards::url($asset, 480));
        $this->get($url)->assertRedirect($asset->delivery_url);
    }

    public function test_withdrawn_hidden_and_removed_cards_reject_direct_and_conditional_requests(): void
    {
        $cards = app(\App\Services\CardCover::class);
        $other = User::factory()->create();
        foreach (['private', 'hidden', 'removed'] as $action) {
            [$asset] = $this->createMedia('public', 'ready', "covers/direct-$action.png");
            Storage::disk($asset->storage_disk)->put($asset->storage_key, file_get_contents(public_path('favicons/android-chrome-512x512.png')));
            $asset->update(['type' => 'cover_image', 'mime_type' => 'image/png']);
            $cards->build($asset->id);
            $url = $cards::url($asset, 480);
            $this->assertStringContainsString('/card-cover/', $url);
            $response = $this->get($url)->assertOk()->assertHeader('CDN-Cache-Control', 'no-store');
            $headers = $response->baseResponse->headers;
            $this->assertTrue($headers->hasCacheControlDirective('no-cache'));
            $this->assertSame('0', (string) $headers->getCacheControlDirective('s-maxage'));
            $conditional = ['If-None-Match' => $headers->get('ETag')];
            $this->get($url, $conditional)->assertStatus(304);
            match ($action) {
                'private' => $asset->clip->update(['visibility' => 'private']),
                'hidden' => $asset->clip->update(['moderation_status' => 'hidden']),
                'removed' => $asset->clip->delete(),
            };
            $cards->build($asset->id);
            $this->get($url, $conditional)->assertNotFound();
            $this->actingAs($other)->get($url)->assertNotFound();
            $this->get($url, $conditional)->assertNotFound();
            auth()->logout();
        }
    }

    private function createMedia(string $visibility, string $status, string $storageKey, bool $allowDownload = false): array
    {
        $owner = User::factory()->create();
        $clip = Clip::create([
            'user_id' => $owner->id,
            'title' => 'Synthetic media delivery test clip',
            'status' => $status,
            'visibility' => $visibility,
            'slug' => 'media-delivery-'.str_replace(['/', '.'], '-', $storageKey),
            'allow_download' => $allowDownload,
        ]);
        if ($visibility === 'public') {
            $this->placeOnDiscover($clip);
        }
        $disk = $visibility === 'public' ? 'public' : 'media_private';
        Storage::disk($disk)->put($storageKey, 'synthetic-media-bytes');
        $asset = MediaAsset::create([
            'clip_id' => $clip->id,
            'user_id' => $owner->id,
            'type' => 'song_audio',
            'storage_disk' => $disk,
            'storage_key' => $storageKey,
            'cdn_url' => '/storage/'.$storageKey,
            'mime_type' => 'audio/mpeg',
            'file_size_bytes' => 21,
            'is_primary' => true,
            'is_temp' => false,
            'lifecycle_status' => 'ready',
        ]);

        return [$asset, $owner];
    }

    private function deliveryPath(MediaAsset $asset): string
    {
        return '/storage/'.$asset->storage_key;
    }
}
