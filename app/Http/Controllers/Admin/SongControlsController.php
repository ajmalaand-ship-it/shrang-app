<?php

namespace App\Http\Controllers\Admin;

use App\Services\AdminSettingsService;
use App\Services\LanguageService;
use App\Services\SongControls;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class SongControlsController
{
    public function index(Request $request, SongControls $songs, AdminSettingsService $service, LanguageService $languages)
    {
        $language = $request->query('language', 'ps');
        abort_unless(in_array($language, LanguageService::GENERATION, true), 404);
        $names = $languages->generationLanguages();
        $songMode = $service->get('lyria_song_mode', 'dev_pro_60');
        $musicPreferences = $service->get('music_provider_preferences', []);
        $dari = $language === 'fa_af';
        $pronunciationRoute = $dari ? 'admin.dari-pronunciation.' : 'admin.pashto-pronunciation.';

        return view('pages.admin.song-controls', compact('songs', 'language', 'names', 'service', 'songMode', 'musicPreferences', 'dari', 'pronunciationRoute'));
    }

    public function update(Request $request, SongControls $songs)
    {
        $request->validate([
            'language' => ['required', Rule::in(LanguageService::GENERATION)],
            'singer' => 'sometimes|in:old,four',
            'key' => 'required|string',
            'value' => 'required|string',
        ]);
        $language = $request->input('language');
        $singer = $request->input('singer', 'four');
        $four = $singer === 'four';
        $key = $request->input('key');
        $value = $request->input('value');
        $parts = SongControls::parts($language);
        $binary = in_array($value, ['0', '1'], true);
        if ($language === 'ps' && $four && in_array($key, SongControls::VERSIONS, true)) {
            $request->validate(['value' => 'in:new,approved']);
            $path = "ps_versions.$key";
            $default = 'new';
        } elseif (str_starts_with($key, 'tools.') && in_array(substr($key, 6), ['short','four','five','fix','sing', ...\App\Services\SongChanges::actions()], true)) {
            $request->validate(['value'=>$key === 'tools.sing' ? 'in:off,admins' : 'in:off,admins,everyone']);
            $path = $key;
            $default = $songs->scope(substr($key, 6));
        } elseif ($key === 'hide_short' && $binary) {
            $path = $key;
            $default = false;
            $value = (bool)$value;
        } elseif ($key === 'edit_price') {
            $request->validate(['value'=>'integer|min:1|max:999']);
            $path = $key;
            $default = 6;
            $value = (int)$value;
        } elseif ($key === 'audience' && in_array($value, ['off', 'admins', 'everyone'], true)) {
            $path = "audience.$language";
            $default = $songs->audience($language);
        } elseif (in_array($key, ['five', 'button'], true) && $binary) {
            $path = $key;
            $default = $songs->feature($key);
            $value = (bool) $value;
        } elseif (preg_match('/^intro\.(30|60|180|240|300)$/D', $key)) {
            $request->validate(['value' => [Rule::in(['style', ...range(0, 15)])]]);
            $path = $key;
            $default = null;
            $value = $value === 'style' ? null : (int) $value;
        } elseif ($binary && preg_match('/^length\.(30|60|180|240|300)$/D', $key, $match)) {
            $seconds = (int) $match[1];
            abort_if(! $four && $seconds >= 240, 422);
            $path = "length.$language.$singer.$seconds";
            $default = $songs->allowed($language, $four, $seconds);
            $value = (bool) $value;
        } elseif ($parts) {
            $path = "mix.$language.$singer";
            $default = $songs->defaults($language, $four);
            if ($key === 'preset' && isset(SongControls::PRESETS[$value])) {
                $value = array_combine($parts, array_slice(SongControls::PRESETS[$value], 0, count($parts)));
            } else {
                abort_unless(in_array($key, $parts, true) && $binary, 422);
                $value = fn ($current) => array_replace($current, [$key => (bool) $value]);
            }
        } else {
            abort(422);
        }
        $songs->save($path, $value, $default, $request->user()->id);

        return redirect()->route('admin.song-controls', compact('language'))->with('success', __('songs.saved'));
    }
}
