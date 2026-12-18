<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Payments\PricingCheckoutController;
use App\Models\User;
use App\Services\AccountWriteGuard;
use App\Services\SignupBonusService;
use App\Services\EmailVerificationPolicy;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class EmailVerificationController extends Controller
{
    public function notice(Request $request): View|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->to(PricingCheckoutController::afterAuth($request, route('create')))->with('info', __('ui.verification_notices.already_verified'));
        }

        return view('auth.verify-email', ['undeliverable' => app(EmailVerificationPolicy::class)->needsCorrection($request->user())]);
    }

    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        $authenticatedUserId = Auth::guard('web')->id();

        if (! $request->hasValidSignature()) {
            $expired = $request->integer('expires') > 0 && $request->integer('expires') < now()->timestamp;

            return redirect()->to(\App\Services\InterfaceLinks::route('login'))->withErrors(['email' => $expired
                ? __('ui.verification_links.expired')
                : __('ui.verification_links.invalid')]);
        }

        $user = User::query()->find($id);
        if (! $user
            || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return redirect()->to(\App\Services\InterfaceLinks::route('login'))->withErrors([
                'email' => __('ui.validation_messages.this_shrang_verification_link_does_not_match'),
            ]);
        }

        if ($user->hasVerifiedEmail() && $user->signup_bonus_status !== 'pending') {
            return redirect()->to(\App\Services\InterfaceLinks::route('login'))->with('success', __('ui.notices_labels.emailverification_email_already_verified_you_can_log'));
        }

        $message = DB::transaction(function () use ($user, $hash) {
            $bonus = app(SignupBonusService::class);
            // Serialize verification and its grant; failures remain retryable with the same signed link.
            DB::table('signup_bonus_state')->where('id', 1)->lockForUpdate()->firstOrFail();
            $current = AccountWriteGuard::lock((string) $user->id);
            // Address correction can race a previously signed verification link.
            abort_unless(hash_equals(sha1($current->getEmailForVerification()), $hash), 403);
            if (! $current->hasVerifiedEmail() && $current->markEmailAsVerified()) {
                event(new Verified($current));
            }

            return $bonus->message($bonus->grant($current), $current);
        });

        app(\App\Services\CreditGifts::class)->claim($user->fresh());

        if ((string) $authenticatedUserId === (string) $user->getAuthIdentifier()) {
            return redirect()->to(PricingCheckoutController::afterAuth($request, route('dashboard')))->with(
                'success',
                $user->signup_bonus_status === 'legacy' ? __('ui.verification_links.account_verified') : $message
            );
        }

        return redirect()->to(\App\Services\InterfaceLinks::route('login'))->with('success', $user->signup_bonus_status === 'legacy' ? __('ui.verification_links.can_log_in') : $message);
    }

    public function resend(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('create')->with('info', __('ui.verification_notices.already_verified'));
        }

        $policy = app(EmailVerificationPolicy::class);
        $user = $request->user();
        if ($policy->needsCorrection($user)) {
            if (! $request->has('corrected_email')) {
                return redirect()->route('verification.notice');
            }
            $user = $policy->correct($request, $user);
            try {
                $user->sendEmailVerificationNotification();
            } catch (\Exception) {
                return redirect()->route('verification.notice')->with('error', __('ui.notices_labels.account_your_email_was_updated_but_the'));
            }

            return redirect()->route('verification.notice')->with('success', __('ui.notices_labels.account_profile_updated_please_verify_your_new'));
        }
        if ($request->has('corrected_email')) {
            return redirect()->route('verification.notice');
        }
        $user->sendEmailVerificationNotification();

        return back()->with('success', __('ui.notices_labels.emailverification_a_new_verification_email_has_been'));
    }
}
