<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\LyricSyncExperiment;
use Illuminate\Http\Request;

final class LyricSyncTestController extends Controller
{
    public function index(Request $request, LyricSyncExperiment $experiment)
    {
        return response()->view('pages.admin.lyric-sync-test', [
            'songs' => $experiment->songs($request->user()),
            'votes' => $experiment->votes($request->user()),
        ])->withHeaders($this->headers());
    }

    public function audio(Request $request, string $song, LyricSyncExperiment $experiment)
    {
        return response()->file($experiment->audio($request->user(), $song), [
            ...$this->headers(), 'Content-Type' => 'audio/wav',
            'Content-Disposition' => 'inline; filename="'.$song.'.wav"',
        ]);
    }

    public function vote(Request $request, string $song, LyricSyncExperiment $experiment)
    {
        $input = $request->validate(['method' => 'required|in:A,B,C']);
        $experiment->vote($request->user(), $song, $input['method']);

        return redirect(route('admin.lyric-sync-test.index').'#'.$song)->with('success', 'Lyric sync vote saved.');
    }

    public function reelProof(Request $request, string $renderer, LyricSyncExperiment $experiment)
    {
        return response()->file($experiment->reelProof($request->user(), $renderer), [
            ...$this->headers(), 'Content-Type' => 'video/mp4',
        ]);
    }

    public function lyricWavePreview(Request $request, string $song, LyricSyncExperiment $experiment)
    {
        return response()->file($experiment->lyricWavePreview($request->user(), $song), [
            ...$this->headers(), 'Content-Type' => 'video/mp4',
        ]);
    }

    public function templatePreview(Request $request, string $song, string $template, LyricSyncExperiment $experiment)
    {
        return response()->file($experiment->templatePreview($request->user(), $song, $template), [
            ...$this->headers(), 'Content-Type' => 'video/mp4',
        ]);
    }

    public function legacyComparison(Request $request, string $phase, LyricSyncExperiment $experiment)
    {
        return response()->file($experiment->legacyComparison($request->user(), $phase), [
            ...$this->headers(), 'Content-Type' => 'video/mp4',
        ]);
    }

    public function designStill(Request $request, string $still, LyricSyncExperiment $experiment)
    {
        return response()->file($experiment->designStill($request->user(), $still), [
            ...$this->headers(), 'Content-Type' => 'image/png',
        ]);
    }

    public function watermarkPreview(Request $request, string $mode, LyricSyncExperiment $experiment)
    {
        return response()->file($experiment->watermarkPreview($request->user(), $mode), [
            ...$this->headers(), 'Content-Type' => 'video/mp4',
        ]);
    }

    private function headers(): array
    {
        return ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer'];
    }
}
