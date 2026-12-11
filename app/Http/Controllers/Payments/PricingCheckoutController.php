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

    public function start(Request $request, CreditPackage $package): RedirectResponse
    {
        abort_unless($package->is_active, 404);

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
            return redirect()->to(InterfaceLinks::route('pricing', locale: $selection['locale'] ?? null));
        }

        return response()->view('pages.credits.resume', ['package' => $package])
            ->header('Cache-Control', 'private, no-store');
    }

    public static function afterAuth(Request $request, string $fallback): string
    {
        return $request->session()->has(self::SESSION_KEY) ? route('pricing.resume') : $fallback;
    }
}
