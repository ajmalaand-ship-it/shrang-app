<?php

namespace App\Services;

use App\Mail\ShrangTransactionalMail;
use App\Models\GenerationJob;
use App\Models\PaymentOrder;
use App\Models\SupportMessage;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;

final class SupportInbox
{
    public const ADDRESS = 'support@shrang.com';

    public const TURNSTILE_ACTION = 'support';

    private const LIMIT = 5;

    public function hashes(string $email, string $ip): array
    {
        $key = (string) config('app.key');

        return [
            'ip_hash' => hash_hmac('sha256', 'support:ip:'.$ip, $key),
            'email_hash' => hash_hmac('sha256', 'support:email:'.strtolower($email), $key),
        ];
    }

    public function assertWithinLimit(array $hashes): void
    {
        foreach ($hashes as $column => $hash) {
            $count = SupportMessage::where($column, $hash)->where('created_at', '>', now()->subHour())->count();
            abort_if($count >= self::LIMIT, 429, 'You have reached the support message limit. Please try again later.');
        }
    }

    public function save(Request $request, array $input, array $hashes): SupportMessage
    {
        // Hold both locks in the same order across requests. Count only stored submissions.
        try {
            return Cache::lock('support:ip:'.$hashes['ip_hash'], 30)->block(3,
                fn () => Cache::lock('support:email:'.$hashes['email_hash'], 30)->block(3,
                    fn () => DB::transaction(function () use ($request, $input, $hashes): SupportMessage {
                        $this->assertWithinLimit($hashes);
                        $user = $request->user();
                        if ($user !== null) {
                            $user = AccountWriteGuard::lock((string) $user->id);
                        }

                        return SupportMessage::create([
                            ...$input, ...$hashes, 'user_id' => $user?->id,
                            'user_agent' => mb_substr(mb_scrub((string) $request->userAgent()), 0, 512),
                            'account_context' => $user ? $this->accountContext($user) : null,
                        ]);
                    })));
        } catch (LockTimeoutException) {
            abort(429, __('Support is receiving several requests at once. Please try again shortly.'));
        }
    }

    public function notify(SupportMessage $message): void
    {
        $this->deliver($message, 'owner_mail_id', self::ADDRESS, $message->email,
            '[Shrang support] '.$message->subject.' — '.$message->name, 'emails.support-owner');
        $this->deliver($message, 'confirmation_mail_id', $message->email, self::ADDRESS,
            __('pages.mail.support_subject'), 'emails.support-confirmation',
            ($message->user_id ? User::find($message->user_id)?->preferredLocale() : null) ?? app(\App\Services\LanguageService::class)->resolveInterface(app()->getLocale()),
            'pages.mail.support_subject');
    }

    private function accountContext(User $user): array
    {
        return [
            'plan' => PaymentOrder::where('user_id', $user->id)->where('status', 'paid')->exists() ? 'Purchased credits' : 'Free',
            'credits' => app(CreditService::class)->spendableBalance($user),
            'job_ids' => GenerationJob::where('user_id', $user->id)->latest('created_at')->orderByDesc('id')->limit(3)->pluck('id')->all(),
        ];
    }

    private function deliver(SupportMessage $message, string $receipt, string $to, string $replyTo, string $subject, string $view, string $locale = 'en', ?string $subjectKey = null): void
    {
        try {
            $mail = new ShrangTransactionalMail($subject, $view, ['ticket' => $message], $subjectKey);
            $mail->locale($locale);
            $mail->from('noreply@shrang.com', 'Shrang')->to($to);
            // Set, rather than append, Reply-To after Laravel applies the global default.
            $mail->withSymfonyMessage(fn (Email $email) => $email->replyTo($replyTo));
            $sent = VitalMail::send($receipt === 'owner_mail_id' ? 'Support inbox' : 'Support confirmation', fn () => Mail::send($mail));
            $id = $sent?->getSymfonySentMessage()->getOriginalMessage()->getHeaders()->get('X-Resend-Email-ID')?->getBodyAsString();
            if (is_string($id) && preg_match('/^[A-Za-z0-9_-]{1,100}$/D', $id)) {
                $message->forceFill([$receipt => $id])->save();
            }
        } catch (\Throwable) {
            Log::error('Support email delivery could not be confirmed.', [
                'support_message_id' => $message->id, 'delivery' => $receipt,
            ]);
        }
    }
}
