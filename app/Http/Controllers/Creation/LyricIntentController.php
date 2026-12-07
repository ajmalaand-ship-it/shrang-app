<?php

namespace App\Http\Controllers\Creation;

use App\Services\AI\GeminiLyricsProvider;
use App\Services\AdminSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LyricIntentController
{
    public function __invoke(Request $request, GeminiLyricsProvider $provider, AdminSettingsService $settings): JsonResponse
    {
        $maximum = max($settings->lyricsTopicMaxChars(), $settings->lyricsMaxChars());
        $input = $request->validate(['text' => ['required', 'string', 'max:'.$maximum]]);

        $intent = $settings->lyricsEnabled() ? $provider->classifyIntent($input['text']) : 'unsure';

        return response()->json(['intent' => $intent])
            ->header('Cache-Control', 'no-store');
    }
}
