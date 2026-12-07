<?php

namespace App\Http\Controllers\Admin;

use App\Services\AdminSettingsService;
use App\Services\LanguageService;
use App\Services\LyricsWriterSettings;
use App\Services\SongOccasions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class LyricsWriterSettingsController
{
    public function index(Request $request, LanguageService $languages, LyricsWriterSettings $writer, SongOccasions $occasions)
    {
        $languages = $languages->generationLanguages();
        $language = $request->query('language', 'ps');
        abort_unless(is_string($language) && isset($languages[$language]), 404);

        return view('pages.admin.lyrics-writer', [
            'languages' => $languages, 'language' => $language, 'guidance' => $writer->forLanguage($language),
            'music' => $occasions->forLanguage($language),
            'model' => $writer->model(),
        ]);
    }

    public function updateModel(Request $request, AdminSettingsService $settings, LyricsWriterSettings $writer)
    {
        $input = $request->validate([
            'lyrics_model' => ['required', 'string', 'regex:/\Agemini-[a-zA-Z0-9._-]{1,90}\z/'],
        ]);
        $model = $input['lyrics_model'];
        $writer->verifyModel($model);
        DB::transaction(function () use ($settings, $model, $request, $writer) {
            $previous = $writer->model();
            \App\Models\AdminSetting::firstOrCreate(['key' => LyricsWriterSettings::MODEL_KEY], [
                'value' => $model, 'cast' => 'string', 'group' => 'ai', 'label' => 'Lyrics model',
            ]);
            $settings->set(LyricsWriterSettings::MODEL_KEY, $model, $request->user()->id);
            \App\Models\AuditLog::create([
                'actor_id' => $request->user()->id, 'actor_type' => 'admin',
                'action' => 'lyrics.writer_model.updated', 'target_type' => 'lyrics_settings',
                'before' => ['model' => $previous], 'after' => ['model' => $model], 'created_at' => now(),
            ]);
        });
        $settings->flush(LyricsWriterSettings::MODEL_KEY);

        return redirect()->route('admin.lyrics-writer.index')->with('success', __('create_smart.saved'));
    }

    public function update(Request $request, LanguageService $languages, AdminSettingsService $settings)
    {
        $input = $request->validate([
            'language' => ['required', Rule::in(array_keys($languages->generationLanguages()))],
            'notes' => ['nullable', 'string', 'max:2500'],
            'examples' => ['nullable', 'string', 'max:4000'],
            'music' => ['required', 'array:'.implode(',', array_keys(SongOccasions::WORDS))],
            'music.*' => ['nullable', 'string', 'max:180'],
        ]);
        DB::transaction(function () use ($settings, $input) {
            $language = $input['language'];
            $guidanceKey = 'writer_language_guidance_'.$language;
            foreach ([$guidanceKey, 'writer_occasion_music'] as $key) {
                \App\Models\AdminSetting::firstOrCreate(['key' => $key], ['value' => '{}', 'cast' => 'json', 'label' => $key, 'group' => 'ai']);
            }
            $rows = \App\Models\AdminSetting::whereIn('key', [$guidanceKey, 'writer_occasion_music'])
                ->orderBy('key')->lockForUpdate()->pluck('value', 'key');
            $guidance = ['notes' => $input['notes'] ?? '', 'examples' => $input['examples'] ?? ''];
            $music = json_decode($rows['writer_occasion_music'], true) ?: [];
            $music[$language] = array_filter($input['music'], fn ($text) => filled($text));
            $settings->set($guidanceKey, $guidance);
            $settings->set('writer_occasion_music', $music);
        });

        return redirect()->route('admin.lyrics-writer.index', ['language' => $input['language']])->with('success', __('create_smart.saved'));
    }
}
