<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Payments\PricingCheckoutController;
use App\Mail\WelcomeMail;
use App\Models\User;
use App\Services\EmailVerificationPolicy;
use App\Services\LanguageService;
use App\Services\SignupBonusService;
use App\Services\TurnstileVerifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function show(Request $request): View
    {
        // Only carry supported Create choices, never a client-provided return URL.
        $language = $request->query('lang');
        if ($request->query('mode') === 'bed') {
            redirect()->setIntendedUrl(route('create', ['mode' => 'bed']));
        } elseif (in_array($language, LanguageService::GENERATION, true)) {
            redirect()->setIntendedUrl(route('create', ['lang' => $language]));
        }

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
                'cf-turnstile-response' => __('ui.validation_messages.we_couldn_t_verify_this_signup_please'),
            ]);
        }

        app(\App\Services\ReminderAddress::class)->checkSignup($validated['email'], $request->ip());

        $user = DB::transaction(function () use ($validated, $request) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'preferred_language' => app()->getLocale() !== 'en' ? app()->getLocale()
                    : app(\App\Services\LanguageService::class)->resolveInterface($validated['language'] ?? 'en'),
                'credit_balance' => 0,
                'role' => 'user',
                'is_active' => true,
            ]);
            $user->forceFill(['has_login_password' => true, 'signup_bonus_status' => 'pending', 'signup_bonus_ip_hash' => app(SignupBonusService::class)->ipHash($request->ip())])->save();

            $user->forceFill(app(\App\Services\UserRegions::class)->signup($request, $user))
                    ->forceFill(app(\App\Services\GoogleMeasurement::class)->signupAttributes($request))->save();
            return $user;
        });
        Auth::login($user);
        if ($request->hasSession()) {
            $request->session()->forget('interface_auth_choice');
        }

        if (\App\Services\MailReputation::undeliverable($user->email)) {
            return redirect()->route('verification.notice');
        }

        $requiresVerification = app(EmailVerificationPolicy::class)->enabled() || app(\App\Services\CreditGifts::class)->awaitsVerification($user);
        if ($requiresVerification) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (\Throwable) {
                // The failure was reported. Still deliver the independent welcome message.
                Log::warning('Registration verification email could not be sent.');
            }
        }

        // Delivery failure must not undo registration.
        try {
            \App\Services\VitalMail::send('Welcome', fn () => Mail::to($user)->send(new WelcomeMail($user, 0)));
        } catch (\Throwable $e) {
            // Email failure must never break registration
            Log::warning('Welcome email could not be sent.');
        }

        if ($requiresVerification) {
            return redirect()->route('verification.notice')->with('success',
                app(SignupBonusService::class)->message('pending'));
        }

        return redirect()->to(PricingCheckoutController::afterAuth($request, route('create')))->with('success', app(SignupBonusService::class)->message('pending'));
    }
}
