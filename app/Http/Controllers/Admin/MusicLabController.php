<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MusicLabSong;
use App\Services\AI\ElevenLabsHelper;
use App\Services\AI\ElevenLabsProvider;
use App\Services\AI\MusicLab;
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
                'songs' => MusicLabSong::library()->latest()->orderByDesc('id')->paginate(15)->withQueryString(),
            ]);
        }

        return $this->page('lab_new', app(LabTrialController::class)->form($request));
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

    public function review(Request $request, MusicLab $lab)
    {
        abort_if($request->input('provider') === 'gemini_tts', 404);
        $input = $this->songInput($request);
        $cost = $lab->reviewCost($input);
        $approval = Crypt::encrypt([
            'input' => $input, 'admin' => $request->user()->id,
            'expires' => now()->addMinutes(15)->timestamp, 'cost' => $cost,
        ]);

        return $this->page('lab_new', compact('approval', 'input', 'cost'));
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
        abort_unless(($review['input']['provider'] ?? null) === 'elevenlabs', 403);
        if ($review['expires'] < now()->timestamp || $lab->reviewCost($review['input']) !== $review['cost']) {
            return redirect()->route('admin.music-lab.index')->with('error', __('music_lab.expired'));
        }
        $song = $lab->make($request->user(), $review['input']);

        return redirect()->route('admin.music-lab.show', $song);
    }

    public function show(MusicLabSong $song)
    {
        abort_unless(MusicLabSong::library()->whereKey($song)->exists(), 404);
        $json = null;
        if (ElevenLabsProvider::hasRequest($song->exposure_key)) {
            $json = ElevenLabsProvider::requestJson($song->exposure_key);
        }

        return $this->page('lab_library', ['songs' => [$song], 'detail' => true, 'json' => $json]);
    }

    public function audio(Request $request, MusicLabSong $song)
    {
        abort_if($song->isLyriaTrial() && $song->admin_id !== $request->user()->id, 404);
        $disk = Storage::disk(config('media.private_disk'));
        abort_unless($song->status === 'ready' && $song->storage_key && $disk->exists($song->storage_key), 404);

        $path = $song->storage_key;
        $wav = str_ends_with($path, '.wav');
        if ($wav && $request->boolean('download')) {
            return response()->download($disk->path($path), basename($path),
                self::HEADERS + ['Content-Type' => $wav ? 'audio/wav' : 'audio/mpeg', 'X-Content-Type-Options' => 'nosniff']);
        }

        return response()->file($disk->path($path), self::HEADERS + [
            'Content-Type' => $wav ? 'audio/wav' : 'audio/mpeg', 'X-Content-Type-Options' => 'nosniff', 'Accept-Ranges' => 'bytes',
        ]);
    }
}
