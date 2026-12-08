<?php

namespace App\Mail;

use App\Models\User;
use App\Services\LanguageService;
use App\Services\SignupBonusService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WelcomeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly User $user,
        public readonly int $credits,
    ) {}

    public function send($mailer)
    {
        $this->locale(($this->user->fresh() ?? $this->user)->preferredLocale());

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
            ? (int) app(\App\Services\AdminSettingsService::class)->get('free_tier_bonus', 20) : null;
        $languageCount = count(app(LanguageService::class)->generationLanguages());

        return new Content(
            view: 'emails.welcome',
            with: [
                'name' => $this->user->name,
                'credits' => $this->credits,
                'verificationBonus' => $verificationBonus,
                'languageCount' => $languageCount,
                'actionUrl' => rtrim(config('app.url'), '/').'/create',
                'actionText' => __('pages.mail.welcome_button'),
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
