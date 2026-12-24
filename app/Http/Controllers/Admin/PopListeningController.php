<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminSetting;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Services\MediaStorageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

final class PopListeningController
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex'];

    private function key(Request $request): string
    {
        return 'listening.pop.v1.'.$request->user()->id;
    }

    public function index(Request $request)
    {
        $raw = AdminSetting::where('key', $this->key($request))->value('value');
        $scores = $raw ? Crypt::decrypt($raw) : [];
        $models = $scores ? [1 => 'Lyria 3.5', 2 => 'Lyria 3.5', 3 => 'Lyria 4'] : [];

        return response()->view('pages.admin.pop-listening', compact('scores', 'models'), 200, self::HEADERS);
    }

    public function audio(Request $request, int $track, MediaStorageService $media)
    {
        abort_unless(in_array($track, [1, 2, 3], true), 404);
        if ($track === 1) {
            $job = GenerationJob::whereUserId($request->user()->id)->where('id', 'like', 'b072d09d%')->firstOrFail();
            $clip = Clip::whereUserId($request->user()->id)->findOrFail($job->clip_id);
            $asset = $clip->mediaAssets()->whereUserId($request->user()->id)->where('generation_job_id', $job->id)
                ->where('type', 'song_audio')->where('lifecycle_status', 'ready')->firstOrFail();
            $path = $media->path($asset);
        } else {
            $path = storage_path("app/private/pop-listening/$track.mp3");
        }
        abort_unless(is_file($path), 404);

        return response()->file($path, self::HEADERS + ['Content-Type' => 'audio/mpeg'])->setPrivate();
    }

    public function save(Request $request)
    {
        $scores = $request->validate([
            'scores' => 'required|array:1,2,3|size:3',
            'scores.*' => 'required|array:sound,words,note',
            'scores.*.sound' => 'required|integer|between:1,5',
            'scores.*.words' => 'required|integer|between:1,5',
            'scores.*.note' => 'nullable|string|max:1000',
        ])['scores'];
        AdminSetting::updateOrCreate(['key' => $this->key($request)], [
            'value' => Crypt::encrypt($scores), 'is_public' => false, 'group' => 'music_lab',
            'cast' => 'string', 'label' => __('pop.title'), 'updated_by' => $request->user()->id,
        ]);

        return to_route('admin.pop');
    }
}
