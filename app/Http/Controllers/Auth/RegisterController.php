<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\WelcomeMail;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\EmailVerificationPolicy;
use App\Services\TurnstileVerifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function show(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:200', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'language' => ['nullable', 'in:ps,fa,ur,ar,hi,en'],
        ]);
        if (! app(TurnstileVerifier::class)->passes($request->input('cf-turnstile-response'), $request->ip())) {
            throw ValidationException::withMessages([
                'cf-turnstile-response' => "We couldn't verify this signup. Please try again.",
            ]);
        }

        $bonus = (int) \App\Services\PricingService::DEFAULTS['free_tier_bonus'];
        try {
            $bonus = app(AdminSettingsService::class)->get('free_tier_bonus', \App\Services\PricingService::DEFAULTS['free_tier_bonus']);
        } catch (\Exception $e) {
        }
        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'preferred_language' => $validated['language'] ?? 'en',
            'credit_balance' => $bonus,
            'role' => 'user',
            'is_active' => true,
        ]);
        Auth::login($user);

        if (app(EmailVerificationPolicy::class)->enabled()) {
            $user->sendEmailVerificationNotification();
        }

        // Send welcome email queued — does not block registration
        try {
            Mail::to($user->email)->queue(new WelcomeMail($user, $bonus));
        } catch (\Exception $e) {
            // Email failure must never break registration
            Log::warning('Welcome email failed: '.$e->getMessage());
        }

        if (app(EmailVerificationPolicy::class)->enabled()) {
            return redirect()->route('verification.notice')->with('success',
                'Your account was created. Check your email and verify your address before using Shrang.');
        }

        return redirect()->route('create')->with('success', 'Welcome to Shrang! You have '.$bonus.' free credits.');
    }
}
