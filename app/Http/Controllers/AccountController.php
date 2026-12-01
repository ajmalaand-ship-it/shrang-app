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
        $user->fill($validated);
        $emailChanged = $user->isDirty('email');
        if ($emailChanged) {
            $user->email_verified_at = null;
        }
        $user->save();

        if ($emailChanged && app(EmailVerificationPolicy::class)->enabled()) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (\Exception $e) {
                return redirect()->route('verification.notice')->with('error',
                    'Your email was updated, but the verification message could not be requested. Please try resending it.');
            }

            return redirect()->route('verification.notice')->with('success',
                'Profile updated. Please verify your new email address.');
        }

        return redirect()->route('account')->with('success', 'Profile updated.');
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            // Interface language (drives the app UI) — only en/ps/fa are real interface locales.
            'preferred_language' => ['required', 'in:en,ps,fa'],
        ]);
        auth()->user()->update($validated);

        return redirect()->route('account')->with('success', 'Preferences saved.');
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

        return redirect()->route('account')->with('success', 'If the request can be completed, a password setup link will arrive by email. Sign out before opening the link.');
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

        return redirect()->route('account')->with('success', 'Password changed.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        try {
            if (! app(GoogleDeletionReauthentication::class)->valid($request)) {
                $linked = $user->socialIdentities()->where('provider', 'google')->exists();
                $request->validate(['password' => ['required', 'string', 'current_password']], [
                    'password.required' => $linked ? 'Verify with Google Login again.' : 'Enter your current password.',
                    'password.string' => 'Incorrect password.',
                    'password.current_password' => 'Incorrect password.',
                ]);
            }
            $result = app(AccountDeletionService::class)->delete($user);
        } catch (ValidationException $error) {
            // Only fixed, known user-facing reasons may leave the deletion boundary.
            $reason = $error->errors()['password'][0] ?? $error->errors()['account'][0] ?? '';
            $messages = [
                'A payment needs review before this account can be deleted.' => 'A payment needs review before this account can be deleted.',
                'A credit charge needs review before this account can be deleted.' => 'A credit charge needs review before this account can be deleted.',
                'Verify with Google Login again.' => 'Verify with Google Login again.',
                'Enter your current password.' => 'Enter your current password.',
                'Incorrect password.' => 'Incorrect password.',
                'A payment dispute is still open. Please try again after it is resolved.' => 'A payment dispute is still open. Please try again after it is resolved.',
                'A refund is still being processed. Please try again after it finishes.' => 'A refund is still being processed. Please try again after it finishes.',
                'A payment update needs review before this account can be deleted.' => 'A payment update needs review before this account can be deleted.',
            ];
            $message = $messages[$reason] ?? "We couldn't delete your account right now. Please try again.";
            $key = isset($error->errors()['password']) ? 'password' : 'account';

            return redirect()->to(route('account').'#delete-account')
                ->withErrors([$key => $message])->with('deletion_error', $message);
        } catch (\Throwable) {
            return redirect()->to(route('account').'#delete-account')
                ->with('deletion_error', "We couldn't delete your account right now. Please try again.");
        }
        if ($result === 'recovery_required' && $user->fresh()?->is_active) {
            return redirect()->to(route('account').'#delete-account')
                ->with('deletion_error', "We couldn't delete your account right now. Please try again.");
        }
        $request->session()->forget(GoogleDeletionReauthentication::KEY);
        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if (in_array($result, ['complete', 'accepted'], true) || ! $user->fresh()) {
            return redirect('/')->with('success', 'Your account has been deleted.');
        }

        return redirect('/')->with('error', 'Account access is unavailable. If deletion is awaiting recovery, please contact support.');
    }
}
