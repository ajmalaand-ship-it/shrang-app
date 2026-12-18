<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Payments\PricingCheckoutController;
use App\Models\User;
use App\Services\EmailVerificationPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        // Normalize only the throttle identity; preserve existing credential matching.
        $throttleKey = 'password-login:'.hash('sha256', Str::lower(trim($validated['email'])).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            return back()->withErrors([
                'email' => \App\Services\ArabicCount::label('ui.validation_messages.too_many_login_attempts_please_try_again', ['seconds' => RateLimiter::availableIn($throttleKey)]),
            ])->onlyInput('email');
        }

        if (Auth::attempt([
            ...$validated,
            'is_active' => true,
        ], $request->boolean('remember'))) {
            $request->session()->regenerate();
            $policy = app(EmailVerificationPolicy::class);
            $user = $request->user();
            if (! $policy->maySignIn($user)) {
                $selection = $request->session()->get(PricingCheckoutController::SESSION_KEY);
                Auth::logout();
                $request->session()->invalidate();
                if ($selection) {
                    $request->session()->put(PricingCheckoutController::SESSION_KEY, $selection);
                }
                $request->session()->regenerateToken();

                // Older accounts denied sign-in must remain signed out. A second
                // password check on this same form authorizes only correction.
                if ($policy->needsCorrection($user)) {
                    if (! $request->has('corrected_email')) {
                        return back()->with('correct_address', true)->onlyInput('email');
                    }
                    RateLimiter::hit($throttleKey, 60);
                    $request->session()->flash('correct_address', true);
                    $current = $policy->correct($request, $user);
                    $request->session()->forget('correct_address');
                    try {
                        $current->sendEmailVerificationNotification();
                    } catch (\Exception) {
                        return back()->withErrors(['email' => __('ui.notices_labels.account_your_email_was_updated_but_the')]);
                    }

                    return back()->with('success', __('ui.notices_labels.account_profile_updated_please_verify_your_new'));
                }

                return back()->withErrors([
                    'email' => __('ui.validation_messages.email_verification_is_required_before_this_account'),
                ])->onlyInput('email');
            }

            // A successful password login proves historical password state without replacing the password.
            $user = $request->user();
            if (array_key_exists('has_login_password', $user->getAttributes()) && $user->has_login_password !== true) {
                $user->forceFill(['has_login_password' => true])->save();
            }
            \App\Services\InterfaceLinks::rememberAfterSignIn($request);
            RateLimiter::clear($throttleKey);
            if ($policy->needsCorrection($user)) {
                return redirect()->route('verification.notice');
            }

            if ($request->session()->has(PricingCheckoutController::SESSION_KEY)) {
                $request->session()->forget('url.intended');

                return redirect()->route('pricing.resume');
            }

            return redirect()->intended(route('create'));
        }

        RateLimiter::hit($throttleKey, 60);

        $attempted = Auth::guard('web')->getLastAttempted();
        $message = $attempted instanceof User && $attempted->socialIdentities()->where('provider', 'google')->exists()
            ? __('ui.product.google_linked_login_hint')
            : __('ui.login_notices.invalid_credentials');

        return back()->withErrors([
            'email' => $message,
        ])->onlyInput('email');
    }
}
