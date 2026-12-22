<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MusicLabSong;
use App\Services\AI\ElevenLabsHelper;
use App\Services\AI\ElevenLabsProvider;
use App\Services\AI\MusicLab;
use App\Services\AI\PoemVoice;
use App\Services\AI\PoemMusic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

final class MusicLabController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow'];

    private function page(string $section, array $data = [])
    {
        return response()->view('pages.admin.music-lab', ['section' => $section] + $data, 200, self::HEADERS);
    }

    public function index(Request $request)
    {
        if ($request->query('section') === 'lab_library') {
            return $this->page('lab_library', [
                'songs' => MusicLabSong::latest()->orderByDesc('id')->paginate(15)->withQueryString(),
            ]);
        }

        if ($request->query('section') === 'lab_voice') {
            $source = $request->filled('voice_source') ? $this->voiceSource($request) : null;

            return $this->page('lab_voice', ['source' => $source, 'tracks' => PoemMusic::available($request->user()->id)]);
        }

        return $this->page('lab_new');
    }

    private function voiceSource(Request $request): MusicLabSong
    {
        $request->validate(['voice_source' => ['required', 'uuid']]);
        $source = MusicLabSong::where('admin_id', $request->user()->id)->where('status', 'ready')
            ->findOrFail($request->input('voice_source'));
        $details = PoemVoice::details($source);
        abort_unless(isset($details['request']) && Storage::disk(config('media.private_disk'))
            ->exists($details['voice_file'] ?? $source->storage_key), 404);

        return $source;
    }

    private function songInput(Request $request): array
    {
        $input = $request->validate([
            'submission' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:120'],
            'language' => ['required', Rule::in(array_keys(ElevenLabsHelper::LAB_LANGUAGES))],
            'provider' => ['required', 'in:elevenlabs'],
            'seconds' => ['required', 'integer', Rule::in(ElevenLabsHelper::DURATIONS)],
            'lyrics' => ['required', 'string', 'max:12000'],
            'helpers' => ['sometimes', 'array'],
            'helpers.*' => ['string', 'distinct', Rule::in([...ElevenLabsHelper::OPTIONS, ...ElevenLabsHelper::POP_OPTIONS])],
        ]);
        $allowed = $input['language'] === 'ps' ? ElevenLabsHelper::OPTIONS : ElevenLabsHelper::POP_OPTIONS;
        $input['helpers'] = array_values(array_intersect($input['helpers'] ?? [], $allowed));
        $input['seconds'] = (int) $input['seconds'];
        try {
            app(ElevenLabsHelper::class)->plan($input, $input['seconds'], $input['helpers']);
        } catch (\LengthException) {
            throw ValidationException::withMessages(['lyrics' => __('music_lab.section_fit')]);
        } catch (\InvalidArgumentException) {
            throw ValidationException::withMessages(['lyrics' => __('music_lab.lines')]);
        }
        return $input;
    }

    private function voiceInput(Request $request): array
    {
        $reuseVoice = $request->filled('voice_source');
        $music = $request->input('music', 'none');
        $options = $request->validate([
            'submission' => ['required', 'uuid'],
            'provider' => ['required', 'in:gemini_tts'],
            'music' => [$reuseVoice ? 'required' : 'sometimes', Rule::in($reuseVoice ? ['new', 'reuse'] : ['none', 'new', 'reuse'])],
            'level' => ['sometimes', Rule::in(array_keys(PoemMusic::LEVELS))],
            'description' => ['exclude_unless:music,new', 'required', 'string', 'max:1000'],
            'music_id' => ['exclude_unless:music,reuse', 'required', 'uuid'],
        ]);
        $options += ['music' => 'none', 'level' => 'low'];
        $options['music_cost'] = $music === 'new' ? PoemMusic::quote() : 0;
        if ($music === 'reuse' && !PoemMusic::available($request->user()->id)->has($options['music_id'])) {
            throw ValidationException::withMessages(['music_id' => __('music_lab.unavailable_music')]);
        }
        if ($reuseVoice) {
            $source = $this->voiceSource($request);
            $details = PoemVoice::details($source);

            return $options + [
                'voice_source' => $source->id, 'language' => $source->language,
                'title' => $source->title, 'lyrics' => $source->source, 'text_mode' => 'written',
                'voice' => $details['request']['generation_config']['speech_config'][0]['voice'],
                'seconds' => $details['voice_seconds'] ?? $source->measured_seconds ?? $source->seconds,
            ];
        }
        $input = $options + $request->validate([
            'language' => ['required', 'string', Rule::in(array_keys(PoemVoice::LANGUAGES))],
            'voice' => ['required', 'string', Rule::in(array_keys(PoemVoice::VOICES))],
            'text_mode' => ['required', Rule::in($request->input('language') === 'fa_ir' ? ['written'] : ['written', 'marked'])],
            'lyrics' => ['required', 'string', 'max:6000'],
            'direction' => ['required', 'string', 'max:1000'],
        ]);
        $input['title'] = __('admin_sections.lab_voice').' · '.PoemVoice::LANGUAGES[$input['language']].' · '.$input['voice'];
        // Estimate only. Gemini receives no duration or tempo override.
        $words = preg_split('/\s+/u', $input['lyrics'], -1, PREG_SPLIT_NO_EMPTY);
        $input['seconds'] = max(1, (int) ceil(count($words) * 60 / 120));

        return $input;
    }

    public function review(Request $request, MusicLab $lab)
    {
        $voice = $request->input('provider') === 'gemini_tts';
        $input = $voice ? $this->voiceInput($request) : $this->songInput($request);
        if (isset($input['voice_source']) && $input['music'] === 'reuse') {
            return redirect()->route('admin.music-lab.show', $lab->make($request->user(), $input));
        }
        $cost = $lab->reviewCost($input);
        $approval = Crypt::encrypt([
            'input' => $input, 'admin' => $request->user()->id,
            'expires' => now()->addMinutes(15)->timestamp, 'cost' => $cost,
        ]);

        return $this->page($voice ? 'lab_voice' : 'lab_new', compact('approval', 'input', 'cost'));
    }

    public function make(Request $request, MusicLab $lab)
    {
        $request->validate(['approval' => ['required', 'string'], 'confirm' => ['accepted']]);
        try {
            $review = Crypt::decrypt($request->input('approval'));
        } catch (Throwable) {
            abort(403);
        }
        abort_unless(($review['admin'] ?? null) === $request->user()->id, 403);
        if ($review['expires'] < now()->timestamp || $lab->reviewCost($review['input']) !== $review['cost']) {
            return redirect()->route('admin.music-lab.index')->with('error', __('music_lab.expired'));
        }
        $song = $lab->make($request->user(), $review['input']);

        return redirect()->route('admin.music-lab.show', $song);
    }

    public function show(MusicLabSong $song)
    {
        $json = null;
        if (ElevenLabsProvider::hasRequest($song->exposure_key)) {
            $json = ElevenLabsProvider::requestJson($song->exposure_key);
        }

        return $this->page('lab_library', ['songs' => [$song], 'detail' => true, 'json' => $json]);
    }

    public function audio(Request $request, MusicLabSong $song)
    {
        $disk = Storage::disk(config('media.private_disk'));
        abort_unless($song->status === 'ready' && $song->storage_key && $disk->exists($song->storage_key), 404);

        $path = $song->storage_key;
        if ($request->has('track')) {
            $details = PoemVoice::details($song);
            $path = match ($request->query('track')) {
                'voice' => $details['voice_file'] ?? null,
                'music' => isset($details['music_id']) ? PoemMusic::musicFile($details['music_id']) : null,
                default => null,
            };
            abort_unless($path && $disk->exists($path), 404);
        }
        $wav = str_ends_with($path, '.wav');
        if (($wav || $request->has('track')) && $request->boolean('download')) {
            return response()->download($disk->path($path), basename($path),
                self::HEADERS + ['Content-Type' => $wav ? 'audio/wav' : 'audio/mpeg', 'X-Content-Type-Options' => 'nosniff']);
        }

        return response()->file($disk->path($path), self::HEADERS + [
            'Content-Type' => $wav ? 'audio/wav' : 'audio/mpeg', 'X-Content-Type-Options' => 'nosniff', 'Accept-Ranges' => 'bytes',
        ]);
    }
}
