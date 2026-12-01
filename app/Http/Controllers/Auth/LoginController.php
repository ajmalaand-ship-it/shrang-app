<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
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
                'email' => 'Too many login attempts. Please try again in '.RateLimiter::availableIn($throttleKey).' seconds.',
            ])->onlyInput('email');
        }

        if (Auth::attempt([
            ...$validated,
            'is_active' => true,
        ], $request->boolean('remember'))) {
            $request->session()->regenerate();
            if (! app(EmailVerificationPolicy::class)->maySignIn($request->user())) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors([
                    'email' => 'Email verification is required before this account can sign in.',
                ])->onlyInput('email');
            }

            // A successful password login proves historical password state without replacing the password.
            $user = $request->user();
            if (array_key_exists('has_login_password', $user->getAttributes()) && $user->has_login_password !== true) {
                $user->forceFill(['has_login_password' => true])->save();
            }
            RateLimiter::clear($throttleKey);

            return redirect()->intended(route('create'));
        }

        RateLimiter::hit($throttleKey, 60);

        $attempted = Auth::guard('web')->getLastAttempted();
        $message = $attempted instanceof User && $attempted->socialIdentities()->where('provider', 'google')->exists()
            ? 'This account is linked to Google. Tap Google Login to sign in, or Forgot password to set a new password.'
            : 'These credentials do not match our records.';

        return back()->withErrors([
            'email' => $message,
        ])->onlyInput('email');
    }
}
