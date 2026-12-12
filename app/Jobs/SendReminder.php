<?php

namespace App\Jobs;

use App\Mail\ReminderMail;
use App\Services\InterfaceLinks;
use App\Services\Reminders;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class SendReminder implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public string $user, public string $type, public string $reference, public string $recipient, public bool $preview = false, public ?string $language = null) {}

    public function handle(Reminders $reminders): void
    {
        if (! $data = $reminders->reserve($this)) {
            return;
        }
        [$u,$s,$id] = $data;
        $lang = $this->language ?? $u->interface_language ?? $u->preferredLocale();
        if (! config("interface.locales.$lang")) {
            $lang = 'en';
        }
        $profile = config("interface.locales.$lang");
        $type = $this->type;
        [$title,$body,$button] = $s->texts[$lang][$type] ?? __("reminders.$type", [], $lang);
        $action = match ($type) {
            'verify_reminder' => URL::temporarySignedRoute('verification.verify', now()->addMinutes(config('auth.verification.expire', 60)), ['id' => $u->id, 'hash' => sha1($u->getEmailForVerification())]),
            'unfinished_purchase' => InterfaceLinks::route('credits', [], true, $lang),
            default => InterfaceLinks::route('create', [], true, $lang),
        };
        $unsubscribe = URL::signedRoute('reminders.preferences', ['id' => $id]);
        $stop = URL::signedRoute('reminders.preferences', ['id' => $id, 'stop' => 1]);
        $address = in_array($type, ['unfinished_purchase', 'we_miss_you']) ? $s->address : null;
        $mail = new ReminderMail(compact('lang', 'profile', 'title', 'body', 'button', 'action', 'unsubscribe', 'stop', 'address'));
        try {
            $sent = Mail::mailer(app()->environment('testing') ? 'array' : 'resend')->to($u->email)->send($mail);
        } catch (\Throwable) {
            throw new \RuntimeException('Reminder transport failed');
        }
        if ($sent || app()->environment('testing')) {
            $provider = $sent?->getOriginalMessage()->getHeaders()->get('X-Resend-Email-ID')?->getBodyAsString();
            DB::table('email_sends')->where('id', $id)->update(['provider_id' => $provider, 'sent_at' => now()]);
        }
    }
}
