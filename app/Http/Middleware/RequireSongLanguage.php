<?php

namespace App\Http\Middleware;

use App\Services\InterfaceLinks;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireSongLanguage
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        [, $page] = InterfaceLinks::split($request->route()?->getName());
        if (! $user || $user->isAdmin() || $user->song_language || ! $request->isMethod('GET')
            || $request->ajax() || $request->expectsJson() || $request->isJson()
            || ! in_array($page, ['dashboard', 'account', 'create', 'studio.show', 'progress.show', 'progress.edit'], true)
            || (! array_key_exists('song_language', $user->getAttributes()) && ! \Illuminate\Support\Facades\Schema::hasColumn('users', 'song_language'))) {
            return $next($request);
        }

        // Only remember a matched member route. Never accept a return URL from the form.
        $request->session()->put('song_destination.'.$user->id, [
            $request->route()->getName(), $request->route()->originalParameters(), $request->query(),
        ]);
        $request->session()->flash('song_source_locale.'.$user->id, app()->getLocale());
        $request->session()->reflash();

        return redirect()->route('song-language');
    }
}
