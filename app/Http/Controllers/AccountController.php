<?php

namespace App\Http\Controllers;

use App\Services\AccountDeletionService;
use App\Services\EmailVerificationPolicy;
use App\Services\GoogleDeletionReauthentication;
use App\Services\MediaStorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function __construct(private readonly MediaStorageService $mediaStorage) {}

    public function show(Request $request): View
    {
        return view('pages.account.index', [
            'user' => auth()->user(),
            'googleDeletionVerified' => app(GoogleDeletionReauthentication::class)->valid($request),
            'googleConnected' => auth()->user()->socialIdentities()->where('provider', 'google')->exists(),
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $user = auth()->user();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$user->id],
        ]);
        $policy = app(EmailVerificationPolicy::class);
        $emailChanged = $policy->saveProfile($user, $validated);
        if ($emailChanged && $policy->needsCorrection($user)) {
            return redirect()->route('verification.notice');
        }

        if ($emailChanged && app(EmailVerificationPolicy::class)->enabled()) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (\Exception $e) {
                return redirect()->route('verification.notice')->with('error',
                    __('ui.notices_labels.account_your_email_was_updated_but_the'));
            }

            return redirect()->route('verification.notice')->with('success',
                __('ui.notices_labels.account_profile_updated_please_verify_your_new'));
        }

        return redirect()->route('account')->with('success', __('ui.notices_labels.account_profile_updated'));
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'song_language' => ['sometimes', 'required', 'string', \Illuminate\Validation\Rule::in(\App\Services\LanguageService::GENERATION)],
            'preferred_language' => [
                'required_without:song_language',
                \Illuminate\Validation\Rule::in(array_keys(app(\App\Services\LanguageService::class)->interfaceLocales())),
            ],
        ]);
        auth()->user()->update($validated);

        return redirect()->route('account')->with('success', __('ui.notices_labels.account_preferences_saved'));
    }

    public function requestPasswordSetup(Request $request): RedirectResponse
    {
        abort_unless($request->user()->socialIdentities()->where('provider', 'google')->exists(), 403);
        // Reuse the normal broker and email proof, including its token expiry and throttle.
        try {
            \Illuminate\Support\Facades\Password::sendResetLink(['email' => $request->user()->email]);
        } catch (\Throwable) {
            \Illuminate\Support\Facades\Log::warning('Password setup request could not be completed.');
        }

        return redirect()->route('account')->with('success', __('ui.notices_labels.account_if_the_request_can_be_completed'));
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);
        auth()->user()->update([
            'password' => $validated['password'],
        ]);

        return redirect()->route('account')->with('success', __('ui.notices_labels.account_password_changed'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        try {
            if (! app(GoogleDeletionReauthentication::class)->valid($request)) {
                $linked = $user->socialIdentities()->where('provider', 'google')->exists();
                $request->validate(['password' => ['required', 'string', 'current_password']], [
                    'password.required' => $linked ? __('ui.product.google_verify_again') : __('ui.validation_messages.enter_your_current_password'),
                    'password.string' => __('ui.validation_messages.incorrect_password'),
                    'password.current_password' => __('ui.validation_messages.incorrect_password'),
                ]);
            }
            $result = app(AccountDeletionService::class)->delete($user);
        } catch (ValidationException $error) {
            // Only fixed, known user-facing reasons may leave the deletion boundary.
            $reason = $error->errors()['password'][0] ?? $error->errors()['account'][0] ?? '';
            $messages = [
                'A payment needs review before this account can be deleted.' => __('ui.account_messages.a_payment_needs_review_before_this_account'),
                'A credit charge needs review before this account can be deleted.' => __('ui.account_messages.a_credit_charge_needs_review_before_this'),
                __('ui.product.google_verify_again') => __('ui.product.google_verify_again'),
                'Enter your current password.' => __('ui.validation_messages.enter_your_current_password'),
                'Incorrect password.' => __('ui.validation_messages.incorrect_password'),
                'A payment dispute is still open. Please try again after it is resolved.' => __('ui.account_messages.a_payment_dispute_is_still_open_please'),
                'A refund is still being processed. Please try again after it finishes.' => __('ui.account_messages.a_refund_is_still_being_processed_please'),
                'A payment update needs review before this account can be deleted.' => __('ui.account_messages.a_payment_update_needs_review_before_this'),
            ];
            $message = $messages[$reason] ?? __('ui.account_deletion.try_again');
            $key = isset($error->errors()['password']) ? 'password' : 'account';

            return redirect()->to(route('account').'#delete-account')
                ->withErrors([$key => $message])->with('deletion_error', $message);
        } catch (\Throwable) {
            return redirect()->to(route('account').'#delete-account')
                ->with('deletion_error', __('ui.account_deletion.try_again'));
        }
        if ($result === 'recovery_required' && $user->fresh()?->is_active) {
            return redirect()->to(route('account').'#delete-account')
                ->with('deletion_error', __('ui.account_deletion.try_again'));
        }
        $request->session()->forget(GoogleDeletionReauthentication::KEY);
        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if (in_array($result, ['complete', 'accepted'], true) || ! $user->fresh()) {
            return redirect('/')->with('success', __('ui.notices_labels.account_your_account_has_been_deleted'));
        }

        return redirect('/')->with('error', __('ui.notices_labels.account_account_access_is_unavailable_if_deletion'));
    }
}
