<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Models\Clip;
use App\Models\MediaAsset;
use App\Rules\SafeMediaFilename;
use App\Services\AdminSettingsService;
use App\Services\MediaStorageService;
use App\Services\UploadedMediaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class UploadedVideoController extends Controller
{
    public function __construct(private readonly AdminSettingsService $settings, private readonly MediaStorageService $mediaStorage) {}

    /**
     * Upload a user video to be used as the visual layer of a reel.
     * Mirrors CoverController::upload. Stores as MediaAsset type "uploaded_video".
     * Audio is NOT taken from this video; final reel audio is the clip audio.
     */
    public function upload(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('update', $clip);

        if (! $this->settings->get('upload_video_enabled', true)) {
            return redirect()->route('studio.show', $clip)
                ->with('error', __('ui.notices_labels.uploadedvideo_video_upload_is_currently_disabled'));
        }

        $maxKb = app(\App\Services\UploadPolicy::class)->videoMaxMb() * 1024;

        $formatsRaw = (string) $this->settings->get('upload_video_formats', 'mp4,mov,webm');
        $formats = array_filter(array_map(fn ($x) => strtolower(trim($x)), explode(',', $formatsRaw)));
        if (empty($formats)) {
            $formats = ['mp4', 'mov', 'webm'];
        }
        $formats = array_values(array_intersect($formats, ['mp4', 'mov', 'webm']));
        $mimes = implode(',', $formats);

        $request->validate([
            'video_file' => [
                'required',
                'file',
                new SafeMediaFilename($formats),
                "mimes:{$mimes}",
                "max:{$maxKb}",
            ],
        ]);

        try {
            app(UploadedMediaService::class)->store($clip, $request->file('video_file'), 'uploaded_video');
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            return redirect()->route('studio.show', $clip)
                ->with('error', __('ui.notices_labels.uploadedvideo_video_upload_failed_please_try_again'));
        }

        return redirect()->route('studio.show', $clip)
            ->with('reel_video_selected', true)
            ->with('success', __('ui.notices_labels.uploadedvideo_video_uploaded_successfully'));
    }

    /**
     * Delete the current uploaded video for this clip (file + DB row).
     */
    public function destroy(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('update', $clip);

        $assets = MediaAsset::where('clip_id', $clip->id)
            ->where('type', 'uploaded_video')
            ->get();

        foreach ($assets as $asset) {
            if ($asset->storage_key) {
                $this->mediaStorage->deleteAsset($asset);
            }
        }

        return redirect()->route('studio.show', $clip)
            ->with('success', __('ui.notices_labels.uploadedvideo_uploaded_video_removed'));
    }
}
