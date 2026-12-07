<?php
namespace App\Http\Controllers\Auth;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;
class ResetPasswordController extends Controller
{
    public function show(Request $request, string $token): View
    {
        return view("auth.reset-password", ["token" => $token, "email" => $request->email]);
    }
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            "token"    => ["required"],
            "email"    => ["required", "email"],
            "password" => ["required", "min:8", "confirmed"],
        ]);
        $status = Password::reset(
            $request->only("email", "password", "password_confirmation", "token"),
            function ($user, $password) {
                $user->forceFill(["password" => $password])
                     ->setRememberToken(Str::random(60));
                $user->save();
                event(new PasswordReset($user));
            }
        );
        return $status === Password::PASSWORD_RESET
            ? redirect()->to(\App\Services\InterfaceLinks::route('login'))->with("success", __('ui.notices_labels.resetpassword_password_reset_please_log_in'))
            : back()->withErrors(["email" => __($status)]);
    }
}
