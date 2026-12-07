<?php

namespace App\Http\Middleware;

use App\Services\InterfaceLinks;
use Closure;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PreviewGuestPage extends RedirectIfAuthenticated
{
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        [$locale] = InterfaceLinks::split($request->route()?->getName());
        if ($request->isMethodSafe()
            && $request->user()?->isAdmin()
            && $request->session()->get('interface_preview') === $locale) {
            return $next($request);
        }

        return parent::handle($request, $next, ...$guards);
    }
}
