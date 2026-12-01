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

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Welcome to Shrang!',
        );
    }

    public function content(): Content
    {
        $current = $this->user->fresh();
        $bonus = app(SignupBonusService::class);
        $verificationBonusMessage = $current && $bonus->canPromiseVerificationBonus($current)
            ? $bonus->message('pending') : null;
        $generationLanguageNames = array_column(app(LanguageService::class)->generationLanguages(), 'english');
        sort($generationLanguageNames);

        return new Content(
            view: 'emails.welcome',
            with: [
                'name' => $this->user->name,
                'credits' => $this->credits,
                'verificationBonusMessage' => $verificationBonusMessage,
                'generationLanguageNames' => $generationLanguageNames,
                'actionUrl' => rtrim(config('app.url'), '/').'/create',
                'actionText' => 'Start Creating',
            ],
        );
    }

    public function attachments(): array
    {
        return [];
    }
}
