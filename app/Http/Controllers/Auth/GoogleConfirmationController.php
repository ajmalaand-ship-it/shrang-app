<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\GoogleAccountConfirmation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GoogleConfirmationController extends Controller
{
    public function show(Request $request, GoogleAccountConfirmation $confirmation)
    {
        return $confirmation->pending($request) ? view('auth.confirm-google-login') : $this->restart();
    }

    public function verify(Request $request, GoogleAccountConfirmation $confirmation)
    {
        try {
            $user = $confirmation->confirm($request, $request->input('code'));
            if (! $user) {
                return back()->withErrors(['confirmation' => 'The code is incorrect. Try again.']);
            }
            Auth::login($user, true);
            $request->session()->regenerate();

            return redirect()->route('create')->with('success', 'Google Login added to your Shrang account.');
        } catch (\Throwable $e) {
            return $this->restart();
        }
    }

    public function resend(Request $request, GoogleAccountConfirmation $confirmation)
    {
        try {
            $confirmation->resend($request);

            return back()->with('success', 'We sent a new code to your Shrang email.');
        } catch (\Throwable $e) {
            return $confirmation->pending($request)
                ? back()->withErrors(['confirmation' => 'Unable to resend yet. Wait at least 60 seconds. You can resend up to 3 times.'])
                : $this->restart();
        }
    }

    private function restart()
    {
        return redirect()->route('login')->withErrors(['google' => 'Unable to confirm your Shrang account. Restart Google Login, or use password recovery if needed.']);
    }
}
