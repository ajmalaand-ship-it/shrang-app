<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SocialIdentity;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\EmailVerificationPolicy;
use App\Services\GoogleAccountConfirmation;
use App\Services\GoogleIdentityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Socialite\Facades\Socialite;
use RuntimeException;

class GoogleController extends Controller
{
    public function redirect(): RedirectResponse
    {
        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request, GoogleIdentityService $identities): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();
            [$subject, $email] = $identities->evidence($googleUser);
            if (! SocialIdentity::where('provider', 'google')->where('provider_subject', $subject)->exists()
                && ($existing = User::where('email', $email)->first())) {
                app(GoogleAccountConfirmation::class)->start($request, $existing, $subject);

                return redirect()->route('auth.google.confirm');
            }
            $user = DB::transaction(function () use ($googleUser, $subject, $email, $identities) {
                $identity = SocialIdentity::where('provider', 'google')->where('provider_subject', $subject)->first();
                if ($identity) {
                    return $identity->user;
                }
                if (User::where('email', $email)->exists()) {
                    throw new RuntimeException('Independent account access required.');
                }
                $bonus = (int) \App\Services\PricingService::DEFAULTS['free_tier_bonus'];
                try {
                    $bonus = app(AdminSettingsService::class)->get('free_tier_bonus', $bonus);
                } catch (\Exception $e) {
                }
                $user = User::create([
                    'email' => $email,
                    'name' => is_string($googleUser->getName()) && $googleUser->getName() !== ''
                        ? mb_substr($googleUser->getName(), 0, 255) : 'Shrang User',
                    'password' => str()->random(32),
                    'preferred_language' => 'en', 'credit_balance' => $bonus,
                    'role' => 'user', 'is_active' => true,
                ]);
                $identities->connect($user, $subject);

                return $user;
            });
        } catch (\Exception $e) {
            // Identical guidance for collisions, malformed evidence and provider failures.
            return redirect()->route('login')->withErrors(['google' => 'Unable to complete Google Login. Try again, or use password recovery if needed.']);
        }
        if (! $user || ! $user->is_active || ! app(EmailVerificationPolicy::class)->maySignIn($user)) {
            return redirect()->route('login')->withErrors(['google' => 'Unable to sign in with this account.']);
        }
        Auth::login($user, true);
        $request->session()->regenerate();
        if ($user->wasRecentlyCreated && app(EmailVerificationPolicy::class)->enabled()) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (\Exception $e) {
                return redirect()->route('verification.notice')->with('error',
                    'Please request a verification email to continue.');
            }

            return redirect()->route('verification.notice')->with('success',
                'Your account was created. Check your email and verify your address before using Shrang.');
        }

        return redirect()->route('create')->with('success', 'Welcome to Shrang!');
    }
}
