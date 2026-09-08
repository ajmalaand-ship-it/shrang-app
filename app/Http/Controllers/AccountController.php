<?php

namespace App\Http\Controllers;

use App\Services\EmailVerificationPolicy;
use App\Services\MediaStorageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function __construct(private readonly MediaStorageService $mediaStorage) {}

    public function show(Request $request): View
    {
        return view('pages.account.index', [
            'user' => auth()->user(),
            'googleDeletionVerified' => app(\App\Services\GoogleDeletionReauthentication::class)->valid($request),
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
            // Default language for new songs — full song-generation language list.
            'locale' => ['required', 'in:ps,fa_af,fa_ir,ur,ar,hi,en,fa'],
        ]);
        auth()->user()->update($validated);

        return redirect()->route('account')->with('success', 'Preferences saved.');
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
        if (! app(\App\Services\GoogleDeletionReauthentication::class)->valid($request)) {
            $request->validate([
                'password' => ['required', 'current_password'],
            ]);
        }
        $user = auth()->user();
        try {
            $result = app(\App\Services\AccountDeletionService::class)->delete($user);
        } catch (\Illuminate\Validation\ValidationException $error) { throw $error; } catch (\Throwable) {
            return redirect()->route('account')->with('error', 'Account deletion could not start safely. Please try again later or contact support.');
        }
        if ($result === 'recovery_required' && $user->fresh()?->is_active) {
            return redirect()->route('account')->with('error', 'Account deletion could not finish. Your account has been restored; please try again later.');
        }
        $request->session()->forget(\App\Services\GoogleDeletionReauthentication::KEY);
        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($result === 'complete') return redirect('/')->with('success', 'Your account has been deleted.');
        return redirect('/')->with('error', 'Account access is unavailable. If deletion is awaiting recovery, please contact support.');
    }
}
