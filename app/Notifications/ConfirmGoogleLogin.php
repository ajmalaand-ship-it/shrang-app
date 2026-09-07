<?php

namespace App\Notifications;

use App\Mail\ShrangTransactionalMail;
use Illuminate\Notifications\Notification;

class ConfirmGoogleLogin extends Notification
{
    public function __construct(private readonly string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): ShrangTransactionalMail
    {
        return (new ShrangTransactionalMail('Confirm your Shrang account', 'emails.confirm-google-login',
            ['confirmationCode' => $this->code]))->to($notifiable->email);
    }
}
