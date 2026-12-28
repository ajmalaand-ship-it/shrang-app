<?php

namespace App\Http\Controllers\Admin;

use App\Services\MusicLibrary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;

final class MusicLibraryController
{
    public function index(MusicLibrary $library)
    {
        return response()->view('pages.admin.music-library', $library->catalog() + ['styles' => $library->styles()])
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, MusicLibrary $library)
    {
        $data = $request->validate([
            'recording' => ['required', 'file', 'max:61440', 'extensions:mp3,wav'],
            'name' => ['required', 'string', 'max:120'],
            'permission' => ['required', 'string', 'max:160'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'rights' => ['required', 'accepted'],
            'instrumental' => ['sometimes', 'accepted'],
            'style' => ['required', Rule::in(array_keys($library->styles()))],
        ]);
        unset($data['recording']);
        $data['instrumental'] = $request->boolean('instrumental');
        $data['owner'] = $request->user()->id;
        $library->add($request->file('recording'), $data);

        return to_route('admin.library');
    }

    public function update(Request $request, MusicLibrary $library, string $id)
    {
        $action = $request->validate(['action' => 'required|in:approve,reject,on,off,save,delete'])['action'];
        $library->change(function (&$catalog) use ($id, $action, $request) {
            abort_unless(isset($catalog['pieces'][$id]), 404);
            $piece = &$catalog['pieces'][$id];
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
                if (in_array($piece['style'], ['modern_ghazal', \App\Services\Pashto\OpenMusic::STYLE], true)) {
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

        return to_route('admin.library')->with('success', __('songs.saved'));
    }

    public function audience(Request $request, MusicLibrary $library)
    {
        $value = $request->validate(['audience' => 'required|in:off,admins,everyone'])['audience'];
        $library->change(function (&$catalog) use ($value) {
            $catalog['audience'] = $value;
        });

        return to_route('admin.library')->with('success', __('songs.saved'));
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
