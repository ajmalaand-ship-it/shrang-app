<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\GenerationJob;
use App\Services\GenerationErrorCatalog;
use App\Services\GenerationProgressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JobStatusController extends Controller
{
    public function show(Request $request, string $jobId, GenerationProgressService $progress): JsonResponse
    {
        $job = GenerationJob::query()->when(! $request->user()->isAdmin(), fn ($q) => $q->where('user_id', $request->user()->id))->findOrFail($jobId);
        $this->authorize('view', $job);
        return response()->json([...$progress->payload($job),
            'progress_pct' => $job->progress_pct, 'progress_message' => $job->progress_message,
            'clip_id' => $job->clip_id, 'error_message' => GenerationErrorCatalog::jobEvidence($job), 'completed_at' => $job->completed_at,
        ])->header('Cache-Control', 'private, no-store');
    }
}
