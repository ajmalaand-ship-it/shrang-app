<?php

namespace App\Http\Controllers;

use App\Models\Clip;
use App\Models\ClipLike;
use App\Services\ClipStatsService;
use App\Services\MediaService;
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
        return $clip && app(\App\Services\DiscoverService::class)->isInShowcase($clip) ? $this->renderPlayer($request, $clip) : $this->unavailable();
    }

    public function share(): \Illuminate\Http\Response
    {
        return $this->unavailable();
    }

    private function unavailable(): \Illuminate\Http\Response
    {
        return response()->view('pages.player.unavailable', ['privateShare' => true], 404)->withHeaders([
            'X-Robots-Tag' => 'noindex', 'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function renderPlayer(Request $request, Clip $clip): \Illuminate\Http\Response
    {
        $mediaUrl = fn ($asset, bool $download = false) => ($download ? $this->mediaService->signedDownloadUrl($asset) : $this->mediaService->publicUrl($asset));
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
            'clip',
            'audioUrl',
            'coverUrl',
            'reelUrl',
            'downloadUrl',
            'reelDownloadUrl',
            'ogImageUrl',
            'liked',
            'likeCount',
            'guestToken'
        ));
    }
}
