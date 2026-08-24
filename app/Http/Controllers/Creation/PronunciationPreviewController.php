<?php

namespace App\Http\Controllers\Creation;

use App\Http\Controllers\Controller;
use App\Services\AdminSettingsService;
use App\Services\PronunciationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PronunciationPreviewController extends Controller
{
    public function __invoke(Request $request, PronunciationService $pronunciation): JsonResponse
    {
        $validated = $request->validate([
            'lyrics' => ['required', 'string', 'max:'.app(AdminSettingsService::class)->lyricsMaxChars()],
        ]);
        $prepared = $pronunciation->prepare($validated['lyrics'], 'ps', 'automatic');

        return response()->json([
            'singing_version' => $prepared['singing_version'],
            'matched_rule_count' => count($prepared['matched_rule_ids']),
            'warnings' => $prepared['warnings'],
            'processing_version' => $prepared['processing_version'],
        ]);
    }
}
