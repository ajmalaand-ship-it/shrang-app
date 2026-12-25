<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureEmailVerificationAccess;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Services\CardCover;
use App\Services\UserSongFeed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class MediaDeliveryController extends Controller
{
    public function __construct(private readonly EnsureEmailVerificationAccess $verificationAccess) {}

    public function show(Request $request, string $path): BinaryFileResponse|Response
    {
        $storageKey = $this->normalizedStorageKey($path);

        $asset = MediaAsset::query()
            ->with('clip:id,user_id,language,status,visibility,allow_download,moderation_status,file_expiry_started_at,files_expired_at')
            ->where('storage_key', $storageKey)
            ->whereIn('storage_disk', [config('media.public_disk'), config('media.private_disk')])
            ->where('is_temp', false)
            ->where('lifecycle_status', 'ready')
            ->firstOrFail();

        return $this->respond($request, $asset);
    }

    public function card(Request $request, string $id, int $width): Response
    {
        $asset = CardCover::eligible()->where('is_primary', true)->where('lifecycle_status', 'ready')->findOrFail($id);

        return $this->respond($request, $asset, width: $width);
    }

    public function shared(): Response
    {
        return response('', 404)->withHeaders(['X-Robots-Tag' => 'noindex', 'Cache-Control' => 'private, no-store']);
    }

    public function showcase(Request $request, MediaAsset $asset): BinaryFileResponse|Response
    {
        abort_unless($request->user()?->isAdmin(), 403);
        $asset = MediaAsset::query()->with('clip')->whereKey($asset->id)
            ->whereHas('clip', fn ($clip) => $clip->showcaseSongs())
            ->whereIn('type', ['cover_image', 'song_audio'])
            ->whereIn('storage_disk', [config('media.public_disk'), config('media.private_disk')])
            ->where('is_temp', false)->where('is_primary', true)->where('lifecycle_status', 'ready')->firstOrFail();

        return $this->respond($request, $asset, preview: true);
    }

    public function userSong(Request $request, GenerationJob $job, string $kind): BinaryFileResponse|Response
    {
        abort_unless($request->user()?->isAdmin(), 403);
        $job = UserSongFeed::query($request->boolean('internal'))->whereKey($job->id)
            ->with(['clip.mediaAssets' => UserSongFeed::assets(...)])->firstOrFail();
        $asset = UserSongFeed::asset($job, $kind);
        abort_unless($asset, 404);

        return $this->respond($request, $asset, preview: true);
    }

    private function respond(Request $request, MediaAsset $asset, bool $preview = false, ?int $width = null): BinaryFileResponse|Response
    {
        $storageKey = $this->normalizedStorageKey((string) $asset->storage_key);
        $clip = $asset->clip;
        abort_if($clip?->filesUnavailable(), 404);
        $isReadyPublic = $clip?->visibility === 'public' && $clip->status === 'ready' && $clip->moderation_status === 'active'
            && (in_array($asset->type, ['cover_image', 'song_audio'], true)
                || \App\Models\Clip::internalOwner()->whereKey($clip->id)->exists())
            && $asset->is_primary
            && in_array($asset->type, ['cover_image', 'song_audio', 'bed_audio', 'uploaded_audio', 'reel_video'], true)
            && app(\App\Services\DiscoverService::class)->canPlay($clip);
        $isOwner = $clip && $request->user()?->getAuthIdentifier() === $clip->user_id;

        abort_unless($preview || $isReadyPublic || $isOwner, 404);

        if (! $preview && ! $isReadyPublic && $isOwner && $restriction = $this->verificationAccess->restrictionResponse($request)) {
            return $restriction;
        }

        $download = ! $preview && $request->boolean('download');
        abort_if($download && ! $clip->allow_download, 403);

        $disk = Storage::disk($asset->storage_disk);
        abort_unless($disk->exists($storageKey), 404);

        if ($preview && $asset->type === 'cover_image' && in_array($request->integer('width'), CardCover::WIDTHS, true)) {
            $width = $request->integer('width');
        }
        if ($width && ! $download) {
            $key = CardCover::key($asset, $width);
            if (! CardCover::disk()->exists($key) || (! $preview && $request->query('v') !== CardCover::version($asset))) {
                if (! $preview) {
                    return redirect()->to($asset->delivery_url)->withHeaders(['Cache-Control' => 'private, no-store']);
                }
            } else {
                return CardCover::response($request, $key, $isReadyPublic && ! $preview);
            }
        }

        $response = response()->file($disk->path($storageKey), [
            'Content-Type' => $asset->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Accept-Ranges' => 'bytes',
            'Pragma' => $isReadyPublic && ! $preview ? '' : 'no-cache',
        ]);
        if ($isReadyPublic && ! $preview) {
            $response->setPublic();
            $response->setMaxAge(0);
            $response->headers->addCacheControlDirective('must-revalidate');
        } else {
            $response->setPrivate();
            $response->setMaxAge(0);
            $response->headers->addCacheControlDirective('no-store');
            $response->headers->addCacheControlDirective('no-cache');
            $response->headers->addCacheControlDirective('must-revalidate');
        }
        if ($preview || ! $isReadyPublic) {
            $response->headers->set('X-Robots-Tag', 'noindex');
            $response->headers->set('Referrer-Policy', 'no-referrer');
        }
        $response->setContentDisposition(
            $download ? ResponseHeaderBag::DISPOSITION_ATTACHMENT : ResponseHeaderBag::DISPOSITION_INLINE,
            basename($storageKey),
        );

        return $response;
    }

    private function normalizedStorageKey(string $path): string
    {
        $decoded = rawurldecode($path);

        abort_if(
            $decoded === ''
            || str_contains($decoded, "\0")
            || str_contains($decoded, '\\')
            || str_starts_with($decoded, '/'),
            404,
        );

        $segments = explode('/', $decoded);
        abort_if(
            in_array('', $segments, true)
            || in_array('.', $segments, true)
            || in_array('..', $segments, true),
            404,
        );

        return implode('/', $segments);
    }
}
