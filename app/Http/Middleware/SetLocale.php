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
            (string) ($user?->preferred_language ?: $request->session()->get('locale', 'en'))
        );
        if ($request->routeIs('admin.*')) {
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

        app()->setLocale($locale);
        $direction = $this->languages->getDirection($locale)->value;
        view()->share(['locale' => $locale, 'direction' => $direction, 'isRtl' => $direction === 'rtl']);

        $response = $next($request);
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
