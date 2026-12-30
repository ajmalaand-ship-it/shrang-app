<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateReelJob;
use App\Models\Clip;
use App\Services\Reels\ReelScenes;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\GenerationBillingService;
use App\Services\AccountWriteGuard;
use App\Services\AdminSettingsService;
use App\Services\GenerationFailureDiagnostics;
use App\Services\GenerationTerminalService;
use App\Services\MediaStorageService;
use App\Services\PaidSubmissionService;
use App\Services\Reels\ReelTemplates;
use App\Services\Reels\ReelWatermark;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ReelController extends Controller
{
    public function __construct(private readonly GenerationBillingService $billing, private readonly MediaStorageService $mediaStorage) {}

    public function sample(Request $request, Clip $clip, string $style)
    {
        $this->authorize('view', $clip);
        abort_unless(\App\Services\StudioAccess::enabled($request->user()) && !$clip->filesUnavailable()
            && isset(ReelScenes::styles($clip, $request->user()->isAdmin(), app(\App\Services\AdminSettingsService::class))[$style]), 404);

        return response()->file(resource_path("reels/samples/$style.mp4"), [
            'Content-Type'=>'video/mp4', 'Cache-Control'=>'private, no-store', 'X-Robots-Tag'=>'noindex',
        ]);
    }

    public function store(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('generateReel', $clip);
        // Check audio exists
        $audioAsset = MediaAsset::where('clip_id', $clip->id)
            ->whereIn('type', ['song_audio', 'bed_audio', 'uploaded_audio'])
            ->where('is_primary', true)
            ->where('lifecycle_status', 'ready')
            ->first();
        if (! $audioAsset) {
            return redirect()->route('studio.show', $clip)
                ->with('error', __('ui.notices_labels.reel_audio_is_not_ready_yet_please'));
        }
        $audioPath = Storage::disk($audioAsset->storage_disk)->path($audioAsset->storage_key);
        if (! file_exists($audioPath)) {
            return redirect()->route('studio.show', $clip)
                ->with('error', __('ui.notices_labels.reel_audio_file_is_missing_from_storage'));
        }
        // Get cover path if exists
        $coverAsset = MediaAsset::where('clip_id', $clip->id)
            ->where('type', 'cover_image')
            ->where('is_primary', true)
            ->where('lifecycle_status', 'ready')
            ->first();
        $coverPath = null;
        if ($coverAsset && $coverAsset->storage_key) {
            $possiblePath = Storage::disk($coverAsset->storage_disk)->path($coverAsset->storage_key);
            if (file_exists($possiblePath)) {
                $coverPath = $possiblePath;
            }
        }
        // Phase 9: optional "create reel from uploaded video".
        $source = (string) $request->input('source', 'cover');
        $videoPath = null;
        if ($source === 'uploaded_video') {
            $videoAsset = MediaAsset::where('clip_id', $clip->id)
                ->where('type', 'uploaded_video')
                ->where('is_primary', true)
                ->where('lifecycle_status', 'ready')
                ->first();
            if (! $videoAsset || ! $videoAsset->storage_key) {
                return redirect()->route('studio.show', $clip)
                    ->with('error', __('ui.notices_labels.reel_no_uploaded_video_found_please_upload'));
            }
            $possibleVideo = Storage::disk($videoAsset->storage_disk)->path($videoAsset->storage_key);
            if (! file_exists($possibleVideo)) {
                return redirect()->route('studio.show', $clip)
                    ->with('error', __('ui.notices_labels.reel_uploaded_video_file_is_missing_from'));
            }
            $videoPath = $possibleVideo;
            $template = 'uploaded_video_basic';
        } else {
            $templates = ReelTemplates::available($clip, $audioAsset, app(AdminSettingsService::class), $request->user());
            $template = $request->input('template', array_key_first($templates));
            if (! is_string($template) || ! isset($templates[$template])) {
                return redirect()->route('studio.show', $clip)
                    ->withErrors(['reel' => __('ui.validation_messages.this_reel_template_is_unavailable_for_this')]);
            }
        }

        $existing = GenerationJob::query()
            ->where('clip_id', $clip->id)
            ->where('job_class', GenerateReelJob::class)
            ->whereIn('status', ['pending', 'running'])
            ->latest()->first();

        if ($existing) {
            return redirect()->route('progress.show', $existing);
        }

        $quote = [];
        if (isset(ReelScenes::PRICES[$template])) {
            $fresh = $template !== 'music_video' && $request->boolean('new_scenes');
            $quote = $coverPath ? ReelScenes::quote($clip, $template, $coverAsset->id, $audioAsset->id, $fresh, $request->attributes->get('recovery_origin')) : [];
            if ($request->attributes->has('recovery_origin') && in_array($template,['story_reel','music_video',ReelScenes::WIDE],true)
                && $quote && $quote['scene_quote'] < $request->integer('scene_quote')) {
                $request->merge(['scene_quote'=>$quote['scene_quote']]);
            }
            if (!$quote || (string) $request->input('scene_quote') !== (string) $quote['scene_quote']) {
                return back()->withErrors(['reel' => __('scenes.changed')]);
            }
        }

        $watermark = app(ReelWatermark::class);
        $selection = $watermark->submitted($request);
        $fields = \App\Services\Reels\ReelHeader::FIELDS;
        $opening = $request->validate(array_fill_keys($fields, ['nullable', 'string', 'max:60']), [],
            array_combine($fields, array_map(fn (string $field) => __('reel_photo.'.$field), $fields)));
        $interfaceLocale = $request->attributes->get('reel_interface_locale', app()->getLocale());
        // Create generation job record
        $genJob = \Illuminate\Support\Facades\DB::transaction(function () use ($request, $template, $source, $selection, $opening, $interfaceLocale, $clip, $quote) {
            \App\Services\AccountWriteGuard::lock((string) $request->user()->id);
            $audioJob = $clip->generationJobs()->whereIn('job_class', [\App\Jobs\GenerateSongJob::class, \App\Jobs\GenerateBedMusicJob::class])
                ->whereIn('status', ['pending', 'running'])->latest()->first();
            if ($audioJob) {
                return $audioJob;
            }

            return app(PaidSubmissionService::class)->claim(
                $request, ['template' => $template, 'source' => $source, ...$selection, ...$opening, ...$quote, 'interface_locale' => $interfaceLocale], GenerateReelJob::class, $clip, [GenerateReelJob::class],
            );
        });
        if (! $genJob->wasRecentlyCreated) {
            return redirect()->route('progress.show', $genJob);
        }
        if ($quote) {
            $genJob->update(['request_metadata' => [...($genJob->request_metadata ?? []), 'scene_style' => $template]]);
        }
        $billing = $this->billing->checkAndReserve($request->user(), 'reel', $genJob->id, overrideCost: $quote['scene_quote'] ?? null);
        if (! $billing['ok']) {
            $code = $billing['error_code'] ?? 'billing_reservation_error';
            app(GenerationTerminalService::class)->fail($genJob->id, 'billing_reservation_failed', null,
                GenerationFailureDiagnostics::make($code, $code, 0));

            return redirect()->route('studio.show', $clip)
                ->with('generation_error_help', \App\Services\GenerationErrorCatalog::helpUrl($code))
                ->withErrors(['credits' => $billing['message']]);
        }
        try {
            if ($selection) {
                AccountWriteGuard::generationOutput($genJob->id, function () use ($selection, $genJob): void {
                    $owner = User::findOrFail($genJob->user_id);
                    if (array_key_exists(ReelWatermark::CHOICE, $owner->getAttributes())
                        && $owner->hasPaidAccess()) {
                        $owner->forceFill(array_intersect_key($selection, array_flip([ReelWatermark::CHOICE, ReelWatermark::NAME])))->save();
                    }
                });
            }
            GenerateReelJob::dispatch($clip->id, $genJob->id, [
                'user_id' => $request->user()->id, 'audio_path' => $audioPath, 'cover_path' => $coverPath,
                'cover_deadline' => !$coverPath && !$videoPath && $audioAsset->type === 'song_audio'
                    ? now()->addMinute()->timestamp : null,
                'video_path' => $videoPath, 'template' => $template, 'audio_asset_id' => $audioAsset->id,
            ])->onConnection($template === ReelScenes::WIDE ? 'wide' : null)
                ->onQueue($template === ReelScenes::WIDE ? 'wide-reels'
                    : ($quote || isset(ReelTemplates::PICTURE[$template]) ? 'cover-generation' : 'default'));
        } catch (\Throwable) {
            app(GenerationTerminalService::class)->fail($genJob->id, 'queue_dispatch_failed');

            return redirect()->route('progress.show', $genJob);
        }

        return redirect()->route('progress.show', $genJob);
    }

    public function destroy(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('update', $clip);

        $id = $request->validate(['reel_id' => 'sometimes|required|string'])['reel_id'] ?? null;
        $asset = $clip->mediaAssets()->finishedReels()
            ->when($id !== null, fn ($q) => $q->whereKey($id), fn ($q) => $q->where('is_primary', true))
            ->firstOrFail();
        $this->mediaStorage->deleteAsset($asset);

        return redirect()->route('studio.show', $clip)
            ->with('success', __('ui.notices_labels.reel_reel_video_removed'));
    }
}
