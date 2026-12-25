<?php

namespace App\Http\Controllers\Admin;

use App\Models\AdminSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

final class LyriaTestController
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex'];

    private function key(Request $request): string
    {
        return 'listening.lyria-test.v1.'.$request->user()->id;
    }

    public function index(Request $request)
    {
        $raw = AdminSetting::where('key', $this->key($request))->value('value');
        $scores = $raw ? Crypt::decrypt($raw) : [];
        $models = $scores ? [7 => 'Lyria 3.5', 8 => 'Lyria 4'] : [];

        return response()->view('pages.admin.lyria-test', compact('scores', 'models'), 200, self::HEADERS);
    }

    public function audio(int $track)
    {
        abort_unless(in_array($track, range(1, 8), true), 404);
        $path = storage_path("app/private/lyria-test/$track.mp3");
        abort_unless(is_file($path), 404);

        return response()->file($path, self::HEADERS + ['Content-Type' => 'audio/mpeg'])->setPrivate();
    }

    public function save(Request $request)
    {
        $scores = $request->validate([
            'scores' => 'required|array:1,2,3,4,5,6,7,8|size:8',
            'scores.*' => 'required|array:rating,note',
            'scores.*.rating' => 'required|integer|between:1,5',
            'scores.*.note' => 'nullable|string|max:1000',
        ])['scores'];
        AdminSetting::updateOrCreate(['key' => $this->key($request)], [
            'value' => Crypt::encrypt($scores), 'is_public' => false, 'group' => 'music_lab',
            'cast' => 'string', 'label' => __('lyria-test.title'), 'updated_by' => $request->user()->id,
        ]);

        return to_route('admin.lyria-test');
    }
}
