<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\CreditGift;
use App\Models\CreditPackage;
use App\Services\CreditGifts;
use App\Services\InterfaceLinks;
use App\Services\LanguageService;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class GiftController extends Controller
{
    public function create(CreditPackage $package): View
    {
        abort_unless(CreditGift::available() && $package->is_active, 404);

        return view('pages.credits.gift', compact('package'));
    }

    public function store(Request $request, CreditPackage $package, PaymentService $payments): RedirectResponse
    {
        abort_unless(CreditGift::available() && $package->is_active, 404);
        $details = $request->validate([
            'recipient_email' => ['required', 'email', 'max:200'],
            'sender_name' => ['nullable', 'string', 'max:100'],
            'message' => ['nullable', 'string', 'max:200'],
            'locale' => ['required', Rule::in(array_keys(config('interface.locales')))],
        ]);
        $details['sender_name'] = $details['sender_name'] ?? $request->user()->name;

        return redirect()->away($payments->createGiftCheckout($request->user(), $package, $request, $details));
    }

    public function show(Request $request, string $gift): Response
    {
        abort_unless(CreditGift::available(), 404);
        $gift = CreditGift::with('order')->where('buyer_id', $request->user()->id)->findOrFail($gift);

        return response()->view('pages.credits.gift-status', compact('gift'))->header('Cache-Control', 'private, no-store');
    }

    public function open(Request $request, string $gift, CreditGifts $gifts): RedirectResponse
    {
        abort_unless(CreditGift::available() && $request->hasValidSignature(), 404);
        $gift = CreditGift::whereIn('status', ['pending', 'claimed'])->whereNotNull('recipient_email')->findOrFail($gift);
        if ($user = $request->user()) {
            return redirect()->route($gifts->awaitsVerification($user) ? 'verification.notice' : 'dashboard');
        }

        $request->session()->flash(CreditGift::PREFILL, $gift->recipient_email);
        $locale = app(LanguageService::class)->resolveInterface($gift->locale);

        return redirect()->to(InterfaceLinks::route($gifts->matchingAccount($gift->recipient_email) ? 'login' : 'register', locale: $locale))
            ->header('Referrer-Policy', 'no-referrer');
    }
}
