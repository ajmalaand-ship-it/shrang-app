<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ShrangTransactionalMail extends Mailable
{
    public function __construct(
        public readonly string $subjectLine,
        public readonly string $viewName,
        public readonly array $templateData = [],
        public readonly ?string $subjectKey = null,
        public readonly array $subjectParameters = [],
    ) {}

    public function send($mailer)
    {
        if ($this->locale && empty($this->templateData['isSample'])) {
            $this->locale(app(\App\Services\LanguageService::class)->resolveInterface($this->locale));
        }

        $sent = parent::send($mailer);
        // Laravel's notification dispatcher does not return the mail receipt to the caller.
        if (empty($this->templateData['isSample']) && in_array($this->viewName, ['emails.verify-email', 'emails.reset-password', 'emails.confirm-google-login'], true)) {
            \App\Services\VitalMail::checkReceipt($sent);
        }

        return $sent;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: isset($this->subjectKey) ? \App\Services\ArabicCount::label($this->subjectKey, $this->subjectParameters) : $this->subjectLine,
            using: in_array($this->viewName, [
                'emails.verify-email', 'emails.reset-password', 'emails.confirm-google-login',
                'emails.purchase-thanks', 'emails.support-confirmation', 'emails.support-owner',
                'emails.account-deleted', 'emails.welcome', 'emails.credit-gift',
            ], true) ? AccountMessage::callbacks() : LocalizedBrandHeaders::callbacks(),
        );
    }

    public function content(): Content
    {
        return new Content(view: $this->viewName, with: $this->templateData);
    }
}
