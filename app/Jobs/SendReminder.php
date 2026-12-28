<?php

namespace App\Jobs;

use App\Services\EmailExamples;
use App\Services\ReminderLanguage;
use App\Services\Reminders;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\ViewException;
use Resend\Exceptions\ErrorException;

class SendReminder implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public string $user, public string $type, public string $reference, public string $recipient, public bool $preview = false, public ?string $language = null) {}

    public static function statusKey(string $user, string $reference): string
    {
        return "email-preview:$user:$reference";
    }

    private function result(string $status): void
    {
        if ($this->preview) {
            Cache::put(self::statusKey($this->user, $this->reference), $status, now()->addMinutes(15));
        }
    }

    public function handle(Reminders $reminders): void
    {
        try {
            if (! $data = $reminders->reserve($this)) {
                $this->result('excluded');

                return;
            }
            [$user,$settings,$id] = $data;
            // Delayed jobs can all be overdue when the worker catches up.
            if (! $this->preview) {
                \Illuminate\Support\Sleep::usleep(200_000);
            }
            $lang = $this->preview && $this->language !== null
                ? $this->language
                : ReminderLanguage::forUser($user);
            if (! config("interface.locales.$lang")) {
                $lang = 'en';
            }
            $mail = $this->preview
                ? EmailExamples::example($user, $settings, $this->type, $lang, $id)
                : EmailExamples::reminder($user, $settings, $this->type, $lang, $id, false);
            try {
                $sent = Mail::mailer(app()->environment('testing') ? 'array' : 'resend')->to($user->email)->send($mail);
            } catch (\Throwable $error) {
                if (! $this->preview && $this->failureReason($error) === 'resend:rate_limit_exceeded') {
                    // Keep the recipient reservation for deduplication. Only the quota slot is reusable.
                    Cache::put("reminders:rejected:$id", true, now()->addDay());
                }
                throw $error;
            }
            $provider = $sent?->getOriginalMessage()->getHeaders()->get('X-Resend-Email-ID')?->getBodyAsString();
            if (! $provider && ! app()->environment('testing')) {
                throw new \RuntimeException('No acceptance receipt');
            }
            DB::table('email_sends')->where('id', $id)->update(['provider_id' => $provider, 'sent_at' => now()]);
            if ($provider && $mail instanceof \App\Mail\ReminderMail) {
                app(\App\Services\MailReputation::class)->record($provider, 'email.sent', null, config('mail.marketing.address'));
            }
            $this->result('accepted');
        } catch (\Throwable $e) {
            $this->failed($e);
            if (! $this->preview) {
                throw new \RuntimeException('Reminder transport failed');
            }
        }
    }

    public function failed(?\Throwable $error): void
    {
        $this->result($this->failureReason($error));
    }

    private function failureReason(?\Throwable $error): string
    {
        // Report a provider error category only. Never expose transport bodies or credentials.
        $reason = 'delivery_error';
        for ($e = $error; $e; $e = $e->getPrevious()) {
            if ($e instanceof ErrorException) {
                try {
                    $code = $e->getErrorType();
                } catch (\Throwable) {
                    continue;
                }
                if (preg_match('/^[a-z_]{3,60}$/D', $code)) {
                    $reason = 'resend:'.$code;
                }
            } elseif ($e instanceof ViewException) {
                $reason = 'template_error';
            } elseif ($e instanceof TimeoutExceededException) {
                $reason = 'timeout';
            } elseif ($e instanceof ConnectException) {
                $reason = 'connection_error';
            }
        }
        return $reason;
    }
}
