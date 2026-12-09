<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\MediaDeliveryController;
use App\Models\Clip;
use App\Services\Pashto\WordDictionary;
use App\Services\SongTestStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SongTestController extends Controller
{
    public function __construct(private readonly SongTestStore $store) {}

    public function index(Request $request, ?string $group = null)
    {
        $this->authorizeOwner($request);
        $state = $this->store->read();
        $groups = $this->store->groups($state);
        $selected = $group === null ? null : ($groups[$group] ?? abort(404));
        $songs = $selected['songs'] ?? [];
        $answers = $state['answers'][$group] ?? [];
        $clips = $this->clips($request)->whereKey(array_column($songs, 'clip'))->get()->keyBy('id');
        $results = $songs && count(array_intersect_key($answers, $songs)) === count($songs) ? $songs : [];
        uasort($results, fn ($a, $b) => $a['way'] <=> $b['way']);

        return response()->view('pages.admin.song-tests', compact('groups', 'selected', 'group', 'songs', 'answers', 'clips', 'results'))
            ->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }

    public function create(Request $request)
    {
        $this->authorizeOwner($request);
        $data = $request->validate([
            'title' => 'required|string|max:120',
            'songs' => 'required|array|min:1|max:24',
            'songs.*.clip' => 'required|uuid|distinct',
            'songs.*.way' => 'required|in:B,C',
            'songs.*.start' => 'required|numeric|min:0|max:3600',
            'songs.*.end' => 'required|numeric|min:0|max:3600',
        ]);
        $clips = $this->clips($request)->whereKey(array_column($data['songs'], 'clip'))->get()->keyBy('id');
        $songs = [];
        foreach (array_values($data['songs']) as $index => $song) {
            if (! $clips->has($song['clip']) || $song['end'] < $song['start']) {
                throw ValidationException::withMessages(['songs' => __('song_tests.invalid_song')]);
            }
            $songs[$index + 1] = array_intersect_key($song, array_flip(['clip', 'way', 'start', 'end']));
        }
        $id = (string) Str::uuid();
        $this->store->update(function (array $state) use ($id, $data, $songs): array {
            $state['groups'][$id] = ['title' => $data['title'], 'songs' => $songs];

            return $state;
        });

        return to_route('admin.song-tests.group', $id);
    }

    public function save(Request $request, string $group, string $song)
    {
        $clip = $this->song($request, $group, $song);
        $answer = $request->validate([
            'start' => ['required', Rule::in(['good', 'late', 'too_late'])],
            'none' => 'sometimes|accepted',
            'skipped' => 'required_without:none|array',
            'skipped.*' => 'integer|distinct|min:1|max:'.count(self::lines($clip)),
            'words' => 'nullable|string|max:2000',
            'end' => ['required', Rule::in(['good', 'tail'])],
            'overall' => 'required|integer|min:1|max:5',
            'note' => 'nullable|string|max:4000',
        ]);
        $answer['skipped'] = isset($answer['none']) ? [] : $answer['skipped'];
        $this->store->update(function (array $state) use ($group, $song, $answer): array {
            $state['answers'][$group][$song] = $answer;

            return $state;
        });

        return to_route('admin.song-tests.group', $group)->withFragment('song-'.$song);
    }

    public function send(Request $request, string $group)
    {
        $this->authorizeOwner($request);
        $songs = $this->store->groups($this->store->read())[$group]['songs'] ?? abort(404);
        $clips = $this->clips($request)->whereKey(array_column($songs, 'clip'))->get()->keyBy('id');
        $this->store->update(function (array $state) use ($group, $songs, $clips): array {
            foreach ($state['answers'][$group] ?? [] as $number => $answer) {
                if ($clips->get($songs[$number]['clip'])?->language !== 'ps') {
                    continue;
                }
                foreach (WordDictionary::words($answer['words'] ?? '') as $word) {
                    $word = WordDictionary::key($word);
                    if (preg_match('/^[\p{Arabic}]+$/u', $word) && mb_strlen($word) <= 80) {
                        $state['waiting'][$word] = true;
                    }
                }
            }

            return $state;
        });

        return to_route('admin.song-tests.group', $group)->with('success', __('song_tests.sent'));
    }

    public function audio(Request $request, string $group, string $song, MediaDeliveryController $media)
    {
        $clip = $this->song($request, $group, $song);
        $asset = $clip->mediaAssets()->where('type', 'song_audio')->where('is_primary', true)
            ->where('is_temp', false)->where('lifecycle_status', 'ready')
            ->where('storage_disk', config('media.private_disk'))->firstOrFail();

        return $media->show($request, $asset->storage_key);
    }

    public static function lines(Clip $clip): array
    {
        return array_values(array_filter(preg_split('/\R/u', $clip->lyrics_input ?? ''), fn ($line) => trim($line) !== ''));
    }

    private function song(Request $request, string $group, string $song): Clip
    {
        $this->authorizeOwner($request);
        $id = $this->store->groups($this->store->read())[$group]['songs'][$song]['clip'] ?? abort(404);

        return $this->clips($request)->findOrFail($id);
    }

    private function clips(Request $request): Builder
    {
        return Clip::query()->where('user_id', $request->user()->id)->where('status', 'ready')
            ->where('visibility', 'private')->whereHas('mediaAssets', fn ($query) => $query->where('type', 'song_audio')
                ->where('is_primary', true)->where('is_temp', false)->where('lifecycle_status', 'ready')
                ->where('storage_disk', config('media.private_disk')));
    }

    private function authorizeOwner(Request $request): void
    {
        abort_unless($this->store->allows($request->user()), 404);
        app()->setLocale('en');
    }
}
