<?php

namespace App\Mail;

use App\Models\User;
use App\Services\MailReputation;
use App\Services\SignupBonusService;
use App\Services\VitalMail;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class WelcomeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly User $user,
        public readonly int $credits,
    ) {}

    public static function afterVerification(User $user, int $credits): void
    {
        try {
            $current = $user->fresh();
            if (! $current?->is_active || ! $current->hasVerifiedEmail() || $current->email !== $user->email
                || MailReputation::undeliverable($current->email)) {
                return;
            }
            VitalMail::send('Welcome', fn () => Mail::to($current)->send(new self($current, $credits)));
        } catch (\Throwable) {
            // Delivery failures cannot invalidate verification or replay a grant.
            logger()->warning('Welcome email could not be sent.');
        }
    }

    public function send($mailer)
    {
        $current = $this->user->fresh();
        if (! $current?->hasVerifiedEmail() || $current->email !== $this->user->email || MailReputation::undeliverable($current->email)) {
            return null;
        }
        $this->locale($current->preferredLocale());

        return parent::send($mailer);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('pages.mail.welcome_subject'),
            using: LocalizedBrandHeaders::callbacks(),
        );
    }

    public function content(): Content
    {
        $current = $this->user->fresh();
        $bonus = app(SignupBonusService::class);
        $verificationBonus = $current && $bonus->canPromiseVerificationBonus($current)
            ? $bonus->amount($current) : null;

        return new Content(
            view: 'emails.welcome',
            with: [
                'name' => $this->user->name,
                'credits' => $this->credits,
                'verificationBonus' => $verificationBonus,
                'actionUrl' => \App\Services\InterfaceLinks::route('create'),
                'actionText' => __('pages.mail.welcome_button'),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
