<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Services\LanguageService;
use App\Services\PromptService;
use App\Services\SongVoices;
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

    public function returnToStudio(Clip $clip)
    {
        $this->authorize('view',$clip);
        return to_route('studio.show',$clip);
    }

    public function show(Request $request, Clip $clip): View|\Illuminate\Http\RedirectResponse
    {
        $this->authorize('view', $clip);
        if ($request->user()->isAdmin() && $request->user()->id === $clip->user_id && isset($clip->ai_metadata['studio_draft'])) {
            return to_route('studio.show',$clip->ai_metadata['studio_draft']);
        }
        if ($clip->filesUnavailable()) {
            return view('pages.studio.expired', compact('clip'));
        }
        $playerLink = $clip->publicPlayerLink();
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
        $newStudio = \App\Services\StudioAccess::enabled($request->user());
        $finishedReels = $clip->mediaAssets()->finishedReels()
            ->when(!$newStudio, fn ($query) => $query->where('is_primary', false))
            ->latest()->latest('id')->get();
        $reelJob = $clip->generationJobs()
            ->where('job_class', \App\Jobs\GenerateReelJob::class)
            ->orderByRaw("CASE WHEN status IN ('pending', 'running') THEN 0 ELSE 1 END")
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
        $canSetAdminSongVisibility = app(\App\Services\AdminSongPublication::class)->enabled()
            && (string) $request->user()->id === (string) $clip->user_id
            && app(\App\Services\AdminSongPublication::class)->ownedSongs($request->user())->whereKey($clip->id)->exists();
        $reelDailyLimit = app(\App\Services\ReelDailyLimit::class)->forUser($request->user());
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
        $songStyle = $songVoice = null;
        $automaticChoice=null;
        $versionStyle = '';
        if ($audioAsset?->type === 'song_audio') {
            $jobs = $clip->generationJobs()->where('status','done');
            if ($audioAsset->generation_job_id && $request->user()->isAdmin()) {
                $jobs->whereIn('job_class',[GenerateSongJob::class,\App\Services\StudioPreview::class]);
            } else $jobs->where('job_class',GenerateSongJob::class);
            if ($audioAsset->generation_job_id) {
                $jobs->whereKey($audioAsset->generation_job_id);
            }
            $sources = $jobs->limit(2)->get(['request_metadata', 'retry_request']);
            if ($sources->count() === 1) {
                $source = $sources->first();
                if ($request->user()->isAdmin() && !empty($source->request_metadata['studio_preview'])) {
                    $source->request_metadata=[...$source->request_metadata,...\App\Services\StudioPreview::identity($clip,$audioAsset)];
                }
                $style = $source->request_metadata['style'] ?? $source->retry_request['input']['style'] ?? null;
                $automaticChoice=$source->request_metadata['automatic']??null;
                $versionStyle = PromptService::styleForReuse($style ?? '', $request->user(), $clip->language);
                if ($style === 'recitation') {
                    $songStyle = PromptService::canRecite($request->user(), $clip->language) ? __('ui.music_style_labels.ps_recitation') : null;
                } elseif (is_string($style) && trim($style) !== '') {
                    $label = app(PromptService::class)->getStylesForLanguage($clip->language)[$style] ?? $style;
                    $key = app(PromptService::class)->styleTranslation($clip->language, $style);
                    $songStyle = $key ? __($key) : $label;
                }
                $voice = $source->request_metadata['voice'] ?? $source->retry_request['input']['voice'] ?? null;
                if (is_string($voice) && SongVoices::normalize($voice) !== SongVoices::DEFAULT) {
                    $songVoice = __('ui.voices.options.'.SongVoices::normalize($voice).'.0');
                }
            }
        }

        $lyricTemplates = \App\Services\Reels\ReelTemplates::available($clip, $audioAsset, $this->settings, $request->user());

        $watermark = app(\App\Services\Reels\ReelWatermark::class);
        $reelWatermarkPaid = $audioAsset && $request->user()->hasPaidAccess();
        $reelWatermarkDefaults = $watermark->defaults($request->user());

        return view('pages.studio.index', compact('automaticChoice','versionStyle','newStudio','finishedReels', 'songStyle', 'songVoice', 'playerLink', 'showGooglePasswordReminder','canSetAdminSongVisibility','reelDailyLimit','songCoverState','coverNewCost','coverSpendable','clip', 'latestJob', 'failurePresentation', 'audioAsset', 'coverAsset', 'uploadedVideo', 'uploadedVideoEnabled', 'reel', 'reelJob', 'audioJob', 'regenerationCost', 'regenerationSpendable', 'lyricTemplates', 'reelWatermarkPaid', 'reelWatermarkDefaults'));
    }

    public function reuseLyrics(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('view', $clip);
        abort_if($clip->isNarration(), 404);
        $language = $this->reuseLanguage($clip);
        abort_if($language === null, 404);

        $full = [];
        if ($request->boolean('full_song')) {
            $audio = $clip->mediaAssets()->where('type', 'song_audio')->where('is_primary', true)
                ->where('lifecycle_status', 'ready')->firstOrFail();
            abort_unless($this->settings->threeMinuteAllowed($language)
                && app(\App\Services\SongLengthResolver::class)->forAudio($audio) === 60, 404);

            $jobs = $clip->generationJobs()->where('job_class', GenerateSongJob::class)->where('status', 'done');
            if ($audio->generation_job_id) {
                $jobs->whereKey($audio->generation_job_id);
            }
            $source = $jobs->latest()->first();
            $input = ($source?->request_metadata ?? []) + ($source?->retry_request['input'] ?? []);
            $full = [
                'song_length' => 180,
                'style' => PromptService::styleForReuse($input['style'] ?? null, $request->user(), $language),
                'voice' => SongVoices::normalize($input['voice'] ?? null),
                'creative_direction' => $input['creative_direction'] ?? '',
                '_progress_step' => 6,
            ];
        }

        return to_route('create', ['lang' => $language])->with('studio_source', $clip->id)->withInput($full + [
            'lyrics' => $clip->lyrics_input,
            'language' => $language,
            'mode' => 'song',
            '_progress_step' => 3,
            '_studio_reuse' => true,
        ]);
    }

    private function reuseLanguage(Clip $clip): ?string
    {
        $language = $clip->language === 'fa' ? 'fa_af' : $clip->language;

        return $clip->status === 'ready' && trim($clip->lyrics_input ?? '') !== ''
            && in_array($language, LanguageService::GENERATION, true) ? $language : null;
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

    public function changeAdminSongVisibility(Request $request, Clip $clip, \App\Services\AdminSongPublication $publication): RedirectResponse
    {
        $this->authorize('update', $clip);
        $data = $request->validate(['visibility' => 'required|in:private,public']);
        abort_unless($request->user()->id === $clip->user_id, 403);
        $publication->setVisibility($clip, $data['visibility'], $request->user());

        return back();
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
