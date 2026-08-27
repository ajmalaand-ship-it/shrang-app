<?php

namespace App\Http\Controllers;

use App\Models\Clip;
use App\Services\FailurePresentationService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly FailurePresentationService $failurePresenter) {}

    public function index(Request $request): View
    {
        $filter = in_array($request->query('filter'), ['ready', 'failed', 'all']) ? $request->query('filter') : 'ready';

        $query = Clip::where('user_id', $request->user()->id)
            ->with(['mediaAssets' => function ($q) {
                $q->where('is_primary', true)
                    ->where('lifecycle_status', 'ready')
                    ->whereIn('type', ['song_audio', 'bed_audio', 'uploaded_audio', 'cover_image', 'reel_video']);
            }, 'generationJobs'])
            ->orderByDesc('created_at');

        if ($filter === 'ready') {
            $query->where('status', 'ready');
        } elseif ($filter === 'failed') {
            $query->where('status', 'failed');
        }

        $clips = $query->paginate(20)->withQueryString();
        $failurePresentations = $clips->getCollection()
            ->filter(fn (Clip $clip): bool => $clip->status === 'failed')
            ->mapWithKeys(function (Clip $clip): array {
                $latestJob = $clip->generationJobs->sortByDesc('created_at')->first();

                return [$clip->id => $this->failurePresenter->forClip($clip, $latestJob)];
            });

        $baseCount = Clip::where('user_id', $request->user()->id);
        $counts = [
            'all' => (clone $baseCount)->count(),
            'ready' => (clone $baseCount)->where('status', 'ready')->count(),
            'failed' => (clone $baseCount)->where('status', 'failed')->count(),
        ];

        $langNames = [
            'ps' => 'Pashto', 'fa' => 'Dari', 'ur' => 'Urdu',
            'ar' => 'Arabic', 'hi' => 'Hindi', 'en' => 'English',
        ];

        return view('pages.dashboard.index', compact('clips', 'langNames', 'filter', 'counts', 'failurePresentations'));
    }
}
