<?php

namespace App\Http\Controllers;

use App\Models\Clip;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $newStudio = \App\Services\StudioAccess::enabled($request->user());
        if ($newStudio && $request->query('tab') === 'reels') {
            return $this->reels($request);
        }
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

        if ($newStudio && is_string($request->query('q')) && $request->filled('q')) {
            $query->where('title', 'like', '%'.mb_substr(trim($request->query('q')),0,120).'%');
        }
        if ($request->user()->isAdmin()) $query->whereNull('ai_metadata->studio_draft');
        $clips = $query->paginate(20)->withQueryString();

        $readyIds = $clips->getCollection()->where('status', 'ready')->modelKeys();
        $managed = $readyIds && app(\App\Services\AdminSongPublication::class)->enabled()
            ? app(\App\Services\AdminSongPublication::class)->ownedSongs($request->user())->whereKey($readyIds)->pluck('id')->all()
            : [];

        $failedIds = $clips->getCollection()->where('status', 'failed')->modelKeys();
        $failureReasons = app(\App\Services\FailurePresentationService::class)->cardReasons($request->user()->id, $failedIds);

        $baseCount = Clip::where('user_id', $request->user()->id);
        if ($request->user()->isAdmin()) $baseCount->whereNull('ai_metadata->studio_draft');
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


        return view('pages.dashboard.index', compact('newStudio','clips', 'managed', 'failureReasons', 'langNames', 'filter', 'counts'));
    }
    private function reels(Request $request): View
    {
        $owner = $request->user()->id;
        $assets = \App\Models\MediaAsset::where('user_id', $owner)
            ->finishedReels()
            ->selectRaw("clip_id, created_at, 'ready' as state, id");
        // Keep the playable reel visible while its replacement is pending or failed.
        $jobs = \App\Models\GenerationJob::where('user_id',$owner)
            ->where('job_class', \App\Jobs\GenerateReelJob::class)
            ->whereIn('status',['pending','running','failed'])
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')->from('generation_jobs as later')
                    ->whereColumn('later.clip_id','generation_jobs.clip_id')
                    ->whereColumn('later.job_class','generation_jobs.job_class')
                    ->whereColumn('later.created_at','>','generation_jobs.created_at');
            })->selectRaw('clip_id, created_at, status as state, id');
        $reels = Clip::where('clips.user_id',$owner)
            ->joinSub($assets->unionAll($jobs),'items','items.clip_id','=','clips.id')
            ->select('clips.*','items.state as reel_state','items.id as reel_item')
            ->with(['mediaAssets'=>fn($q)=>$q->where('user_id',$owner)->where(fn ($q) => $q->finishedReels()->orWhere(fn ($cover) => $cover
                    ->where('type','cover_image')->where('is_primary',true)->where('lifecycle_status','ready')))])
            ->orderByDesc('items.created_at')->orderByDesc('items.id')->paginate(24)->withQueryString();

        return view('pages.dashboard.reels', compact('reels'));
    }
}
