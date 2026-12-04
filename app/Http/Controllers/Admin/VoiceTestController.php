<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\VoiceTestExperiment;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class VoiceTestController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow'];

    public function index(Request $request, VoiceTestExperiment $test)
    {
        $results = $test->results($request->user());

        return response()->view('pages.admin.voice-test', [
            'languages' => collect($results['takes'] ?? [])->groupBy('language', preserveKeys: true),
            'votes' => $test->votes($request->user()),
            'ratings' => VoiceTestExperiment::RATINGS,
            'calls' => $results['calls'] ?? 0,
            'cap' => $results['cap'] ?? 36,
        ], headers: self::HEADERS);
    }

    public function audio(Request $request, string $take, VoiceTestExperiment $test)
    {
        return response()->file($test->audio($request->user(), $take), [
            ...self::HEADERS, 'Content-Type' => 'audio/mpeg',
        ]);
    }

    public function vote(Request $request, string $take, VoiceTestExperiment $test)
    {
        $input = $request->validate([
            'rating' => ['required', Rule::in(array_keys(VoiceTestExperiment::RATINGS))],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $test->vote($request->user(), $take, $input['rating'], $input['note'] ?? null);

        return redirect(route('admin.voice-test.index').'#'.$take, 303)->with('success', 'Voice test vote saved.');
    }
}
