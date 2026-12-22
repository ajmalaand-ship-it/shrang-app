<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Creation\CreateController;
use App\Services\AccountWriteGuard;
use App\Services\InterfaceLinks;
use App\Services\LanguageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class SongLanguageController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($user->song_language || $user->isAdmin()) {
            return redirect()->route('create');
        }

        $request->session()->keep(['_old_input', 'errors']);
        $default = LanguageService::interfaceProfile()['song_default'] ?? '';

        return view('pages.account.song-language', [
            'selected' => CreateController::initialLanguage($user->lastSongLanguage(), $default),
        ]);
    }

    public function store(Request $request, LanguageService $languages): RedirectResponse
    {
        $song = $request->validate(['song_language' => ['required', 'string', Rule::in(LanguageService::GENERATION)]])['song_language'];
        $id = $request->user()->id;
        $locale = DB::transaction(function () use ($id, $song, $languages) {
            $user = AccountWriteGuard::lock($id);
            if ($user->song_language || $user->isAdmin()) {
                return null;
            }

            $locale = null;
            if ($user->sync_song_interface) {
                foreach ($languages->interfaceLocales() as $code => $profile) {
                    if (($profile['song_default'] ?? null) === $song) {
                        $locale = $code;
                        $user->preferred_language = $code;
                        break;
                    }
                }
            }
            $user->song_language = $song;
            $user->sync_song_interface = false;
            $user->save();

            return $locale;
        });

        [$route, $parameters, $query] = $request->session()->pull('song_destination.'.$id, ['create', [], []]);
        if ($locale !== null) {
            $request->session()->forget('interface_preview');
            $request->session()->put('locale', $locale);
            [$prefix, $base] = InterfaceLinks::split($route);
            if ($prefix !== $locale) {
                $route = $base;
            }
            unset($query['ui']);
        }
        $request->session()->keep(['_old_input', 'errors']);
        $response = redirect()->to(url()->query(route($route, $parameters), $query));

        return $locale === null ? $response : $response->withCookie(cookie('locale', $locale, 60 * 24 * 365));
    }
}
