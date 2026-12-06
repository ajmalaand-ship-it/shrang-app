<?php

namespace App\Http\Controllers;

use App\Models\FeaturePermissionReview;
use App\Services\FeaturePermissionCampaign;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class FeaturePermissionController extends Controller
{
    public function answer(Request $request, FeaturePermissionReview $review, string $choice, FeaturePermissionCampaign $campaign): Response
    {
        abort_unless($review->invited_at && ! $review->answered_at, 410);
        $title = $review->clip->display_title;
        if ($request->isMethod('POST')) {
            $campaign->respond($review, $choice);
        }

        return response()->view('pages.static.feature-permission', [
            'title' => $title, 'choice' => $choice, 'saved' => $request->isMethod('POST'),
        ], 200, [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
