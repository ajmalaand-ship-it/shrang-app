<?php

namespace App\Services;

use App\Mail\ShrangTransactionalMail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;

final class VitalMail
{
    public static function send(string $type, callable $deliver): mixed
    {
        try {
            $sent = $deliver();
            self::checkReceipt($sent);

            return $sent;
        } catch (\Throwable $error) {
            self::alert($type);
            throw $error;
        }
    }

    public static function checkReceipt($sent): void
    {
        if (app()->environment('testing') && Mail::getFacadeRoot() instanceof MailFake) {
            return;
        }
        if (! $sent || (config('mail.default') === 'resend'
            && ! $sent->getOriginalMessage()->getHeaders()->get('X-Resend-Email-ID')?->getBodyAsString())) {
            throw new \RuntimeException('Vital mail acceptance unconfirmed.');
        }
    }

    public static function alert(string $type): void
    {
        try {
            // Reserve outside the caller's DB transaction, even if delivery rolls it back.
            $state = app(OwnerAlertState::class);
            $due = $state->locked(function () use ($state, $type) {
                $history = $state->read('mail-cooldown.json');
                if (now()->timestamp - ($history[$type] ?? 0) < 3600) {
                    return false;
                }
                $history[$type] = now()->timestamp;
                $state->write('mail-cooldown.json', $history);

                return true;
            }, true);
            if (! $due) {
                return;
            }
            $owner = app(OwnerAlertRecipient::class)->forDelivery();
            if (! $owner) {
                throw new \RuntimeException('Missing owner destination.');
            }
            // Never recurse on an alert failure or include recipient or transport details.
            Mail::send((new ShrangTransactionalMail(__('email_admin.failure'), 'emails.owner-alert', [
                'sections' => [['label' => $type, 'summary' => __('email_admin.failure'), 'lines' => []]],
                'occurredAt' => now()->utc()->toDateTimeString().' UTC', 'adminUrl' => route('admin.email'),
            ]))->to($owner));
        } catch (\Throwable) {
            Log::error('Vital email alert failed.', ['type' => $type]);
        }
    }
}
