<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateCoverImageJob;
use App\Models\Clip;
use App\Services\StudioChange;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Rules\SafeMediaFilename;
use App\Services\GenerationBillingService;
use App\Services\MediaStorageService;
use App\Services\PaidSubmissionService;
use App\Services\UploadedMediaService;
use App\Services\UploadPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class CoverController extends Controller
{
    public function __construct(
        private readonly GenerationBillingService $billing,
        private readonly MediaStorageService $mediaStorage,
    ) {}

    public function upload(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('update', $clip);
        if ($pending = StudioChange::active($clip)) return redirect(StudioChange::destination($pending));
        $request->validate([
            'cover_file' => [
                'required',
                'file',
                new SafeMediaFilename(['jpg', 'jpeg', 'png', 'webp']),
                'mimes:jpg,jpeg,png,webp',
                'max:'.UploadPolicy::COVER_MAX_KB,
            ],
        ]);
        try {
            app(UploadedMediaService::class)->store($clip, $request->file('cover_file'), 'cover_image');
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            return redirect()->route('studio.show', $clip)
                ->with('error', __('ui.notices_labels.cover_cover_upload_failed_please_try_again'));
        }

        return redirect()->route('studio.show', $clip)
            ->with('success', __('ui.notices_labels.cover_cover_image_uploaded_successfully'));
    }

    public function store(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('generateCover', $clip);
        if ($pending = StudioChange::active($clip)) return redirect(StudioChange::destination($pending));
        $validated = $request->validate([
            'style' => ['nullable', 'string', 'in:painting,watercolor,illustration,photo_like,minimal,folk_art,artistic,photo,poetic,cultural,cinematic,dramatic'],
            'mood' => ['nullable', 'string', 'in:warm,calm,sad,joyful,dramatic,night,romantic,hopeful,patriotic,mystical'],
            'visual_direction' => ['nullable', 'string', 'max:500'],
            'text_on_cover' => ['nullable', 'string', 'in:none'],
            'quoted_cost' => ['nullable','integer','min:0'],
        ]);

        $cost = app(\App\Services\AdminSettingsService::class)->newCoverCost();
        if (isset($validated['quoted_cost']) && (int)$validated['quoted_cost'] !== $cost) {
            throw ValidationException::withMessages(['quoted_cost'=>__('ui.covers.price_changed')]);
        }
        // Prevent duplicate cover jobs: if one is already pending/running for this clip, don't start another.
        $existing = GenerationJob::where('clip_id', $clip->id)
            ->where('job_class', GenerateCoverImageJob::class)
            ->whereIn('status', ['pending', 'running'])
            ->latest()->first();

        if ($existing) {
            return redirect()->route('progress.show', $existing);
        }

        $claim = fn () => app(PaidSubmissionService::class)->claim(
            $request, $validated, GenerateCoverImageJob::class, $clip, [GenerateCoverImageJob::class],
        );
        $generationJob = StudioChange::enabled($clip) ? \Illuminate\Support\Facades\DB::transaction(function () use ($clip,$claim) {
            \App\Services\AccountWriteGuard::lock($clip->user_id);
            if ($active = StudioChange::active($clip,true)) return $active;
            $job = $claim();
            if ($job->wasRecentlyCreated) StudioChange::attach($job,$clip,'cover');
            return $job;
        }) : $claim();
        if (! $generationJob->wasRecentlyCreated) {
            if (isset($generationJob->request_metadata['studio_change'])) return redirect(StudioChange::destination($generationJob));
            return redirect()->route('progress.show', $generationJob);
        }

        $generationJob->update(['request_metadata'=>[...($generationJob->request_metadata??[]),'cover_mode'=>'paid_new']]);
        $billing = $this->billing->checkAndReserve($request->user(), 'cover', $generationJob->id, null, $cost);

        if (! $billing['ok']) {
            $generationJob->delete();

            return redirect()->route('studio.show', $clip)
                ->with('generation_error_help', \App\Services\GenerationErrorCatalog::helpUrl($billing['error_code'] ?? 'billing_reservation_error'))
                ->withErrors(['credits' => $billing['message']]);
        }

        $songInput = $clip->generationJobs()->where('job_class', \App\Jobs\GenerateSongJob::class)->latest()->first()?->retry_request['input'] ?? [];

        try {
            GenerateCoverImageJob::dispatch($clip->id, [
                'user_id' => $request->user()->id,
                'generation_job_id' => $generationJob->id,
                'title' => $clip->title,
                'lyrics' => $clip->lyrics_input,
                'language' => $clip->language,
                'style' => $validated['style'] ?? 'artistic',
                'mood' => $validated['mood'] ?? '',
                'visual_direction' => $validated['visual_direction'] ?? '',
                'text_on_cover' => 'none',
                'song_style' => $songInput['style'] ?? '',
                'sound_description' => $songInput['creative_direction'] ?? '',
            ])->onQueue('cover-generation')->afterCommit();

        } catch (\Throwable) {
            app(\App\Services\GenerationTerminalService::class)->fail($generationJob->id, 'queue_dispatch_failed');
        }

        return redirect()->route('progress.show', $generationJob);
    }

    public function destroy(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('update', $clip);
        if ($pending = StudioChange::active($clip)) return redirect(StudioChange::destination($pending));

        $assets = MediaAsset::where('clip_id', $clip->id)
            ->where('type', 'cover_image')
            ->get();

        foreach ($assets as $asset) {
            if ($asset->storage_key) {
                $this->mediaStorage->deleteAsset($asset);
            }
        }

        $clip->update(['cover_image_key' => null]);

        return redirect()->route('studio.show', $clip)
            ->with('success', __('ui.notices_labels.cover_cover_image_removed'));
    }
}
