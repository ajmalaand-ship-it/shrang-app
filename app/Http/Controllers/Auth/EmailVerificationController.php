<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        if (! $request->hasValidSignature()) {
            $expired = $request->integer('expires') > 0 && $request->integer('expires') < now()->timestamp;

            return redirect()->route('verification.notice')->with('error', $expired
                ? 'This verification link has expired. Please request a new one.'
                : 'This verification link is invalid. Please request a new one.');
        }

        $user = $request->user();
        if (! hash_equals((string) $user->getKey(), $id)
            || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return redirect()->route('verification.notice')
                ->with('error', 'This verification link does not match your account.');
        }

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('create')->with('info', 'Your email address is already verified.');
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect()->route('create')->with('success', 'Your email address has been verified successfully.');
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
