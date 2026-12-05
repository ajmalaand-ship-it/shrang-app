<?php

namespace App\Http\Middleware;

use App\Services\LanguageService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function __construct(private readonly LanguageService $languageService) {}

    public function handle(Request $request, Closure $next): Response
    {
        $locale    = $this->resolveLocale($request);
        $direction = $this->languageService->getDirection($locale);

        App::setLocale($locale);
        Session::put('locale', $locale);

        view()->share('locale', $locale);
        view()->share('direction', $direction->value);
        view()->share('isRtl', $direction->value === 'rtl');

        return $next($request);
    }

    private function resolveLocale(Request $request): string
    {
        $locale = $request->query('lang');
        if (is_string($locale) && ! $request->routeIs('create', 'discover')) {
            return $this->languageService->resolveInterface($locale);
        }

        if (Auth::check()) {
            $preferred = Auth::user()->preferred_language ?? '';
            if ($preferred !== '') {
                return $this->languageService->resolveInterface($preferred);
            }
        }

        if (Session::has('locale')) {
            return $this->languageService->resolveInterface(
                (string) Session::get('locale')
            );
        }

        return config('app.locale', 'en');
    }
}
