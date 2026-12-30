<?php

namespace App\Http\Controllers\Admin;

use App\Services\MusicLibrary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;

final class MusicLibraryController
{
    public function index(Request $request, MusicLibrary $library)
    {
        $languages = config('music-library.languages');
        $language = $request->query('language', $request->session()->get('library.language'));
        if (!in_array($language, $languages, true)) $language = $languages[0];
        $catalog = $library->catalog();
        $styles = $library->styles($language);
        $available = $library->usableStyles($language);
        $tabs = $styles + ['automatic' => __('ui.music_style_labels.ps_automatic')];
        $groups = [];
        $counts = [];
        $waiting = [];
        $pending = false;
        foreach (array_reverse($catalog['pieces'], true) as $id => $piece) {
            if (MusicLibrary::language($piece) !== $language) continue;
            $key = $piece['style'] ?? '';
            if (!isset($styles[$key])) {
                $key = 'unassigned';
                $tabs[$key] = __('library.unassigned');
            }
            $groups[$key][$id] = $piece;
            if ($piece['state'] === 'approved' && $piece['on'] && isset($available[$key])) {
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
            if ($piece['state'] === 'pending') $pending = true;
            if ($piece['state'] === 'review') $waiting[$key] = true;
        }
        $section = $request->query('section', $request->session()->get("library.tab.$language"));
        if (!is_string($section) || !isset($tabs[$section])) $section = array_key_first($tabs);
        $request->session()->put(['library.language'=>$language, "library.tab.$language"=>$section]);
        $pieces = $groups[$section] ?? [];
        $audience = $catalog['audience'];
        $data = compact('languages', 'language', 'available', 'tabs', 'counts', 'waiting', 'pending', 'section', 'pieces', 'audience');

        return response()->view('pages.admin.music-library', $data)
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, MusicLibrary $library)
    {
        $language = $request->input('language', 'ps');
        abort_unless(in_array($language, config('music-library.languages'), true), 422);
        $data = $request->validate([
            'recording' => ['required', 'file', 'max:61440', 'extensions:mp3,wav'],
            'name' => ['required', 'string', 'max:120'],
            'permission' => ['required', 'string', 'max:160'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'rights' => ['required', 'accepted'],
            'instrumental' => ['sometimes', 'accepted'],
            'style' => ['required', Rule::in(array_keys($library->usableStyles($language)))],
        ]);
        unset($data['recording']);
        $data['language'] = $language;
        $data['instrumental'] = $request->boolean('instrumental');
        $data['owner'] = $request->user()->id;
        $library->add($request->file('recording'), $data);

        return $this->saved($request, ['language'=>$language, 'section'=>$data['style']]);
    }

    public function update(Request $request, MusicLibrary $library, string $id)
    {
        $action = $request->validate(['action' => 'required|in:approve,reject,on,off,save,move,delete'])['action'];
        $library->change(function (&$catalog) use ($id, $action, $request, $library) {
            abort_unless(isset($catalog['pieces'][$id]), 404);
            $piece = &$catalog['pieces'][$id];
            $language = MusicLibrary::language($piece);
            abort_unless(in_array($language, config('music-library.languages'), true), 404);
            if ($action === 'move') {
                $targets = $library->usableStyles($language);
                $piece['style'] = $request->validate(['style'=>['required', Rule::in(array_keys($targets))]])['style'];
                return;
            }
            if ($action === 'delete') {
                $request->validate(['confirm' => 'required|accepted']);
                unset($catalog['pieces'][$id]);

                return;
            }
            abort_unless(in_array($piece['state'], ['review', 'approved', 'rejected'], true), 409);
            if ($action === 'save') {
                $data = $request->validate(['mode' => 'required|in:style,direct', 'start' => 'required|integer|min:0|max:'.max(0, $piece['seconds'] - 30)]);
                $piece['mode'] = $data['mode'];
                $piece['start'] = (int) $data['start'];
                if (in_array($piece['style'] ?? '', \App\Services\Pashto\OpenMusic::REFERENCE_STYLES, true)) {
                    $piece['ghazal_start'] = $piece['start'];
                    $piece['manual_start'] = true;
                }
            } elseif ($action === 'approve' || $action === 'reject') {
                $piece['state'] = $action === 'approve' ? 'approved' : 'rejected';
                $piece['on'] = $action === 'approve';
            } else {
                abort_unless($piece['state'] === 'approved', 409);
                $piece['on'] = $action === 'on';
            }
        });
        if ($action === 'delete') {
            File::deleteDirectory($library->root().'/'.$id);
        }

        return $this->saved($request);
    }

    public function audience(Request $request, MusicLibrary $library)
    {
        $value = $request->validate(['audience' => 'required|in:off,admins,everyone'])['audience'];
        $library->change(function (&$catalog) use ($value) {
            $catalog['audience'] = $value;
        });

        return $this->saved($request);
    }

    private function saved(Request $request, array $params = [])
    {
        return $request->expectsJson() ? response()->json(['saved'=>true])
            : to_route('admin.library', $params)->with('success', __('songs.saved'));
    }

    public function audio(MusicLibrary $library, string $id, string $track)
    {
        $piece = $library->catalog()['pieces'][$id] ?? abort(404);
        $file = $library->root().'/'.$id.'/'.($track === 'original' ? 'original.'.$piece['format'] : 'music.mp3');
        abort_unless(is_file($file), 404);

        return response()->file($file, ['Content-Type' => str_ends_with($file, '.wav') ? 'audio/wav' : 'audio/mpeg',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex'])->setPrivate();
    }
}
