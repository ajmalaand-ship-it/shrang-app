<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Clip;
use App\Services\MediaStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClipStatusController extends Controller
{
    public function __construct(private readonly MediaStorageService $mediaStorage) {}

    public function show(Request $request, Clip $clip): JsonResponse
    {
        $this->authorize('view', $clip);
        $coverAsset = $clip->mediaAssets()
            ->where('type', 'cover_image')
            ->where('is_primary', true)
            ->where('lifecycle_status', 'ready')
            ->first();
        $coverJob = $clip->generationJobs()
            ->where('job_class', 'LIKE', '%Cover%')
            ->latest()
            ->first();
        $reelAsset = $clip->mediaAssets()
            ->where('type', 'reel_video')
            ->where('is_primary', true)
            ->where('lifecycle_status', 'ready')
            ->first();
        $reelJob = $clip->generationJobs()
            ->where('job_class', 'LIKE', '%GenerateReelJob%')
            ->latest()
            ->first();

        return response()->json([
            'clip_status' => $clip->status,
            'cover_ready' => $coverAsset ? true : false,
            'cover_url' => $coverAsset ? $this->mediaStorage->deliveryUrl($coverAsset) : null,
            'cover_status' => $coverJob ? $coverJob->status : null,
            'reel_ready' => $reelAsset ? true : false,
            'reel_url' => $reelAsset ? $this->mediaStorage->deliveryUrl($reelAsset) : null,
            'reel_status' => $reelJob ? $reelJob->status : null,
        ]);
    }
}
