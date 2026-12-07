<?php

namespace App\Notifications;

use App\Mail\ShrangTransactionalMail;
use Illuminate\Auth\Notifications\VerifyEmail as BaseVerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class VerifyEmail extends BaseVerifyEmail implements ShouldQueue
{
    use Queueable;

    public function toMail($notifiable): ShrangTransactionalMail
    {
        return (new ShrangTransactionalMail(
            __('pages.mail.verify_subject'),
            'emails.verify-email',
            [
                'actionUrl' => $this->verificationUrl($notifiable),
                'actionText' => __('pages.mail.verify_button'),
            ],
        ))->to($notifiable->routeNotificationFor('mail', $this));
    }
}
