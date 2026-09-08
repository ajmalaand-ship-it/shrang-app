<?php

namespace App\Notifications;

use App\Mail\ShrangTransactionalMail;
use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;

class ResetPassword extends BaseResetPassword
{
    public function toMail($notifiable): ShrangTransactionalMail
    {
        return (new ShrangTransactionalMail(
            'Reset your Shrang password',
            'emails.reset-password',
            [
                'actionUrl' => $this->resetUrl($notifiable),
                'actionText' => 'Reset Password',
                'expireMinutes' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
            ],
        ))->to($notifiable->routeNotificationFor('mail', $this));
    }
}
