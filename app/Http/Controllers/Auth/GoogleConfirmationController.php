<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Payments\PricingCheckoutController;
use App\Services\GoogleAccountConfirmation;
use App\Services\SignupBonusService;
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
                return back()->withErrors(['confirmation' => __('ui.validation_messages.the_code_is_incorrect_try_again')]);
            }
            $bonus = app(SignupBonusService::class);
            $status = $bonus->grant($user);
            Auth::login($user, true);
            $request->session()->regenerate();
            \App\Services\InterfaceLinks::rememberAfterSignIn($request);

            $message = __('ui.product.google_confirm_added');
            if (in_array($status, ['granted', 'blocked_email', 'blocked_ip'], true)) {
                $message .= ' '.$bonus->message($status, $user);
            }

            return redirect()->to(PricingCheckoutController::afterAuth($request, route('create')))->with('success', $message);
        } catch (\Throwable $e) {
            return $this->restart();
        }
    }

    public function resend(Request $request, GoogleAccountConfirmation $confirmation)
    {
        try {
            $confirmation->resend($request);

            return back()->with('success', __('ui.notices_labels.googleconfirmation_we_sent_a_new_code_to'));
        } catch (\Throwable $e) {
            return $confirmation->pending($request)
                ? back()->withErrors(['confirmation' => __('ui.validation_messages.unable_to_resend_yet_wait_at_least')])
                : $this->restart();
        }
    }

    private function restart()
    {
        return redirect()->to(\App\Services\InterfaceLinks::route('login'))->withErrors(['google' => __('ui.product.google_confirm_failed')]);
    }
}
