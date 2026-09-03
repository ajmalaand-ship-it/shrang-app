<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Models\Clip;
use App\Services\AdminSettingsService;
use App\Services\CreditService;
use App\Services\FailurePresentationService;
use App\Services\MediaStorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ClipController extends Controller
{
    public function __construct(
        private readonly MediaStorageService $mediaStorage,
        private readonly FailurePresentationService $failurePresenter,
        private readonly AdminSettingsService $settings,
        private readonly CreditService $credits,
    ) {}

    public function show(Request $request, Clip $clip): View
    {
        $this->authorize('view', $clip);
        $latestJob = $clip->generationJobs()->latest()->first();
        $failurePresentation = $clip->status === 'failed'
            ? $this->failurePresenter->forClip($clip, $latestJob)
            : null;
        $audioAsset = $clip->mediaAssets()
            ->whereIn('type', ['song_audio', 'bed_audio', 'uploaded_audio'])
            ->where('is_primary', true)
            ->where('lifecycle_status', 'ready')
            ->first();
        $coverAsset = $clip->mediaAssets()
            ->where('type', 'cover_image')
            ->where('is_primary', true)
            ->where('lifecycle_status', 'ready')
            ->first();
        $uploadedVideo = $clip->mediaAssets()
            ->where('type', 'uploaded_video')
            ->where('is_primary', true)
            ->where('lifecycle_status', 'ready')
            ->first();
        $uploadedVideoEnabled = $this->settings->get('upload_video_enabled', true);
        $regenerationCost = null;
        $regenerationSpendable = null;
        if ($audioAsset && $audioAsset->type !== 'uploaded_audio') {
            $regenerationType = $audioAsset->type === 'bed_audio' ? 'bed' : 'song';
            $regenerationCost = $this->settings->creditCost($regenerationType);
            $regenerationSpendable = $this->credits->spendableBalance($request->user());
        }
        $reel = $clip->mediaAssets()
            ->where('type', 'reel_video')
            ->where('is_primary', true)
            ->where('lifecycle_status', 'ready')
            ->first();
        $coverJob = $clip->generationJobs()
            ->where('job_class', 'LIKE', '%GenerateCoverImageJob%')
            ->latest()
            ->first();
        $reelJob = $clip->generationJobs()
            ->where('job_class', 'LIKE', '%GenerateReelJob%')
            ->latest()
            ->first();
        $audioJob = $clip->generationJobs()
            ->where(function ($query) {
                $query->where('job_class', 'LIKE', '%GenerateSongJob%')
                    ->orWhere('job_class', 'LIKE', '%GenerateBedMusicJob%');
            })
            ->whereIn('status', ['pending', 'running'])
            ->latest()
            ->first();

        return view('pages.studio.index', compact('clip', 'latestJob', 'failurePresentation', 'audioAsset', 'coverAsset', 'uploadedVideo', 'uploadedVideoEnabled', 'reel', 'reelJob', 'coverJob', 'audioJob', 'regenerationCost', 'regenerationSpendable'));
    }

    public function updateVisibility(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('update', $clip);
        $validated = $request->validate([
            'visibility' => ['required', 'in:public,private'],
        ]);
        if ($validated['visibility'] === 'public' && $clip->moderation_status === 'hidden') {
            return back()->with('error', 'This clip is currently restricted by moderation and cannot be published.');
        }
        try {
            $this->mediaStorage->transitionVisibility($clip, $validated['visibility']);
        } catch (\Throwable) {
            return redirect()->route('studio.show', $clip)
                ->with('error', 'Visibility was not fully changed. Existing media remains preserved for review.');
        }

        return redirect()->route('studio.show', $clip)->with('success', 'Visibility updated.');
    }

    public function rename(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('update', $clip);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
        ]);
        $clip->update(['title' => $validated['title']]);

        return redirect()->route('studio.show', $clip)->with('success', 'Clip renamed.');
    }

    public function destroy(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('delete', $clip);
        if (! $this->mediaStorage->deleteClipAssets($clip)) {
            return redirect()->route('studio.show', $clip)
                ->with('error', 'Clip deletion was stopped because one or more media files could not be removed safely.');
        }
        $clip->generationJobs()->delete();
        $clip->delete();

        return redirect()->route('dashboard')->with('success', 'Clip deleted.');
    }
}
