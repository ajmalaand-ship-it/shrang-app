<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateCoverImageJob;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Services\GenerationBillingService;
use App\Services\MediaStorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CoverController extends Controller
{
    public function __construct(
        private readonly GenerationBillingService $billing,
        private readonly MediaStorageService $mediaStorage,
    ) {}

    public function upload(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('update', $clip);
        $request->validate([
            'cover_file' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ]);
        $file = $request->file('cover_file');
        $ext = $file->getClientOriginalExtension();
        $filename = 'covers/'.$clip->id.'-'.Str::random(8).'.'.strtolower($ext);
        $storageDisk = $this->mediaStorage->diskForVisibility($clip->visibility);
        Storage::disk($storageDisk)->putFileAs(
            'covers',
            $file,
            basename($filename)
        );
        if (! Storage::disk($storageDisk)->exists($filename)) {
            return redirect()->route('studio.show', $clip)
                ->with('error', 'Cover upload failed. File could not be saved. Please try again.');
        }
        $dimensions = getimagesize(Storage::disk($storageDisk)->path($filename));
        if (! is_array($dimensions)) {
            Storage::disk($storageDisk)->delete($filename);

            return redirect()->route('studio.show', $clip)->with('error', 'Cover upload failed media validation.');
        }
        MediaAsset::where('clip_id', $clip->id)
            ->where('type', 'cover_image')
            ->update(['is_primary' => false, 'lifecycle_status' => 'retired']);
        MediaAsset::create([
            'clip_id' => $clip->id,
            'user_id' => $request->user()->id,
            'type' => 'cover_image',
            ...$this->mediaStorage->canonicalAssetAttributes($clip, $filename),
            'mime_type' => $file->getMimeType(),
            'width' => (int) $dimensions[0],
            'height' => (int) $dimensions[1],
            'is_primary' => true,
            'is_temp' => false,
            'metadata' => [
                'source' => 'upload',
            ],
        ]);
        $clip->update(['cover_image_key' => $filename]);

        return redirect()->route('studio.show', $clip)
            ->with('success', 'Cover image uploaded successfully.');
    }

    public function store(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('update', $clip);
        $validated = $request->validate([
            'style' => ['nullable', 'string', 'in:artistic,photo,poetic,cultural,cinematic,minimal,dramatic'],
            'mood' => ['nullable', 'string', 'in:calm,romantic,sad,hopeful,patriotic,mystical,joyful,dramatic'],
            'visual_direction' => ['nullable', 'string', 'max:500'],
            'text_on_cover' => ['nullable', 'string', 'in:none,title'],
        ]);

        // Prevent duplicate cover jobs: if one is already pending/running for this clip, don't start another.
        $existing = GenerationJob::where('clip_id', $clip->id)
            ->where('job_class', GenerateCoverImageJob::class)
            ->whereIn('status', ['pending', 'running'])
            ->exists();

        if ($existing) {
            return redirect()->route('studio.show', $clip)
                ->with('success', 'Cover generation is already in progress. Please wait for it to finish.');
        }

        $generationJob = GenerationJob::create([
            'clip_id' => $clip->id,
            'user_id' => $request->user()->id,
            'job_class' => GenerateCoverImageJob::class,
            'ai_provider' => 'gemini',
            'status' => 'pending',
            'credits_reserved' => 0,
        ]);

        $billing = $this->billing->checkAndReserve($request->user(), 'cover', $generationJob->id);

        if (! $billing['ok']) {
            $generationJob->delete();

            return redirect()->route('studio.show', $clip)
                ->withErrors(['credits' => $billing['message']]);
        }

        GenerateCoverImageJob::dispatch($clip->id, [
            'user_id' => $request->user()->id,
            'generation_job_id' => $generationJob->id,
            'title' => $clip->title,
            'lyrics' => $clip->lyrics_input,
            'language' => $clip->language,
            'style' => $validated['style'] ?? 'artistic',
            'mood' => $validated['mood'] ?? '',
            'visual_direction' => $validated['visual_direction'] ?? '',
            'text_on_cover' => $validated['text_on_cover'] ?? 'none',
        ])->onQueue('ai-generation');

        return redirect()->route('studio.show', $clip)
            ->with('success', 'Your cover image is being generated. This may take up to a minute. The page will update automatically.');
    }

    public function destroy(Request $request, Clip $clip): RedirectResponse
    {
        $this->authorize('update', $clip);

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
            ->with('success', 'Cover image removed.');
    }
}
