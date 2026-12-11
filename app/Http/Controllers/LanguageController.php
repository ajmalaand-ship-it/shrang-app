<?php

namespace App\Http\Controllers;

use App\Services\InterfaceLinks;
use App\Services\LanguageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class LanguageController extends Controller
{
    public function switch(Request $request, string $code, LanguageService $languages): RedirectResponse
    {
        $locale = $languages->resolveInterface($code);
        if ($locale !== 'en' || $code === 'en') {
            $request->session()->forget('interface_preview');
            $request->session()->put('locale', $locale);
            if ($user = $request->user()) {
                $user->update(['preferred_language' => $locale]);
            } else {
                $request->session()->put('interface_auth_choice', $locale);
            }
        }

        $return = $request->query('return');
        $previous = is_string($return) && str_starts_with($return, '/') && ! str_starts_with($return, '//')
            ? $request->getSchemeAndHttpHost().$return : url()->previous();
        $target = InterfaceLinks::route('home', locale: $locale);
        if (parse_url($previous, PHP_URL_HOST) === $request->getHost()) {
            try {
                $previousRequest = Request::create($previous);
                $matched = Route::getRoutes()->match($previousRequest);
                [$fromLocale, $name] = InterfaceLinks::split($matched->getName());
                $query = $previousRequest->query();
                if (! in_array($name, ['discover', 'create'], true)) {
                    unset($query['lang']);
                }
                if (InterfaceLinks::localized($name) || $fromLocale !== 'en' || Route::has('interface.'.$locale.'.'.$name)) {
                    $target = InterfaceLinks::route($name, $matched->parameters() + $query, locale: $locale);
                } elseif ($matched->getName() !== 'lang.switch' && $matched->getName() !== null && ! $matched->isFallback) {
                    $target = $request->getSchemeAndHttpHost().$previousRequest->getPathInfo()
                        .($query ? '?'.http_build_query($query) : '');
                }
            } catch (HttpExceptionInterface) {
                // A stale page returns to the selected homepage.
            }
        }

        return redirect()->to($target)->withHeaders(['Cache-Control' => 'no-store, no-cache']);
    }
}
