<?php

namespace App\Jobs;

use App\Mail\ShrangTransactionalMail;
use App\Models\Clip;
use App\Models\AuditLog;
use App\Services\ClipExpiryFiles;
use App\Services\Reminders;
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
        $clips = Clip::whereNull('files_expired_at')
            ->whereNotIn('id', $featured)
            ->whereHas('mediaAssets')->whereHas('user', fn ($user) => $user->where('is_active', true)->whereNull('deletion_started_at'))
            ->whereNotIn('user_id', DB::table('file_expiry_reminders')->select('user_id')->where('sent_on', now()->toDateString()))
            ->get()->filter(fn (Clip $clip) => self::needsNotice($clip, $retention, $options, $featured, $date));

        foreach ($clips->pluck('user_id')->unique() as $userId) {
            (new self($userId))->handle($retention);
        }
    }

    public function handle(FileRetention $retention): void
    {
        try {
            DB::transaction(function () use ($retention): void {
                $options = $retention->options(lock: true);
                if (! $options['enabled']) {
                    return;
                }
                $owner = AccountWriteGuard::lock($this->userId);
                $today = now()->toDateString();
                if (! $owner->is_active || ! $owner->email
                    || DB::table('file_expiry_reminders')->where('user_id', $owner->id)->where('sent_on', $today)->exists()) {
                    return;
                }

                $date = now()->addDays((int) $options['reminder_days'])->toDateString();
                $featured = $retention->featuredIds();
                $clips = Clip::where('user_id', $owner->id)->whereNull('files_expired_at')
                    ->whereHas('mediaAssets')->lockForUpdate()->get()
                    ->filter(fn (Clip $clip) => self::needsNotice($clip, $retention, $options, $featured, $date));
                if ($clips->isEmpty()) {
                    return;
                }
                if (self::blocked($owner)) {
                    return;
                }
                $files = app(ClipExpiryFiles::class);
                $disks = $files->disks();
                $index = $files->index($disks);
                $inventory = [];
                foreach ($clips as $clip) {
                    $inventory[$clip->id] = array_map($files->fingerprint(...), $files->manifest($clip, $disks, $index));
                }

                $locale = ReminderLanguage::forUser($owner);

                $data = [
                    'email' => $owner->email, 'locale' => $locale, 'name' => $owner->name, 'titles' => $clips->pluck('display_title')->all(),
                    'date' => \App\Services\InterfaceFormat::date(Carbon::parse($date), (\App\Services\LanguageService::interfaceProfile($locale)['date'] === 'day_first') ? 'j F Y' : 'F j, Y', $locale), 'keepDays' => (int) $options['keep_days'],
                    'reminderDays' => (int) $options['reminder_days'],
                ];
                $sent = \App\Services\VitalMail::send('File expiry', fn () => Mail::send((new ShrangTransactionalMail(
                    \App\Services\ArabicCount::label('pages.mail.expiry_subject', ['reminderDays' => $data['reminderDays']]),
                    'emails.clip-expiry-reminder',
                    $data,
                    subjectKey: 'pages.mail.expiry_subject',
                    subjectParameters: ['reminderDays' => $data['reminderDays']],
                ))->locale($data['locale'])->to($data['email'])->replyTo('support@shrang.com', 'Shrang Support')));
                $receipt = $sent?->getOriginalMessage()->getHeaders()->get('X-Resend-Email-ID')?->getBodyAsString();
                if (! $receipt && ! (app()->environment('testing') && Mail::getFacadeRoot() instanceof \Illuminate\Support\Testing\Fakes\MailFake)) {
                    throw new \RuntimeException('Missing expiry warning acceptance');
                }
                // A provider acceptance prevents duplicate sends. Only signed send evidence permits expiry.
                $accepted = now()->ceilSecond();
                DB::table('file_expiry_reminders')->insert(['user_id' => $owner->id, 'sent_on' => $today]);
                foreach ($clips as $clip) {
                    AuditLog::create([
                        'actor_type' => 'system', 'action' => 'clip.expiry_warning_accepted', 'target_type' => 'clip',
                        'target_id' => $clip->id, 'created_at' => $accepted,
                        'after' => [
                            'owner' => $owner->id, 'days' => $data['reminderDays'], 'files' => $inventory[$clip->id],
                            'receipt' => $receipt ? hash('sha256', $receipt) : null,
                            'sent' => $receipt ? null : $accepted->timestamp,
                        ],
                    ]);
                }
                Clip::whereKey($clips->modelKeys())->toBase()->update(['file_expiry_reminded_at' => $accepted]);
            });
        } catch (\Throwable) {
            Log::warning('File expiry reminder delivery could not be confirmed.', ['owner_id' => $this->userId]);
        }
    }

    public static function blocked($owner): bool
    {
        return DB::table('email_suppressions')->whereIn('identity', [$owner->id, Reminders::hash($owner->email)])
            ->where('reason', '!=', 'unsubscribe')->exists();
    }

    public static function proof(Clip $clip): ?array
    {
        if (! $clip->file_expiry_reminded_at) {
            return null;
        }
        $proof = AuditLog::where('action', 'clip.expiry_warning_accepted')->where('target_id', $clip->id)
            ->where('created_at', $clip->file_expiry_reminded_at)->first()?->after;

        return ($proof['owner'] ?? null) === $clip->user_id ? $proof : null;
    }

    private static function needsNotice(Clip $clip, FileRetention $retention, array $options, $featured, string $date): bool
    {
        if ($featured->contains($clip->id)) {
            return false;
        }

        return ($clip->file_expiry_started_at || $retention->availableUntil($clip, $options, $featured)?->toDateString() <= $date)
            && ! self::proof($clip);
    }
}
