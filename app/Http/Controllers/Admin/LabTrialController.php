<?php

namespace App\Http\Controllers\Admin;

use App\Jobs\MakeLabSong;
use App\Models\MusicLabSong;
use App\Services\AI\LabText;
use App\Services\AI\LyriaPricing;
use App\Services\AdminSettingsService;
use App\Services\SongVoices;
use App\Services\LanguageService;
use App\Services\PromptService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

final class LabTrialController
{
    private const MODELS = [30 => ['lyria-3.5'], 60 => ['lyria-3.5', 'lyria-4', 'both'],
        180 => ['lyria-3.5', 'lyria-4', 'both'], 300 => ['lyria-4']];

    public function __construct(private PromptService $prompts, private LyriaPricing $pricing, private AdminSettingsService $settings) {}

    private function voices(Request $request): array
    {
        return $this->settings->newVoicesEnabled($request->user()) ? SongVoices::values() : SongVoices::LEGACY;
    }

    private function styles(string $language): array
    {
        $styles = $this->prompts->createChoices($language) + ['' => __('ui.create_v2_text_labels.style_default')];
        if (!$this->settings->threeMinuteAllowed($language)) {
            unset($styles['fast_ghazal']);
        }

        return ['' => $styles['']] + $styles;
    }

    private function price(string $model): string
    {
        $micro = $this->pricing->quote('developer_interactions', $model, 1)['micro_usd'];

        return number_format($micro / 1000000, 2);
    }

    private function seal(array $data, string $admin): string
    {
        return Crypt::encrypt(['input' => $data, 'admin' => $admin, 'id' => (string) Str::uuid()]);
    }

    public function form(Request $request): array
    {
        $names = app(LanguageService::class)->generationLanguages();
        $languages = array_replace(array_fill_keys(['ps','fa_af','fa_ir'], null), $names);
        $styles = [];
        foreach ($languages as $code => $name) {
            $styles[$code] = $this->styles($code);
        }
        $query = MusicLabSong::where('admin_id', $request->user()->id)->where('title', 'like', MusicLabSong::TRIAL.'%')
            ->where('status', '!=', 'retired');
        $reuse = null;
        if ($request->filled('again')) {
            $reuse = (clone $query)->findOrFail($request->query('again'))->trial();
            if (isset($reuse['input']['four_words'])) {
                $reuse['words'] = $reuse['input']['old_words'];
                $reuse['fourWords'] = $reuse['input']['four_words'];
            }
            $reuse['ticket'] = $this->seal($reuse['input'], $request->user()->id);
            $reuse = array_intersect_key($reuse, array_flip(['ticket','input','music','words','fourWords','choice','left','repeated']));
        }
        $trials = $query->latest()->orderByDesc('id')->get()->filter->isLyriaTrial()->groupBy(fn ($song) => $song->trial()['set']);
        $prices = ['lyria-3.5' => $this->price('lyria-3.5'), 'lyria-4' => $this->price('lyria-4')];
        $prices['both'] = number_format(array_sum($prices), 2);

        return compact('languages','styles','trials','prices','reuse') + ['models' => self::MODELS, 'voices' => $this->voices($request)];
    }

    public function prepare(Request $request, LabText $text)
    {
        $input = $request->validate([
            'poem' => 'required|string|max:12000',
            'language' => ['required', Rule::in(array_keys(app(LanguageService::class)->generationLanguages()))],
            'voice' => ['required', Rule::in($this->voices($request))],
            'seconds' => ['required','integer',Rule::in(array_keys(self::MODELS))],
            'marks' => 'required|boolean', 'system' => 'required|boolean',
            'style' => 'nullable|string',
        ]);
        $lang = $input['language'];
        $input['seconds'] = (int) $input['seconds'];
        $input['system'] = $request->boolean('system');
        $input['marks'] = $request->boolean('marks');
        $input['style'] ??= '';
        abort_unless(array_key_exists($input['style'], $this->styles($lang)), 422);
        abort_if(($input['marks'] && !in_array($lang, ['ps','fa_af','fa_ir']))
            || ($input['system'] && !in_array($lang, ['ps','fa_af'])), 422, __('trial.unavailable'));
        $admin = $request->user()->id;
        $result = $text->prepare($input, $admin);
        if ($result['words'] !== $result['fourWords']) {
            $input['four_words'] = $result['fourWords'];
            $input['old_words'] = $result['words'];
        }
        $ticket = $this->seal($input + array_intersect_key($result, array_flip(['left','repeated'])), $admin);

        return response()->json($result + compact('ticket'))->header('Cache-Control', 'private, no-store');
    }

    public function make(Request $request)
    {
        $request->validate(['four_words' => 'sometimes|required|string|max:50000','ticket' => 'required|string','words' => 'required|string|max:50000','music' => 'required|string|max:20000']);
        try {
            $review = Crypt::decrypt($request->input('ticket'));
        } catch (Throwable) {
            abort(403);
        }
        $owner = $request->user()->id;
        abort_unless(($review['admin'] ?? null) === $owner && isset($review['id']), 403);
        $input = $review['input'];
        $seconds = $input['seconds'];
        $choice = $request->validate(['choice' => ['required',Rule::in(self::MODELS[$seconds])]])['choice'];
        $set = $review['id'];
        $words = $request->input('words');
        $music = $request->input('music');
        $fourWords = isset($input['four_words'])
            ? $request->input('four_words', $words === $input['old_words'] ? $input['four_words'] : $words)
            : $words;
        if (isset($input['four_words'])) {
            if ($choice !== 'lyria-4') {
                $input['old_words'] = $words;
            }
            if ($choice !== 'lyria-3.5') {
                $input['four_words'] = $fourWords;
            }
        }
        $jobs = DB::transaction(function () use ($input,$owner,$seconds,$choice,$set,$words,$music,$fourWords) {
            $jobs = [];
            foreach ($choice === 'both' ? ['lyria-3.5','lyria-4'] : [$choice] as $position => $model) {
                if ($model === 'lyria-4') {
                    $words = $fourWords;
                }
                $sent = $music."\n\nLyrics:\n".$words;
                $id = (string) Str::uuid();
                $cost = $this->price($model);
                $data = compact('input','choice','set','model','cost','words','music','sent')
                    + ['left' => $input['left'] ?? [], 'repeated' => $input['repeated'] ?? []];
                $song = MusicLabSong::firstOrCreate(['exposure_key' => hash('sha256', "lab:$owner:$set:$position")], [
                    'id' => $id, 'title' => MusicLabSong::TRIAL.$id, 'seconds' => $seconds, 'language' => $input['language'],
                    'admin_id' => $owner, 'status' => 'pending', 'source' => json_encode($data, JSON_THROW_ON_ERROR),
                ]);
                if (!$song->wasRecentlyCreated) {
                    return [];
                }
                $jobs[] = $id;
            }
            return $jobs;
        });
        foreach ($jobs as $id) {
            try {
                dispatch(new MakeLabSong($id));
            } catch (Throwable $error) {
                (new MakeLabSong($id))->failed($error);
            }
        }
        return redirect(route('admin.music-lab.index').'#trials');
    }

    public function save(Request $request, MusicLabSong $song)
    {
        abort_unless($song->admin_id === $request->user()->id && $song->status === 'ready', 404);
        $ratings = $request->validate(['sound'=>'required|integer|between:1,5','words'=>'required|integer|between:1,5','note'=>'nullable|string|max:2000']);
        $song->update(['source' => json_encode(array_replace($song->trial(), compact('ratings')), JSON_THROW_ON_ERROR)]);

        return redirect(route('admin.music-lab.index').'#song-'.$song->id);
    }

    public function delete(Request $request, MusicLabSong $song)
    {
        abort_unless($song->admin_id === $request->user()->id && $song->isLyriaTrial() && in_array($song->status, ['ready','failed']), 404);
        if ($song->storage_key) {
            abort_unless(Storage::disk(config('media.private_disk'))->delete($song->storage_key), 500);
        }
        // Retain only the spent submission key to reject replays.
        $song->update(['source'=>'','storage_key'=>null,'checksum'=>null,'status'=>'retired']);

        return redirect(route('admin.music-lab.index').'#trials');
    }
}
