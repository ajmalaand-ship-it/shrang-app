<?php

namespace App\Http\Controllers;

use App\Models\Clip;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function index(): Response
    {
        $clips = Clip::query()->publiclyAvailable()->withFeaturePermission()
            ->whereDoesntHave('feature', fn ($feature) => $feature->where('is_blocked', true))
            ->where(function ($placements): void {
                $placements->whereHas('feature');
                app(\App\Services\HomepageContent::class)->addSitemapPlacements($placements);
            })
            ->whereNotNull('slug')
            ->orderByDesc('updated_at')
            ->get(['slug', 'updated_at']);

        $content = view('sitemap', compact('clips'))->render();

        return response($content, 200)
            ->header('Content-Type', 'application/xml');
    }
}
