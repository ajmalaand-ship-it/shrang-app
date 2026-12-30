<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Models\Clip;
use App\Services\StudioChange;
use App\Models\MediaAsset;
use App\Services\CoverSelectionService;
use App\Services\SongCoverService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class CoverSelectionController extends Controller
{
    public function automatic(Request $request, Clip $clip)
    {
        $this->authorize('generateCover', $clip);

        if (StudioChange::enabled($clip)) {
            $job = \Illuminate\Support\Facades\DB::transaction(function () use ($clip) {
                \App\Services\AccountWriteGuard::lock($clip->user_id);
                if ($pending = StudioChange::active($clip,true)) return $pending;
                $job = app(SongCoverService::class)->recover($clip);
                if ($job->wasRecentlyCreated) StudioChange::attach($job,$clip,'cover');
                return $job;
            });
            return redirect(StudioChange::destination($job));
        }
        return redirect()->route('progress.show' , app(SongCoverService::class)->recover($clip));
    }

    public function preview(Request $request, Clip $clip, MediaAsset $asset)
    {
        $this->authorize('view', $clip);
        abort_unless($asset->clip_id === $clip->id && $asset->type === 'cover_image' && in_array($asset->lifecycle_status, ['ready', 'retired'], true), 404);
        abort_unless(Storage::disk($asset->storage_disk)->exists($asset->storage_key), 404);

        $width = $request->integer('width');
        if (in_array($width, \App\Services\CardCover::WIDTHS, true)) {
            $key = \App\Services\CardCover::key($asset, $width);
            if (\App\Services\CardCover::disk()->exists($key)) {
                return \App\Services\CardCover::response($request, $key, false);
            }
        }

        return response()->file(Storage::disk($asset->storage_disk)->path($asset->storage_key), ['Content-Type' => $asset->mime_type ?? 'image/png', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function use(Request $request, Clip $clip, MediaAsset $asset)
    {
        $this->authorize('update', $clip);
        if ($pending = StudioChange::active($clip)) return redirect(StudioChange::destination($pending));
        app(CoverSelectionService::class)->use($clip, $asset);

        return redirect()->to(route('studio.show', $clip).'#studio-cover');
    }

    public function keep(Request $request, Clip $clip, MediaAsset $asset)
    {
        $this->authorize('update', $clip);
        if ($pending = StudioChange::active($clip)) return redirect(StudioChange::destination($pending));
        app(CoverSelectionService::class)->keep($clip, $asset);

        return redirect()->to(route('studio.show',$clip).'#studio-cover');
    }
}
