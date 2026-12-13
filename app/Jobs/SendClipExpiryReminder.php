<?php

namespace App\Jobs;

use App\Mail\ShrangTransactionalMail;
use App\Models\Clip;
use App\Services\AccountWriteGuard;
use App\Services\FileRetention;
use App\Services\ReminderLanguage;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

final class SendClipExpiryReminder implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $timeout = 45;

    public int $tries = 1;

    public int $uniqueFor = 3600;

    public function __construct(public readonly string $userId) {}

    public function uniqueId(): string
    {
        return $this->userId;
    }

    public static function dispatchDue(FileRetention $retention): void
    {
        $options = $retention->options();
        if (! $options['enabled']) {
            return;
        }
        $date = now()->addDays((int) $options['reminder_days'])->toDateString();
        $featured = $retention->featuredIds();
        $clips = Clip::whereNull('files_expired_at')->whereNull('file_expiry_started_at')
            ->whereNull('file_expiry_reminded_at')->whereNotIn('id', $featured)
            ->whereHas('mediaAssets')->whereHas('user', fn ($user) => $user->where('is_active', true)->whereNull('deletion_started_at'))
            ->whereNotIn('user_id', DB::table('file_expiry_reminders')->select('user_id')->where('sent_on', now()->toDateString()))
            ->get()->filter(fn (Clip $clip) => $retention->availableUntil($clip, $options, $featured)?->toDateString() === $date);

        foreach ($clips->pluck('user_id')->unique() as $userId) {
            self::dispatch($userId);
        }
    }

    public function handle(FileRetention $retention): void
    {
        $data = DB::transaction(function () use ($retention): ?array {
            $options = $retention->options(lock: true);
            if (! $options['enabled']) {
                return null;
            }
            $owner = AccountWriteGuard::lock($this->userId);
            $today = now()->toDateString();
            if (! $owner->is_active || ! $owner->email
                || DB::table('file_expiry_reminders')->where('user_id', $owner->id)->where('sent_on', $today)->exists()) {
                return null;
            }

            $date = now()->addDays((int) $options['reminder_days'])->toDateString();
            $featured = $retention->featuredIds();
            $clips = Clip::where('user_id', $owner->id)->whereNull('files_expired_at')->whereNull('file_expiry_started_at')
                ->whereNull('file_expiry_reminded_at')->whereHas('mediaAssets')->lockForUpdate()->get()
                ->filter(fn (Clip $clip) => $retention->availableUntil($clip, $options, $featured)?->toDateString() === $date);
            if ($clips->isEmpty()) {
                return null;
            }
            DB::table('file_expiry_reminders')->insert(['user_id' => $owner->id, 'sent_on' => $today]);
            Clip::whereKey($clips->modelKeys())->toBase()->update(['file_expiry_reminded_at' => now()]);

            $locale = ReminderLanguage::forUser($owner);

            return [
                'email' => $owner->email, 'locale' => $locale, 'name' => $owner->name, 'titles' => $clips->pluck('display_title')->all(),
                'date' => \App\Services\InterfaceFormat::date(Carbon::parse($date), (\App\Services\LanguageService::interfaceProfile($locale)['date'] === 'day_first') ? 'j F Y' : 'F j, Y', $locale), 'keepDays' => (int) $options['keep_days'],
                'reminderDays' => (int) $options['reminder_days'],
            ];
        });

        if ($data === null) {
            return;
        }
        try {
            DB::transaction(function () use ($retention, $data): void {
                if (! $retention->options(lock: true)['enabled']) {
                    return;
                }
                Mail::send((new ShrangTransactionalMail(
                    \App\Services\ArabicCount::label('pages.mail.expiry_subject', ['reminderDays' => $data['reminderDays']]),
                    'emails.clip-expiry-reminder',
                    $data,
                    subjectKey: 'pages.mail.expiry_subject',
                    subjectParameters: ['reminderDays' => $data['reminderDays']],
                ))->locale($data['locale'])->to($data['email'])->replyTo('support@shrang.com', 'Shrang Support'));
            });
        } catch (\Throwable) {
            Log::warning('File expiry reminder delivery could not be confirmed.', ['owner_id' => $this->userId]);
        }
    }
}
