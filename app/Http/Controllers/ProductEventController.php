<?php

namespace App\Http\Controllers;

use App\Services\ProductAnalytics;
use App\Services\AdminSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ProductEventController extends Controller
{
    private const EVENTS = [
        'song_language_selected', 'language_mismatch_warning_shown', 'mismatch_switched',
        'mismatch_continued', 'pashto_option_selected',
    ];

    public function __invoke(Request $request, ProductAnalytics $analytics, AdminSettingsService $settings): JsonResponse
    {
        abort_unless($request->user()->isAdmin() || $settings->createV2Enabled(), 404);
        $validated = $request->validate([
            'event' => ['required', 'string', Rule::in(self::EVENTS)],
            'event_id' => ['required', 'uuid'],
            'language' => ['nullable', 'string', Rule::in(['ps', 'fa_af', 'fa_ir', 'ur', 'ar', 'hi', 'en', 'fa'])],
            'detected_language' => ['nullable', 'string', Rule::in(['ps', 'ur', 'ar', 'hi', 'en', 'fa'])],
            'selected_language' => ['nullable', 'string', Rule::in(['ps', 'fa_af', 'fa_ir', 'ur', 'ar', 'hi', 'en'])],
            'pashto_option' => ['nullable', 'string', Rule::in(['dev_clip_30', 'dev_pro_60'])],
        ]);

        $event = $validated['event'];
        $allowed = match ($event) {
            'song_language_selected' => ['language'],
            'pashto_option_selected' => ['language', 'pashto_option'],
            default => ['detected_language', 'selected_language'],
        };
        $properties = array_intersect_key($validated, array_flip($allowed));
        $analytics->capture($event, (string) $request->user()->id, 'create-interaction:'.$validated['event_id'], now()->toIso8601String(), $properties);

        return response()->json(['ok' => true]);
    }
}
