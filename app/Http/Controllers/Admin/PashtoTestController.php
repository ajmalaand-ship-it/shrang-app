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

    private const SCRIPT_VERSIONS = ['A' => 'A · Pashto script with Pro harakat', 'C' => 'C · Devanagari'];

    private const HEADERS = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow'];

    public function __construct(
        private readonly string $sixtyDirectory = '/home/shrang/experiments/step14-simple-sixty',
        private readonly string $threeMinuteDirectory = '/home/shrang/experiments/step14-three-minute',
        private readonly string $poem3Directory = '/home/shrang/experiments/step14-poem3',
        private readonly string $scriptDirectory = '/home/shrang/experiments/step14-script-test',
        private readonly string $judgeDirectory = '/home/shrang/experiments/step14-harakat-comparison',
    ) {}

    private function sixty(string $poem = ''): PashtoTestExperiment
    {
        return new PashtoTestExperiment(app(LyricSyncExperiment::class), $poem === 'script' ? $this->scriptDirectory : $this->sixtyDirectory);
    }

    private function threeMinutes(string $slot = 'three-minute'): PashtoTestExperiment
    {
        return new PashtoTestExperiment(app(LyricSyncExperiment::class), str_starts_with($slot, 'poem3-') ? $this->poem3Directory : $this->threeMinuteDirectory);
    }

    private function reliability(): PashtoTestExperiment
    {
        return new PashtoTestExperiment(app(LyricSyncExperiment::class), '/home/shrang/experiments/step14-harakat-reliability');
    }

    public function reliabilityAudio(Request $request)
    {
        return response()->file($this->reliability()->audio($request->user(), 'harakat-reliability', 'A'), [
            ...self::HEADERS, 'Content-Type' => 'audio/mpeg',
        ])->setPrivate();
    }

    public function reliabilityRating(Request $request)
    {
        $test = $this->reliability();
        $data = $test->results($request->user());
        abort_unless(($data['calls']['harakat-reliability']['status'] ?? '') === 'ready', 404);
        $test->review($request->user(), 'marks', 'harakat-reliability', $request->validate([
            'choice' => ['required', 'in:Good,OK,Bad'],
        ]));

        return redirect(route('admin.pashto-test.index').'#harakat-reliability', 303);
    }

    public function threeMinuteAudio(Request $request, string $slot = 'three-minute')
    {
        return response()->file($this->threeMinutes($slot)->audio($request->user(), $slot, 'A'), [
            ...self::HEADERS, 'Content-Type' => 'audio/mpeg',
        ])->setPrivate();
    }

    public function threeMinuteRating(Request $request, string $slot = 'three-minute')
    {
        $test = $this->threeMinutes($slot);
        $data = $test->results($request->user());
        abort_unless(($data['calls'][$slot]['status'] ?? '') === 'ready', 404);
        $test->review($request->user(), 'marks', $slot, $request->validate([
            'choice' => ['required', 'in:Good,OK,Bad'],
        ]));

        return redirect(route('admin.pashto-test.index').(str_starts_with($slot, 'poem3-') ? '#poem-3' : '#three-minute'), 303);
    }

    private function judge(): PashtoTestExperiment
    {
        return new PashtoTestExperiment(app(LyricSyncExperiment::class), $this->judgeDirectory);
    }

    public function harakatRating(Request $request, string $line)
    {
        $judge = $this->judge();
        $data = $judge->results($request->user());
        $choices = $data['poems'][$line]['choices'] ?? abort(404);
        $input = $request->validate(['choice' => [
            'required', \Illuminate\Validation\Rule::in([...array_keys($choices), 'same']),
        ]]);
        $judge->review($request->user(), 'marks', $line, $input);

        return redirect(route('admin.pashto-test.index').'#harakat-'.$line, 303);
    }

    private function harakatResults(array $data, array $votes): ?array
    {
        $lines = $data['poems'] ?? [];
        if (count($lines) !== 8 || array_diff_key($lines, $votes)) {
            return null;
        }
        $scores = array_fill_keys($data['models'], 0);
        $ties = 0;
        foreach ($lines as $id => $line) {
            $choice = $votes[$id]['choice'];
            if ($choice === 'same') {
                $ties++;
            } elseif (isset($line['choices'][$choice])) {
                $scores[$line['choices'][$choice]['model']]++;
            }
        }

        return compact('scores', 'ties');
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

        $poem3Store = $this->threeMinutes('poem3-1');
        $poem3 = $poem3Store->read('manifest.json');
        foreach (array_keys($poem3['calls'] ?? []) as $slot) {
            $poem3['returned'][$slot] = $poem3Store->read($slot.'-provider-text.json')['text'] ?? [];
        }

        $scriptStore = $this->sixty('script');
        $script = $scriptStore->read('manifest.json');
        $scriptSongs = $this->sixtySongs($script, 'script', $scriptStore->read('song-ratings.json')['script'] ?? []);

        $judge = $this->judge();
        $harakat = $judge->read('manifest.json');
        $harakatVotes = $judge->read('reviews.json')['marks'] ?? [];

        $reliability = $this->reliability();

        return response()->view('pages.admin.pashto-test', [
            'reliability' => $reliability->read('manifest.json'),
            'reliabilityRating' => $reliability->read('reviews.json')['marks']['harakat-reliability']['choice'] ?? null,
            'harakat' => $harakat, 'harakatVotes' => $harakatVotes,
            'harakatResults' => $this->harakatResults($harakat, $harakatVotes),
            'scriptTest' => ['texts' => $script['texts'] ?? [], 'songs' => $scriptSongs,
                'result' => $this->sixtyResult($scriptSongs, 'script')],
            'poem3' => $poem3,
            'poem3Ratings' => $poem3Store->read('reviews.json')['marks'] ?? [],
            'data' => $data,
            'listening' => $listening,
            'threeMinute' => $this->threeMinutes()->read('manifest.json'),
            'threeMinuteRatings' => $this->threeMinutes()->read('reviews.json')['marks'] ?? [],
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
        $test = $this->sixty($poem);
        $song = $this->sixtySongs($test->results($request->user()), $poem)[(int) $number] ?? abort(404);

        return response()->file($test->audio($request->user(), $song['slot'], 'A'), [
            ...self::HEADERS, 'Content-Type' => 'audio/mpeg',
            'Content-Disposition' => 'inline; filename="song-'.$number.'.mp3"',
        ])->setPrivate();
    }

    public function sixtyRating(Request $request, string $poem, string $number)
    {
        $test = $this->sixty($poem);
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
            $result = $this->sixtyResult($songs, $poem);

            return response()->json([
                'rating' => $input['rating'],
                'result' => $result ? view('pages.admin.partials.pashto-sixty-results', ['result' => $result])->render() : null,
            ], headers: self::HEADERS);
        }

        return redirect(route('admin.pashto-test.index').'#sixty-'.$poem.'-song-'.$number, 303);
    }

    private function sixtySongs(array $data, string $poem, array $ratings = []): array
    {
        if ($poem === 'script') {
            $songs = [];
            foreach ($data['order'] ?? [] as $index => $slot) {
                $songs[$index + 1] = [
                    'slot' => $slot, 'variant' => strtoupper($slot[0]),
                    'status' => $data['calls'][$slot]['status'] ?? 'pending',
                    'rating' => $ratings[$slot]['rating'] ?? null,
                    'note' => $ratings[$slot]['note'] ?? '',
                ];
            }

            return $songs;
        }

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

    private function sixtyResult(array $songs, string $poem = ''): ?array
    {
        if (count($songs) !== ($poem === 'script' ? 4 : 6) || in_array(null, array_column($songs, 'rating'), true)) {
            return null;
        }

        $versions = $poem === 'script' ? self::SCRIPT_VERSIONS : self::VERSIONS;
        $totals = array_fill_keys($versions, 0);
        $rows = [];
        foreach ($songs as $number => $song) {
            $version = $versions[$song['variant']];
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
