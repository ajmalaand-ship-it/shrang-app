<?php

namespace App\Http\Controllers\Payments;

use App\Models\CreditPackage;
use App\Services\InterfaceLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class PricingCheckoutController
{
    public const SESSION_KEY = 'pricing.package';

    public static function unavailable(string $page = 'credits', ?string $locale = null): RedirectResponse
    {
        return redirect()->to(InterfaceLinks::route($page, locale: $locale))
            ->with('choose_another_pack', true);
    }

    public function start(Request $request, CreditPackage $package): RedirectResponse
    {
        if (! $package->is_active) {
            $request->session()->forget(self::SESSION_KEY);

            return self::unavailable('pricing');
        }

        if ($request->user()) {
            return redirect()->to(InterfaceLinks::route('pricing'));
        }

        $request->session()->put(self::SESSION_KEY, [
            'id' => $package->id,
            'locale' => app()->getLocale(),
        ]);

        return redirect()->to(InterfaceLinks::route('register'));
    }

    public function resume(Request $request): Response|RedirectResponse
    {
        $selection = $request->session()->pull(self::SESSION_KEY);
        $package = $selection ? CreditPackage::whereKey($selection['id'])->where('is_active', true)->first() : null;

        if (! $package) {
            return $selection
                ? self::unavailable('pricing', $selection['locale'] ?? null)
                : redirect()->to(InterfaceLinks::route('pricing'));
        }

        return response()->view('pages.credits.resume', ['package' => $package])
            ->header('Cache-Control', 'private, no-store');
    }

    public static function afterAuth(Request $request, string $fallback): string
    {
        if ($request->session()->has(self::SESSION_KEY)) {
            return route('pricing.resume');
        }

        // Resume only known local destinations after Google sign-in or email verification.
        $intended = $request->session()->get('url.intended');
        $songPrefix = route('create').'?lang=';
        if ($intended === route('create', ['mode' => 'bed'])
            || (! app()->isLocale('en') && $intended === InterfaceLinks::route('create'))
            || $intended === route('interface.fa-ir.create', ['mode' => 'bed'])
            || (is_string($intended) && str_starts_with($intended, $songPrefix)
                && in_array(substr($intended, strlen($songPrefix)), \App\Services\LanguageService::GENERATION, true))) {
            return $request->session()->pull('url.intended');
        }
        if (is_string($intended) && (str_starts_with($intended, url('/credits/gift/pack').'/')
            || str_starts_with($intended, route('credits').'?ask='))) {
            return $request->session()->pull('url.intended');
        }

        return $fallback;
    }
}
