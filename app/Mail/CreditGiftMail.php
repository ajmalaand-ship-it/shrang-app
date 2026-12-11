<?php

namespace App\Mail;

use App\Models\CreditGift;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\Email;

final class CreditGiftMail extends Mailable
{
    public function __construct(public readonly CreditGift $gift) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: str_replace(["\r", "\n"], ' ', __('gifts.received', [
                'name' => $this->gift->displaySender(),
                'count' => $this->gift->order->purchased_credits,
            ])),
            using: [
                ...LocalizedBrandHeaders::callbacks(),
                fn (Email $email) => $email->getHeaders()->addTextHeader('Resend-Idempotency-Key', 'credit-gift-'.$this->gift->id),
            ],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.credit-gift', with: [
            'gift' => $this->gift,
            'subjectLine' => $this->envelope()->subject,
            'giftLink' => URL::temporarySignedRoute('gifts.open', $this->gift->confirmed_at->copy()->addDays(90), ['gift' => $this->gift]),
        ]);
    }
}
