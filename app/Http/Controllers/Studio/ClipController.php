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
        $fileRetention = app(\App\Services\FileRetention::class)->view();
        if ($clip->filesUnavailable()) {
            return view('pages.studio.expired', compact('clip', 'fileRetention'));
        }
        $latestJob = $clip->generationJobs()->latest()->first();
        $failurePresentation = $clip->status === 'failed'
            ? $this->failurePresenter->forClip($clip)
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
            $regenerationCost = ($regenerationType==='bed' ? $this->settings->creditCost('bed') : (($seconds=app(\App\Services\SongLengthResolver::class)->forAudio($audioAsset)) ? $this->settings->songCreditCost($seconds) : null));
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

        $songCoverState = app(\App\Services\CoverSelectionService::class)->state($clip);
        $reelDailyUsed = app(\App\Services\ReelDailyLimit::class)->used((string)$request->user()->id);
        $coverNewCost = $this->settings->newCoverCost();
        $coverSpendable = $this->credits->spendableBalance($request->user());
        $showGooglePasswordReminder = false;
        if ((string) $clip->user_id === (string) $request->user()->id
            && $clip->status === 'ready' && $audioAsset?->type === 'song_audio'
            && ! $request->user()->password_reminder_dismissed_at
            && $request->user()->needsGooglePasswordSetup()) {
            $firstSongId = Clip::where('user_id', $request->user()->id)->where('status', 'ready')
                ->whereHas('mediaAssets', fn ($query) => $query->where('type', 'song_audio')
                    ->where('is_primary', true)->where('lifecycle_status', 'ready'))
                ->oldest('created_at')->orderBy('id')->value('id');
            $showGooglePasswordReminder = (string) $firstSongId === (string) $clip->id;
        }
        $lyricTemplates = \App\Services\Reels\ReelTemplates::available($clip, $audioAsset, $this->settings);

        $watermark = app(\App\Services\Reels\ReelWatermark::class);
        $reelWatermarkPaid = $audioAsset && $watermark->hasCompletedPurchase((string) $request->user()->id);
        $reelWatermarkDefaults = $watermark->defaults($request->user());

        return view('pages.studio.index', compact('showGooglePasswordReminder','reelDailyUsed','songCoverState','coverNewCost','coverSpendable','clip', 'fileRetention', 'latestJob', 'failurePresentation', 'audioAsset', 'coverAsset', 'uploadedVideo', 'uploadedVideoEnabled', 'reel', 'reelJob', 'coverJob', 'audioJob', 'regenerationCost', 'regenerationSpendable', 'lyricTemplates', 'reelWatermarkPaid', 'reelWatermarkDefaults'));
    }

    public function dismissPasswordReminder(Request $request, Clip $clip)
    {
        $this->authorize('view', $clip);
        abort_unless((string) $clip->user_id === (string) $request->user()->id, 403);
        \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
            $user = \App\Services\AccountWriteGuard::lock((string) $request->user()->id);
            if (! $user->password_reminder_dismissed_at) {
                $user->forceFill(['password_reminder_dismissed_at' => now()])->save();
            }
        });

        return $request->expectsJson() ? response()->json(['dismissed' => true]) : redirect()->route('studio.show', $clip);
    }

    public function featurePermission(Request $request, Clip $clip, \App\Services\LegalSettings $legal)
    {
        abort_unless($legal->enabled(), 404);
        abort_unless((string) $clip->user_id === (string) $request->user()->id, 403);
        $data = $request->validate(['allow_shrang_feature' => ['required', 'boolean']]);
        $clip->allow_shrang_feature = $data['allow_shrang_feature'];
        $clip->save();

        return back()->with('success', __('ui.legal.permission_saved'));
    }

    public function shareLink(Request $request, Clip $clip, \App\Services\ClipShareService $shares)
    {
        $this->authorize('view', $clip);
        $url = $shares->ownerUrl($clip);
        $response = $request->expectsJson() ? response()->json(['url' => $url]) : redirect()->to($url);

        return $response->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function stopSharing(Clip $clip, \App\Services\ClipShareService $shares): RedirectResponse
    {
        $this->authorize('update', $clip);
        $shares->stop($clip, $this->mediaStorage, $this->settings);

        return redirect()->route('studio.show', $clip)->with('success', __('ui.sharing.stopped'));
    }

    public function rename(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('update', $clip);
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
        ]);
        $clip->update(['title' => $validated['title']]);

        return redirect()->route('studio.show', $clip)->with('success', __('ui.notices_labels.clip_clip_renamed'));
    }

    public function destroy(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('delete', $clip);
        if (! $this->mediaStorage->deleteClipAssets($clip)) {
            return redirect()->route('studio.show', $clip)
                ->with('error', __('ui.notices_labels.clip_clip_deletion_was_stopped_because_one'));
        }
        $clip->generationJobs()->delete();
        $clip->delete();

        return redirect()->route('dashboard')->with('success', __('ui.notices_labels.clip_clip_deleted'));
    }
}
