<?php

namespace App\Notifications;

use App\Mail\ShrangTransactionalMail;
use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;

class ResetPassword extends BaseResetPassword
{
    public function toMail($notifiable): ShrangTransactionalMail
    {
        return (new ShrangTransactionalMail(
            __('copy.reset_subject'),
            'emails.reset-password',
            [
                'actionUrl' => $this->resetUrl($notifiable),
                'actionText' => __('copy.reset_button'),
                'expireMinutes' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
            ],
        ))->to($notifiable->routeNotificationFor('mail', $this));
    }
}
