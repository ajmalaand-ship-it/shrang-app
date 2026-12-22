<?php

namespace App\Http\Middleware;

use App\Services\InterfaceLinks;
use App\Services\LanguageService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function __construct(private readonly LanguageService $languages) {}

    public function handle(Request $request, Closure $next): Response
    {
        [$urlLocale, $route] = InterfaceLinks::split($request->route()?->getName());
        $user = $request->user();
        $preview = $user?->isAdmin() ? $request->session()->get('interface_preview') : null;
        $preview = is_string($preview) && array_key_exists($preview, config('interface.locales')) ? $preview : null;
        $public = $urlLocale !== 'en' || InterfaceLinks::localized($route) || $route === 'not-found';
        if ($urlLocale !== 'en') {
            abort_unless($this->languages->resolveInterface($urlLocale) === $urlLocale || $preview === $urlLocale, 404);
        }

        $locale = $public ? $urlLocale : $this->languages->resolveInterface(
            (string) ($user?->preferred_language ?: $request->session()->get('locale', $request->cookie('locale', 'en')))
        );
        if (! $request->route() && $request->segment(1) === 'en') {
            $locale = 'en';
        } elseif ($request->routeIs('admin.*')) {
            $locale = 'en';
        } elseif ($preview) {
            $locale = $public ? $urlLocale : $preview;
            $request->attributes->set('interface_preview', true);
        } elseif (! $user && $public && $urlLocale !== 'en') {
            $request->session()->put(['locale' => $urlLocale, 'interface_auth_choice' => $urlLocale]);
        } elseif (! $user && $request->isMethod('GET') && in_array($route, ['login', 'register'], true)) {
            if ($request->session()->get('interface_auth_choice') !== 'en') {
                $request->session()->forget('interface_auth_choice');
            }
        }

        if ($route === 'song-language' && $user && ! $user->song_language && $request->session()->has('song_source_locale.'.$user->id)) {
            $locale = $this->languages->resolveInterface($request->session()->get('song_source_locale.'.$user->id));
        }

        $choice = $request->query()['ui'] ?? null;
        $workspace = $user && ! $preview && $request->isMethod('GET')
            && in_array($route, InterfaceLinks::WORKSPACE_PAGES, true)
            && ! $public && is_string($choice) && isset($this->languages->interfaceLocales()[$choice]);
        if ($workspace) {
            $locale = $choice;
        }

        app()->setLocale($locale);
        $direction = $this->languages->getDirection($locale)->value;
        view()->share(['locale' => $locale, 'direction' => $direction, 'isRtl' => $direction === 'rtl']);

        $response = $next($request);
        if (! $preview && ($request->isMethod('GET') || $request->isMethod('HEAD')) && ($response->isSuccessful() || $route === 'help.error')) {
            $clean = InterfaceLinks::cleanQuery($request, $route);
            if ($clean !== null) {
                return redirect()->to($request->url().($clean !== '' ? '?'.$clean : ''), 301);
            }
            if ($response->isSuccessful() && ($public || $workspace) && ! $request->expectsJson()) {
                $request->session()->put('locale', $locale);
                $response->headers->setCookie(cookie('locale', $locale, 60 * 24 * 365));
                // Only a switch from the same page changes a member's saved preference.
                $referrer = explode('?', (string) $request->headers->get('referer'), 2)[0];
                $previous = $request->cookie('locale');
                $switched = $user && $public && $route !== 'not-found' && is_string($previous)
                    && $previous !== $locale && isset($this->languages->interfaceLocales()[$previous])
                    && $referrer === InterfaceLinks::route($route, $request->route()->parameters(), locale: $previous);
                if (($workspace || $switched) && $user->preferred_language !== $locale) {
                    $user->update(['preferred_language' => $locale]);
                }
            }
        }
        $signedIn = $request->user();
        if ($signedIn && ! $preview && $response->getStatusCode() < 400
            && (! $user || ($request->isMethod('GET') && $response->isSuccessful() && ! $request->expectsJson()))) {
            app(\App\Services\UserRegions::class)->visit($request, $signedIn, $user && ! $request->routeIs('admin.*') ? $locale : $signedIn->preferredLocale());
        }
        if ($request->attributes->get('interface_preview')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('Cache-Control', 'private, no-store');
        }

        return $response;
    }
}
