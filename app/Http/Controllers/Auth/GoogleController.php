<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Payments\PricingCheckoutController;
use App\Models\SocialIdentity;
use App\Models\User;
use App\Services\EmailVerificationPolicy;
use App\Services\GoogleAccountConfirmation;
use App\Services\GoogleIdentityService;
use App\Services\SignupBonusService;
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
            [$subject, $email, $verified] = $identities->evidence($googleUser, requireVerified: false);
            if (! SocialIdentity::where('provider', 'google')->where('provider_subject', $subject)->exists()
                && ($existing = User::where('email', $email)->first())) {
                app(GoogleAccountConfirmation::class)->start($request, $existing, $subject);

                return redirect()->route('auth.google.confirm');
            }
            if (! $verified && ($linked = SocialIdentity::where('provider', 'google')->where('provider_subject', $subject)->first())) {
                app(GoogleAccountConfirmation::class)->start($request, $linked->user, $subject, confirmLinkedSignIn: true);

                return redirect()->route('auth.google.confirm');
            }
            if (! SocialIdentity::where('provider', 'google')->where('provider_subject', $subject)->exists()) {
                app(\App\Services\ReminderAddress::class)->checkSignup($email, $request->ip());
            }
            $user = DB::transaction(function () use ($googleUser, $subject, $email, $verified, $identities, $request) {
                DB::table('signup_bonus_state')->where('id', 1)->lockForUpdate()->firstOrFail();
                $identity = SocialIdentity::where('provider', 'google')->where('provider_subject', $subject)->first();
                if ($identity) {
                    $known = $identity->user;
                    // Retry only an already-proven pending grant; never verify an existing address here.
                    if ($known && $known->hasVerifiedEmail() && $known->signup_bonus_status === 'pending') {
                        app(SignupBonusService::class)->grant($known);
                    }

                    return $known;
                }
                if (User::where('email', $email)->exists()) {
                    throw new RuntimeException('Independent account access required.');
                }
                $user = User::create([
                    'email' => $email,
                    'name' => is_string($googleUser->getName()) && $googleUser->getName() !== ''
                        ? mb_substr($googleUser->getName(), 0, 255) : __('Shrang User', ['brand' => __('ui.home.brand')]),
                    'password' => str()->random(32),
                    'preferred_language' => app(\App\Services\LanguageService::class)->resolveInterface((string) $request->session()->get('interface_auth_choice', 'en')), 'credit_balance' => 0,
                    'role' => 'user', 'is_active' => true,
                ]);
                $user->forceFill(['has_login_password' => false, 'email_verified_at' => $verified ? now() : null, 'signup_bonus_status' => 'pending', 'signup_bonus_ip_hash' => app(SignupBonusService::class)->ipHash($request->ip())])->save();
                $user->forceFill(app(\App\Services\UserRegions::class)->signup($request, $user))
                    ->forceFill(app(\App\Services\GoogleMeasurement::class)->signupAttributes($request))->save();
                if ($verified) {
                    $identities->connect($user, $subject);
                    app(SignupBonusService::class)->grant($user);
                }

                return $user;
            });
            if (! $verified) {
                app(GoogleAccountConfirmation::class)->start($request, $user, $subject);

                return redirect()->route('auth.google.confirm');
            }
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->to(\App\Services\InterfaceLinks::route('login'))->withErrors(['google' => $e->getMessage()]);
        } catch (\Exception $e) {
            // Identical guidance for collisions, malformed evidence and provider failures.
            return redirect()->to(\App\Services\InterfaceLinks::route('login'))->withErrors(['google' => __('ui.product.google_sign_in_failed')]);
        }
        if (! $user || ! $user->is_active || ! app(EmailVerificationPolicy::class)->maySignIn($user)) {
            return redirect()->to(\App\Services\InterfaceLinks::route('login'))->withErrors(['google' => __('ui.validation_messages.unable_to_sign_in_with_this_account')]);
        }
        Auth::login($user, true);
        $request->session()->regenerate();
        \App\Services\InterfaceLinks::rememberAfterSignIn($request);
        if (app(EmailVerificationPolicy::class)->needsCorrection($user)) {
            return redirect()->route('verification.notice');
        }

        return redirect()->to(PricingCheckoutController::afterAuth($request, route('create')))->with('success', app(SignupBonusService::class)->message($user->fresh()->signup_bonus_status, $user));
    }
}
