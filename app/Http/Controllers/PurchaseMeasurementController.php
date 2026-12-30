<?php

namespace App\Http\Controllers;

use App\Services\GoogleMeasurement;
use App\Services\PurchaseMeasurement;
use App\Services\ReportAccounts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PurchaseMeasurementController extends Controller
{
    public function __invoke(Request $request, GoogleMeasurement $measurement): JsonResponse
    {
        $data = $request->validate([
            'channel' => 'required|in:google,meta,openai',
            'ack' => 'nullable|uuid',
        ]);
        $consent = $measurement->consent($request);
        abort_unless(GoogleMeasurement::enabled() && ! ReportAccounts::internal($request->user())
            && ($consent['choice'] ?? $consent['default']) === 'granted'
            && ($data['channel'] !== 'meta' || filled(config('analytics.meta_pixel_id')))
            && ($data['channel'] !== 'openai' || filled(config('analytics.openai_pixel_id'))), 403);

        return response()->json(PurchaseMeasurement::deliver($request->user(), $data['channel'], $data['ack'] ?? null))
            ->header('Cache-Control', 'private, no-store');
    }
}
