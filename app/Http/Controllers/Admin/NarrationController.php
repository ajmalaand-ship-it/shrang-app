<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminSettingsService;
use App\Services\AI\PoemVoice;
use App\Services\Narration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

final class NarrationController extends Controller
{
    public function index()
    {
        return view('pages.admin.narration', ['settings' => Narration::settings(),
            'languages' => array_keys(PoemVoice::LANGUAGES), 'voices' => array_keys(Narration::VOICES),
            'types' => Narration::TYPES]);
    }

    public function save(Request $request, AdminSettingsService $settings)
    {
        $keys = implode(',', array_keys(PoemVoice::LANGUAGES));
        $data = $request->validate([
            'everyone' => ['required', 'boolean'],
            'voices' => ['array:'.$keys], 'voices.*' => ['array'], 'voices.*.*' => ['nullable', 'string', Rule::in(array_keys(Narration::VOICES))],
            'types' => ['array:'.$keys], 'types.*' => ['array'], 'types.*.*' => ['string', Rule::in(Narration::TYPES)],
        ]);
        $data['voices'] = array_map(fn ($voices) => array_values(array_filter($voices)), $data['voices'] ?? []);
        \App\Models\AdminSetting::firstOrCreate(['key' => Narration::SETTINGS], [
            'value' => '{}', 'group' => 'songs', 'cast' => 'json', 'label' => __('narration.name'),
            'is_public' => false,
        ]);
        $settings->set(Narration::SETTINGS, $data, $request->user()->id);

        return back()->with('success', __('narration.saved'));
    }

    public function audio(Request $request, string $language, string $voice)
    {
        $allowed = $language === 'test'
            ? $request->user()->isAdmin() && in_array($voice, Narration::TYPES, true)
            : in_array($voice, Narration::choices($request->user())[$language]['voices'] ?? [], true);
        abort_unless($allowed, 404);
        $sample = Narration::sample("$language-$voice");
        $disk = Storage::disk(config('media.private_disk'));
        abort_unless($sample && $sample->storage_key === "admin/music-lab/{$sample->id}.wav" && $disk->exists($sample->storage_key), 404);

        return response()->file($disk->path($sample->storage_key), [
            'Content-Type' => 'audio/wav', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
