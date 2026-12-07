<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class AccountDeletedMail extends ShrangTransactionalMail implements ShouldQueue
{
    use Queueable;

    public $tries = 5;

    public $timeout = 30;

    public $backoff = [60, 300, 900];

    public function __construct(string $recipientLocale = 'en')
    {
        parent::__construct(__('pages.mail.deleted_subject'), 'emails.account-deleted', subjectKey: 'pages.mail.deleted_subject');
        $this->locale($recipientLocale);
        $this->afterCommit();
        $this->onQueue('notifications');
    }
}
