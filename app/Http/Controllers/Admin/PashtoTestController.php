<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\LyricSyncExperiment;
use App\Services\PashtoTestExperiment;
use Illuminate\Http\Request;

final class PashtoTestController extends Controller
{
    private const SCORES = ['Good' => 2, 'OK' => 1, 'Bad' => 0];

    private const VERSIONS = ['A' => "Today's Shrang", 'B' => 'Better prompt', 'C' => 'Better prompt + harakat'];

    private const HEADERS = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow'];

    public function __construct(
        private readonly string $sixtyDirectory = '/home/shrang/experiments/step14-simple-sixty',
    ) {}

    private function sixty(): PashtoTestExperiment
    {
        return new PashtoTestExperiment(app(LyricSyncExperiment::class), $this->sixtyDirectory);
    }

    private function threeMinutes(): PashtoTestExperiment
    {
        return new PashtoTestExperiment(app(LyricSyncExperiment::class), '/home/shrang/experiments/step14-three-minute');
    }

    public function threeMinuteAudio(Request $request)
    {
        return response()->file($this->threeMinutes()->audio($request->user(), 'three-minute', 'A'), [
            ...self::HEADERS, 'Content-Type' => 'audio/mpeg',
        ])->setPrivate();
    }

    public function threeMinuteRating(Request $request)
    {
        $test = $this->threeMinutes();
        $data = $test->results($request->user());
        abort_unless(($data['calls']['three-minute']['status'] ?? '') === 'ready', 404);
        $test->review($request->user(), 'marks', 'three-minute', $request->validate([
            'choice' => ['required', 'in:Good,OK,Bad'],
        ]));

        return redirect(route('admin.pashto-test.index').'#three-minute', 303);
    }

    public function index(Request $request, PashtoTestExperiment $test)
    {
        $data = $test->results($request->user());
        $sixty = $this->sixty();

        $sixtyData = $sixty->read('manifest.json');
        $ratings = $sixty->read('song-ratings.json');
        $listening = [];
        foreach ($sixtyData['poems'] ?? [] as $id => $poem) {
            $songs = $this->sixtySongs($sixtyData, $id, $ratings[$id] ?? []);
            $listening[$id] = ['poem' => $poem, 'songs' => $songs, 'result' => $this->sixtyResult($songs)];
        }

        return response()->view('pages.admin.pashto-test', [
            'data' => $data,
            'listening' => $listening,
            'threeMinute' => $this->threeMinutes()->read('manifest.json'),
            'threeMinuteRating' => $this->threeMinutes()->read('reviews.json')['marks']['three-minute']['choice'] ?? null,
            'reviews' => $test->read('reviews.json'),
        ], headers: self::HEADERS);
    }

    public function audio(Request $request, string $pair, string $side, PashtoTestExperiment $test)
    {
        return response()->file($test->audio($request->user(), $pair, $side), [
            ...self::HEADERS, 'Content-Type' => 'audio/mpeg',
            'Content-Disposition' => 'inline; filename="'.$side.'.mp3"',
        ]);
    }

    public function sixtyAudio(Request $request, string $slot)
    {
        return response()->file($this->sixty()->audio($request->user(), $slot, 'A'), [
            ...self::HEADERS, 'Content-Type' => 'audio/mpeg',
            'Content-Disposition' => 'inline; filename="'.$slot.'.mp3"',
        ])->setPrivate();
    }

    public function sixtySong(Request $request, string $poem, string $number)
    {
        $test = $this->sixty();
        $song = $this->sixtySongs($test->results($request->user()), $poem)[(int) $number] ?? abort(404);

        return response()->file($test->audio($request->user(), $song['slot'], 'A'), [
            ...self::HEADERS, 'Content-Type' => 'audio/mpeg',
            'Content-Disposition' => 'inline; filename="song-'.$number.'.mp3"',
        ])->setPrivate();
    }

    public function sixtyRating(Request $request, string $poem, string $number)
    {
        $test = $this->sixty();
        $data = $test->results($request->user());
        $song = $this->sixtySongs($data, $poem)[(int) $number] ?? abort(404);
        abort_unless($song['status'] === 'ready', 404);
        $input = $request->validate([
            'rating' => ['required', 'in:Good,OK,Bad'],
            'note' => ['nullable', 'string', 'max:250'],
        ]);

        $lock = fopen($test->directory().'/song-ratings.lock', 'c');
        abort_unless($lock, 503);
        try {
            abort_unless(flock($lock, LOCK_EX), 503);
            $ratings = $test->read('song-ratings.json');
            $ratings[$poem][$song['slot']] = $input;
            $test->write('song-ratings.json', $ratings);
        } finally {
            fclose($lock);
        }

        if ($request->expectsJson()) {
            $songs = $this->sixtySongs($data, $poem, $ratings[$poem]);
            $result = $this->sixtyResult($songs);

            return response()->json([
                'rating' => $input['rating'],
                'result' => $result ? view('pages.admin.partials.pashto-sixty-results', ['result' => $result])->render() : null,
            ], headers: self::HEADERS);
        }

        return redirect(route('admin.pashto-test.index').'#sixty-'.$poem.'-song-'.$number, 303);
    }

    private function sixtySongs(array $data, string $poem, array $ratings = []): array
    {
        $versions = $data['poems'][$poem]['versions'] ?? [];
        $songs = [];
        foreach ($versions as $version => $variant) {
            foreach ([1, 2] as $take) {
                $slot = "{$poem}-v{$version}-t{$take}";
                $songs[$slot] = [
                    'slot' => $slot, 'variant' => $variant,
                    'status' => $data['calls'][$slot]['status'] ?? 'pending',
                    'rating' => $ratings[$slot]['rating'] ?? null,
                    'note' => $ratings[$slot]['note'] ?? '',
                ];
            }
        }
        // A stable shuffle keeps the blind numbering identical across requests.
        uksort($songs, fn ($a, $b) => strcmp(hash('sha256', 'sixty-songs:'.$a), hash('sha256', 'sixty-songs:'.$b)));

        return $songs ? array_combine(range(1, count($songs)), array_values($songs)) : [];
    }

    private function sixtyResult(array $songs): ?array
    {
        if (count($songs) !== 6 || in_array(null, array_column($songs, 'rating'), true)) {
            return null;
        }

        $totals = array_fill_keys(self::VERSIONS, 0);
        $rows = [];
        foreach ($songs as $number => $song) {
            $version = self::VERSIONS[$song['variant']];
            $totals[$version] += self::SCORES[$song['rating']];
            $rows[$number] = ['version' => $version, 'rating' => $song['rating']];
        }
        $winners = array_keys($totals, max($totals), true);

        return compact('rows', 'totals', 'winners');
    }

    public function save(Request $request, string $category, string $id, PashtoTestExperiment $test)
    {
        $rules = match ($category) {
            'marks' => [
                'flash_missing' => 'required|integer|min:0',
                'flash_wrong' => 'required|integer|min:0',
                'pro_missing' => 'required|integer|min:0',
                'pro_wrong' => 'required|integer|min:0',
                'choice' => 'required|in:Flash better,Pro better,Same',
                'note' => 'nullable|string|max:2000',
            ],
            'pairs' => ['choice' => 'required|in:A,B,Same'],
            'reference' => ['text' => 'nullable|string|max:16000'],
        };
        $test->review($request->user(), $category, $id, $request->validate($rules));

        return redirect(route('admin.pashto-test.index').'#'.$category.'-'.$id, 303)
            ->with('success', 'Review saved.');
    }
}
