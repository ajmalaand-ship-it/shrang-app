<?php

namespace App\Http\Controllers\Creation;

use App\Http\Controllers\Controller;
use App\Http\Middleware\PreservePashtoLyrics;
use App\Services\AdminSettingsService;
use App\Services\PashtoPreparationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PronunciationPreviewController extends Controller
{
    public function __invoke(Request $request, PashtoPreparationService $preparation): JsonResponse
    {
        if (! app(AdminSettingsService::class)->pashtoPreparationEnabled()) {
            return response()->json(['message' => 'Pashto pronunciation preparation is disabled.'], 403)->header('Cache-Control', 'no-store');
        }
        PreservePashtoLyrics::restore($request);

        $validated = $request->validate([
            'lyrics' => ['required', 'string', \App\Services\LyricsCharacterCount::limit(app(AdminSettingsService::class)->lyricsMaxChars())],
        ]);
        try {
            $singing = $preparation->prepare($validated['lyrics'], (string) $request->user()->id);
        } catch (\RuntimeException $error) {
            return response()->json(['message' => $error->getMessage()], 503)->header('Cache-Control', 'no-store');
        }

        return response()->json([
            'singing_version' => $singing,
            'warnings' => [],
            'processing_version' => PashtoPreparationService::VERSION,
        ])->header('Cache-Control', 'no-store');
    }
}
