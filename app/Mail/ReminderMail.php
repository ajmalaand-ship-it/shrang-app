<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Headers;

class ReminderMail extends Mailable
{
    public function __construct(public array $contentData)
    {
        $this->locale($contentData['lang']);
    }

    public function headers(): Headers
    {
        if (! $this->contentData['unsubscribe']) {
            return new Headers;
        }

        return new Headers(text: ['List-Unsubscribe' => '<'.$this->contentData['unsubscribe'].'>', 'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click']);
    }

    public function build(): self
    {
        return $this->from(\App\Services\Reminders::marketingAddress() ?? 'disabled@invalid.invalid', 'Shrang')->replyTo('support@shrang.com')->subject((($this->contentData['isSample'] ?? false) ? '['.__('reminders.sample', [], $this->contentData['lang']).'] ' : '').$this->contentData['title'])->view('emails.reminder', $this->contentData);
    }
}
