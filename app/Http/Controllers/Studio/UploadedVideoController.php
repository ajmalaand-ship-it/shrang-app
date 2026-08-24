<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Models\Clip;
use App\Models\MediaAsset;
use App\Services\AdminSettingsService;
use App\Services\MediaStorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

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
                ->with('error', 'Video upload is currently disabled.');
        }

        $maxMb = (int) $this->settings->get('upload_video_max_mb', 100);
        if ($maxMb < 1) {
            $maxMb = 100;
        }
        $maxKb = $maxMb * 1024;

        $formatsRaw = (string) $this->settings->get('upload_video_formats', 'mp4,mov,webm');
        $formats = array_filter(array_map(fn ($x) => strtolower(trim($x)), explode(',', $formatsRaw)));
        if (empty($formats)) {
            $formats = ['mp4', 'mov', 'webm'];
        }
        $mimes = implode(',', $formats);

        $request->validate([
            'video_file' => [
                'required',
                'file',
                "mimes:{$mimes}",
                "max:{$maxKb}",
            ],
        ]);

        $file = $request->file('video_file');
        $ext = strtolower($file->getClientOriginalExtension());
        $filename = 'uploaded-videos/'.$clip->id.'-'.Str::random(8).'.'.$ext;

        $storageDisk = $this->mediaStorage->diskForVisibility($clip->visibility);
        Storage::disk($storageDisk)->putFileAs(
            'uploaded-videos',
            $file,
            basename($filename)
        );

        if (! Storage::disk($storageDisk)->exists($filename)) {
            return redirect()->route('studio.show', $clip)
                ->with('error', 'Video upload failed. File could not be saved. Please try again.');
        }
        $storedPath = Storage::disk($storageDisk)->path($filename);
        $probe = new Process([
            '/usr/bin/ffprobe', '-v', 'error', '-select_streams', 'v:0',
            '-show_entries', 'stream=width,height:format=duration', '-of', 'json', $storedPath,
        ]);
        $probe->setTimeout(15);
        $probe->run();
        $probeData = $probe->isSuccessful() ? json_decode($probe->getOutput(), true) : null;
        $width = (int) ($probeData['streams'][0]['width'] ?? 0);
        $height = (int) ($probeData['streams'][0]['height'] ?? 0);
        $duration = (float) ($probeData['format']['duration'] ?? 0);
        if ($width <= 0 || $height <= 0 || $duration <= 0) {
            Storage::disk($storageDisk)->delete($filename);

            return redirect()->route('studio.show', $clip)->with('error', 'Video upload failed media validation.');
        }

        // Only one active uploaded video per clip.
        MediaAsset::where('clip_id', $clip->id)
            ->where('type', 'uploaded_video')
            ->update(['is_primary' => false, 'lifecycle_status' => 'retired']);

        MediaAsset::create([
            'clip_id' => $clip->id,
            'user_id' => $request->user()->id,
            'type' => 'uploaded_video',
            ...$this->mediaStorage->canonicalAssetAttributes($clip, $filename),
            'mime_type' => $file->getMimeType(),
            'width' => $width,
            'height' => $height,
            'duration_seconds' => (int) round($duration),
            'is_primary' => true,
            'is_temp' => false,
        ]);

        return redirect()->route('studio.show', $clip)
            ->with('success', 'Video uploaded successfully.');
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
            ->with('success', 'Uploaded video removed.');
    }
}
