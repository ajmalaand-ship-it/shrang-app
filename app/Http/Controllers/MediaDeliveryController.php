<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureEmailVerificationAccess;
use App\Models\MediaAsset;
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
            ->with('clip:id,user_id,status,visibility,allow_download,moderation_status')
            ->where('storage_key', $storageKey)
            ->whereIn('storage_disk', [config('media.public_disk'), config('media.private_disk')])
            ->where('is_temp', false)
            ->where('lifecycle_status', 'ready')
            ->firstOrFail();

        $clip = $asset->clip;
        $isReadyPublic = $clip?->visibility === 'public' && $clip->status === 'ready' && $clip->moderation_status === 'active';
        $isPrivateOwner = $clip?->visibility === 'private'
            && $request->user()?->getAuthIdentifier() === $clip->user_id;
        $isModeratedOwner = $clip?->moderation_status === 'hidden'
            && $request->user()?->getAuthIdentifier() === $clip->user_id;

        abort_unless($isReadyPublic || $isPrivateOwner || $isModeratedOwner, 404);

        if (($isPrivateOwner || $isModeratedOwner) && $restriction = $this->verificationAccess->restrictionResponse($request)) {
            return $restriction;
        }

        $download = $request->boolean('download');
        abort_if($download && ! $clip->allow_download, 403);

        $disk = Storage::disk($asset->storage_disk);
        abort_unless($disk->exists($storageKey), 404);

        $response = response()->file($disk->path($storageKey), [
            'Content-Type' => $asset->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Accept-Ranges' => 'bytes',
            'Pragma' => $isReadyPublic ? '' : 'no-cache',
        ]);
        if ($isReadyPublic) {
            $response->setPublic();
            $response->setMaxAge(86400);
            $response->headers->addCacheControlDirective('must-revalidate');
        } else {
            $response->setPrivate();
            $response->setMaxAge(0);
            $response->headers->addCacheControlDirective('no-store');
            $response->headers->addCacheControlDirective('no-cache');
            $response->headers->addCacheControlDirective('must-revalidate');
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
