<?php

namespace App\Http\Controllers\Creation;

use App\Http\Controllers\Controller;
use App\Services\LanguageService;
use App\Services\LyricsWriter;
use App\Services\PromptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class LyricsController extends Controller
{
    public function __invoke(Request $request, LyricsWriter $writer, PromptService $prompts): JsonResponse
    {
        $language = $request->input('language');
        $styles = $language === 'ps' ? $prompts->pashtoOptions() : $prompts->getStylesForLanguage(is_string($language) ? $language : '');
        if ($language === "ps" && in_array($request->integer("song_length"), \App\Services\Pashto\Qawwali::lengths($request->user()), true)) {
            $styles["qawwali"] = __("ui.music_style_labels.qawwali");
        }
        if ($language === "ps" && \App\Services\Pashto\Automatic::enabled($request->user())) {
            $styles = \App\Services\Pashto\Automatic::options();
        }
        if ($prompts::canRecite($request->user(), $language)) {
            $styles['recitation'] = 'Recitation';
        }
        $input = $request->validate([
            'topic' => ['required', 'string', \App\Services\LyricsCharacterCount::limit(app(\App\Services\AdminSettingsService::class)->lyricsTopicMaxChars()), function ($attribute, $value, $fail) { if (trim($value) === '') $fail(__('ui.writer_validation.describe_song')); }],
            'language' => ['required', Rule::in(LanguageService::SUPPORTED)],
            'occasion' => ['nullable', Rule::in(['auto', 'none', ...array_keys(\App\Services\SongOccasions::WORDS)])],
            'song_length' => ['required', 'integer', Rule::in(\App\Services\OwnerSongs::enabled($request->user()) && in_array($request->input('language'), app(\App\Services\SongControls::class)->fiveLanguages($request->integer('song_length'), $request->user()->isAdmin()), true) ? [30, 60, 180, 240, 300] : [30, 60, 180])],
            'style' => ['nullable', 'string', Rule::in(array_keys($styles))],
            'creative_direction' => ['nullable', 'string', 'max:500'],
        ]);
        if (!app(\App\Services\SongControls::class)->available($input['language'], (int)$input['song_length'], $request->user()->isAdmin())) {
            throw \Illuminate\Validation\ValidationException::withMessages(['song_length'=>__('ui.create_v2.option_unavailable')]);
        }
        if ((int) $input['song_length'] === 180 && ! app(\App\Services\AdminSettingsService::class)->threeMinuteAllowed($input['language'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['song_length' => __('ui.studio_text_labels.three_minute_songs_are_unavailable_for_this')]);
        }
        // Keep the existing full-song writing budget for the longer musical arrangement.
        $writing = $input;
        if ((int) $writing['song_length'] >= 240) {
            $writing['song_length'] = 180;
        }
        // Extend only this synchronous request; leave global PHP settings alone.
        set_time_limit(app(\App\Services\AdminSettingsService::class)->lyricsTimeout((int) $writing['song_length']) + \App\Services\AdminSettingsService::LYRICS_TIMEOUT_MARGIN);
        $result = $writer->write($request->user(), $writing);
        if ($result['status'] === 200) {
            $result['lyrics_max_chars'] = app(\App\Services\AdminSettingsService::class)->lyricsMaxChars();
            $result['writer_link'] = \Illuminate\Support\Facades\Crypt::encrypt([
                'owner' => $request->user()->id, 'idea' => $input['topic'], 'lyrics' => $result['lyrics'],
                'language' => $input['language'], 'length' => $input['song_length'], 'expires' => now()->addDay()->timestamp,
            ]);
        }
        $status = $result['status']; unset($result['status']);
        return response()->json($result, $status)->header('Cache-Control', 'no-store, private');
    }
}
