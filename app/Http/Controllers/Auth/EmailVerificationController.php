<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountWriteGuard;
use App\Services\SignupBonusService;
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
            return redirect()->route('create')->with('info', 'Your email address is already verified.');
        }

        return view('auth.verify-email');
    }

    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        $authenticatedUserId = Auth::guard('web')->id();

        if (! $request->hasValidSignature()) {
            $expired = $request->integer('expires') > 0 && $request->integer('expires') < now()->timestamp;

            return redirect()->route('login')->withErrors(['email' => $expired
                ? 'This Shrang verification link has expired. Please log in to request a new one.'
                : 'This Shrang verification link is invalid. Please log in to request a new one.']);
        }

        $user = User::query()->find($id);
        if (! $user
            || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return redirect()->route('login')->withErrors([
                'email' => 'This Shrang verification link does not match an account. Please request a new one.',
            ]);
        }

        if ($user->hasVerifiedEmail() && $user->signup_bonus_status !== 'pending') {
            return redirect()->route('login')->with('success', 'Email already verified. You can log in.');
        }

        $message = DB::transaction(function () use ($user) {
            $bonus = app(SignupBonusService::class);
            // Serialize verification and its grant; failures remain retryable with the same signed link.
            DB::table('signup_bonus_state')->where('id', 1)->lockForUpdate()->firstOrFail();
            $current = AccountWriteGuard::lock((string) $user->id);
            if (! $current->hasVerifiedEmail() && $current->markEmailAsVerified()) {
                event(new Verified($current));
            }

            return $bonus->message($bonus->grant($current));
        });

        if ((string) $authenticatedUserId === (string) $user->getAuthIdentifier()) {
            return redirect()->route('dashboard')->with(
                'success',
                $user->signup_bonus_status === 'legacy' ? 'Email verified successfully. Your account is now verified.' : $message
            );
        }

        return redirect()->route('login')->with('success', $user->signup_bonus_status === 'legacy' ? 'Email verified successfully. You can now log in.' : $message);
    }

    public function resend(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('create')->with('info', 'Your email address is already verified.');
        }

        $request->user()->sendEmailVerificationNotification();

        return back()->with('success', 'A new verification email has been sent.');
    }
}
