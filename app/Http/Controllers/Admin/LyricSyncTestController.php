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

    private function headers(): array
    {
        return ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer'];
    }
}
