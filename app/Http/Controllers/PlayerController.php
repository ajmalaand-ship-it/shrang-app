<?php

namespace App\Http\Controllers;

use App\Models\Clip;
use App\Models\ClipLike;
use App\Services\ClipStatsService;
use App\Services\MediaService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;

class PlayerController extends Controller
{
    public function __construct(
        private readonly MediaService $mediaService,
        private readonly ClipStatsService $statsService,
    ) {}

    public function show(Request $request, string $slug): \Illuminate\Http\Response
    {
        $clip = Clip::where('slug', $slug)
            ->publiclyAvailable()
            ->first();
        return $clip ? $this->renderPlayer($request, $clip) : $this->unavailable();
    }

    public function share(Request $request, string $share_token, \App\Services\ClipShareService $shares): \Illuminate\Http\Response
    {
        try {
            $clip = $shares->resolve($share_token);
        } catch (ModelNotFoundException) {
            return $this->unavailable();
        }

        return $this->renderPlayer($request, $clip, $share_token);
    }

    private function unavailable(): \Illuminate\Http\Response
    {
        return response()->view('pages.player.unavailable', ['privateShare' => true], 404)->withHeaders([
            'X-Robots-Tag' => 'noindex', 'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function renderPlayer(Request $request, Clip $clip, ?string $shareToken = null): \Illuminate\Http\Response
    {
        $privateShare = $shareToken !== null;
        $mediaUrl = fn ($asset, bool $download = false) => $shareToken !== null
            ? route('media.shared', ['share_token' => $shareToken, 'asset' => $asset->id, ...($download ? ['download' => 1] : [])])
            : ($download ? $this->mediaService->signedDownloadUrl($asset) : $this->mediaService->publicUrl($asset));
        $audioAsset = $this->mediaService->primaryAssetForClip($clip->id, 'song_audio')
            ?? $this->mediaService->primaryAssetForClip($clip->id, 'bed_audio')
            ?? $this->mediaService->primaryAssetForClip($clip->id, 'uploaded_audio');
        $coverAsset = $this->mediaService->primaryAssetForClip($clip->id, 'cover_image');
        $reelAsset = $this->mediaService->primaryAssetForClip($clip->id, 'reel_video');
        $audioUrl = $audioAsset ? $mediaUrl($audioAsset) : null;
        $coverUrl = $coverAsset ? $mediaUrl($coverAsset) : null;
        $reelUrl = $reelAsset ? $mediaUrl($reelAsset) : null;
        $downloadUrl = $clip->allow_download && $audioAsset
            ? $mediaUrl($audioAsset, true)
            : null;
        $reelDownloadUrl = $clip->allow_download && $reelAsset
            ? $mediaUrl($reelAsset, true)
            : null;
        $shareUrl = $shareToken !== null ? route('player.share', ['share_token' => $shareToken]) : route('player.show', $clip->slug);
        $embedCode = '<iframe src="'.$shareUrl.'" width="100%" height="180" frameborder="0" allow="autoplay"></iframe>';

        $guestToken = $this->statsService->getGuestToken($request);
        $likeCount = $clip->stat?->like_count ?? 0;

        if (auth()->check()) {
            $liked = ClipLike::where('clip_id', $clip->id)
                ->where('user_id', auth()->id())
                ->exists();
        } else {
            $liked = ClipLike::where('clip_id', $clip->id)
                ->where('guest_token', $guestToken)
                ->exists();
        }
        // OG image uses cover until reel thumbnail extraction is available.
        // Do not use MP4 reel URL as og:image.
        $ogImageUrl = $coverUrl;

        return response()->view('pages.player.show', compact(
            'privateShare',
            'clip',
            'audioUrl',
            'coverUrl',
            'reelUrl',
            'downloadUrl',
            'reelDownloadUrl',
            'shareUrl',
            'embedCode',
            'ogImageUrl',
            'liked',
            'likeCount',
            'guestToken'
        ))->withHeaders($privateShare ? [
            'X-Robots-Tag' => 'noindex', 'Cache-Control' => 'private, no-store, no-cache, max-age=0', 'Referrer-Policy' => 'no-referrer',
        ] : []);
    }
}
