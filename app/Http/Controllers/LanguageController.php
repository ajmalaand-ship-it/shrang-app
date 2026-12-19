<?php

namespace App\Http\Controllers;

use App\Services\InterfaceLinks;
use App\Services\LanguageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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

        return redirect()->to(InterfaceLinks::legacyTarget($request, $locale))
            ->withHeaders(['Cache-Control' => 'no-store, no-cache'])
            ->withCookie(cookie('locale', $locale, 60 * 24 * 365));
    }
}
