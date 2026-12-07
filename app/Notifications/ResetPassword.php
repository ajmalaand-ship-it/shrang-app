<?php

namespace App\Notifications;

use App\Mail\ShrangTransactionalMail;
use Illuminate\Auth\Notifications\ResetPassword as BaseResetPassword;

class ResetPassword extends BaseResetPassword
{
    protected function resetUrl($notifiable)
    {
        if (static::$createUrlCallback) {
            return parent::resetUrl($notifiable);
        }

        return \App\Services\InterfaceLinks::route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], locale: $notifiable->preferredLocale());
    }

    public function toMail($notifiable): ShrangTransactionalMail
    {
        return (new ShrangTransactionalMail(
            __('pages.mail.reset_subject'),
            'emails.reset-password',
            [
                'actionUrl' => $this->resetUrl($notifiable),
                'actionText' => __('pages.mail.reset_button'),
                'expireMinutes' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
            ],
        ))->to($notifiable->routeNotificationFor('mail', $this));
    }
}
