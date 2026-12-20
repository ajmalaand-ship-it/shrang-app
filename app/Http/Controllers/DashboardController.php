<?php

namespace App\Http\Controllers;

use App\Models\Clip;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $filter = in_array($request->query('filter'), ['ready', 'failed', 'all']) ? $request->query('filter') : 'ready';

        $query = Clip::where('user_id', $request->user()->id)
            ->with(['mediaAssets' => function ($q) {
                $q->where('is_primary', true)
                    ->where('lifecycle_status', 'ready')
                    ->whereIn('type', ['song_audio', 'bed_audio', 'uploaded_audio', 'cover_image', 'reel_video']);
            }])
            ->orderByDesc('created_at');

        if ($filter === 'ready') {
            $query->where('status', 'ready');
        } elseif ($filter === 'failed') {
            $query->where('status', 'failed');
        }

        $clips = $query->paginate(20)->withQueryString();

        $readyIds = $clips->getCollection()->where('status', 'ready')->modelKeys();
        $managed = $readyIds && app(\App\Services\AdminSongPublication::class)->enabled()
            ? app(\App\Services\AdminSongPublication::class)->ownedSongs($request->user())->whereKey($readyIds)->pluck('id')->all()
            : [];

        $failedIds = $clips->getCollection()->where('status', 'failed')->modelKeys();
        $failureReasons = app(\App\Services\FailurePresentationService::class)->cardReasons($request->user()->id, $failedIds);

        $baseCount = Clip::where('user_id', $request->user()->id);
        $counts = [
            'all' => (clone $baseCount)->count(),
            'ready' => (clone $baseCount)->where('status', 'ready')->count(),
            'failed' => (clone $baseCount)->where('status', 'failed')->count(),
        ];

        $langNames = [
            'fa_af' => __('ui.progress.languages.fa_af'), 'fa_ir' => __('ui.progress.languages.fa_ir'),
            'ps' => __('ui.progress.languages.ps'), 'fa' => __('ui.progress.languages.fa_af'), 'ur' => __('ui.progress.languages.ur'),
            'ar' => __('ui.progress.languages.ar'), 'hi' => __('ui.progress.languages.hi'), 'en' => __('ui.progress.languages.en'),
        ];


        return view('pages.dashboard.index', compact('clips', 'managed', 'failureReasons', 'langNames', 'filter', 'counts'));
    }
}
