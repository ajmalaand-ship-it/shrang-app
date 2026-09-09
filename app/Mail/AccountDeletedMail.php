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

    public function __construct()
    {
        parent::__construct('Your Shrang account has been deleted', 'emails.account-deleted');
        $this->afterCommit();
        $this->onQueue('notifications');
    }
}
