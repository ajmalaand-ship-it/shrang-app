<?php

namespace App\Services;

use App\Mail\ReminderMail;
use App\Mail\ShrangTransactionalMail;
use App\Models\CreditGift;
use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\URL;

final class EmailExamples
{
    public const ACCOUNT = [
        'welcome' => 'welcome_subject',
        'verify-email' => 'verify_subject',
        'reset-password' => 'reset_subject',
        'confirm-google-login' => 'google_subject',
        'account-deleted' => 'deleted_subject',
        'support-confirmation' => 'support_subject',
        'clip-expiry-reminder' => 'expiry_subject',
        'feature-permission' => 'feature_subject',
        'credit-gift' => 'received',
    ];

    // The previous form persisted unchanged defaults every time a test was requested.
    private const ORIGINAL_EN = [
        'verify_reminder' => '806f98f0026604400f63fa37ada5e89a748bb333ab8057a24079d42dde6a093d',
        'first_song' => 'fd9701717ae68b9664f13dc27926fc16474ef04811527410783e683f27e75286',
        'unfinished_purchase' => '58846d1d55b36e535434820bf7c1fbf5138331fa8a9d3c7b088bee9d68a4e21a',
        'we_miss_you' => 'd99f257b5b4932620c62d62cfa49cd2f7999bd9a8042b296474fbcb0e5062d76',
    ];

    public static function fields(object $settings, string $type, string $lang): array
    {
        $saved = $settings->texts[$lang][$type] ?? null;
        if ($lang === 'en' && $saved && hash('sha256', json_encode($saved)) === self::ORIGINAL_EN[$type]) {
            $saved = null;
        }

        if ($saved && in_array($type, ['verify_reminder', 'first_song'], true)) {
            // Previously saved copies of the original templates have a literal grant.
            if ($lang === 'en') {
                $saved[1] = preg_replace('/\b20(?= free credits\b)/i', '{credits}', $saved[1]);
            }
            $defaults = __("reminders.$type", [], $lang);
            if (str_replace(['20', '۲۰'], '{credits}', $saved[1]) === $defaults[1]) {
                $saved[1] = $defaults[1];
            }
        }

        return $saved ?? __("reminders.$type", [], $lang);
    }

    public static function personalize(array $fields, string $type, string $lang, string $name, int $credits): array
    {
        $name = trim(preg_replace('/[[:cntrl:]]+/u', ' ', $name));
        if ($name === '') {
            $fields[1] = str_replace(__('reminders.greeting', [], $lang), __('reminders.anonymous', [], $lang), $fields[1]);
            if (str_contains($fields[0], '{name}') && in_array($type, ['verify_reminder', 'we_miss_you'])) {
                $fields[0] = __("reminders.anon_$type", [], $lang);
            }
            $name = __('reminders.anonymous', [], $lang);
        }

        return array_map(fn ($value) => strtr($value, ['{name}' => $name, '{credits}' => (string) $credits]), $fields);
    }

    public static function reminder(User $user, object $settings, string $type, string $lang, ?string $id, bool $sample): ReminderMail
    {
        $isSample = $sample;
        $profile = config("interface.locales.$lang");
        $fields = self::fields($settings, $type, $lang);
        if (! $sample && $type === 'verify_reminder' && ! app(SignupBonusService::class)->canPromiseVerificationBonus($user)) {
            $fields[1] = __('reminders.greeting', [], $lang)."\n".__('pages.mail.verify_message', [], $lang);
        }
        $credits = $sample || $type === 'verify_reminder' ? app(SignupBonusService::class)->amount($sample ? null : $user) : $user->credit_balance;
        if (! $sample && $type === 'first_song') {
            $credits = $user->creditTransactions()->where('reason', 'signup_bonus')->value('amount') ?? $credits;
        }
        [$title,$body,$button] = self::personalize($fields, $type, $lang, $user->name ?? '', (int) $credits);
        $action = match ($type) {
            'verify_reminder' => $sample ? '' : URL::temporarySignedRoute('verification.verify', now()->addMinutes(config('auth.verification.expire', 60)), [
                'id' => $user->id,
                'hash' => sha1($user->getEmailForVerification()),
            ]),
            'unfinished_purchase' => InterfaceLinks::route('credits', [], true, $lang),
            default => InterfaceLinks::route('create', [], true, $lang),
        };
        // Only persisted sends have a recipient to manage. Sign the language with the send ID.
        $params = ['id' => $id, 'lang' => $lang];
        $unsubscribe = $id ? URL::signedRoute('reminders.preferences', $params) : null;
        $stop = $id ? URL::signedRoute('reminders.preferences', $params + ['stop' => 1]) : null;

        return new ReminderMail(compact('lang', 'profile', 'type', 'title', 'body', 'button', 'action', 'unsubscribe', 'stop', 'isSample'));
    }

    public static function example(User $admin, object $settings, string $type, string $lang, ?string $id = null): Mailable
    {
        if (in_array($type, Reminders::TYPES, true)) {
            return self::reminder($admin, $settings, $type, $lang, $id, true);
        }
        $old = app()->getLocale();
        try {
            app()->setLocale($lang);
            $name = $admin->name ?: __('reminders.anonymous');
            $sender = $lang === 'ps' ? 'مریم' : 'Mariam';
            $song = __('reminders.sample_song');
            $subject = $type === 'credit-gift' ? __('gifts.received', ['name' => $sender, 'count' => 20]) : ArabicCount::label('pages.mail.'.self::ACCOUNT[$type], ['reminderDays' => 3]);
            $data = match ($type) {
                'welcome' => ['name' => $name, 'credits' => 0, 'verificationBonus' => app(SignupBonusService::class)->amount(), 'actionUrl' => InterfaceLinks::route('create'), 'actionText' => __('pages.mail.welcome_button')],
                'verify-email' => ['actionUrl' => '', 'actionText' => __('pages.mail.verify_button')],
                'reset-password' => ['actionUrl' => '', 'actionText' => __('pages.mail.reset_button'), 'expireMinutes' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire')],
                'confirm-google-login' => ['confirmationCode' => '000000'],
                'account-deleted' => [],
                'support-confirmation' => ['ticket' => (object) ['name' => $name, 'subject' => 'General question']],
                'clip-expiry-reminder' => ['name' => $name, 'date' => now()->addDays(3)->toDateString(), 'titles' => [$song], 'keepDays' => 30],
                'feature-permission' => ['songs' => [['title' => $song, 'keep' => '', 'stop' => '']]],
                'credit-gift' => ['gift' => (new CreditGift)->forceFill(['sender_name' => $sender])->setRelation('order', (new PaymentOrder)->forceFill(['purchased_credits' => 20])), 'giftLink' => ''],
            };

            return (new ShrangTransactionalMail('['.__('reminders.sample').'] '.$subject,'emails.'.$type,['isSample' => true] + $data))->locale($lang)->from('support@shrang.com',config("interface.locales.$lang.brand"));
        } finally {
            app()->setLocale($old);
        }
    }
}
