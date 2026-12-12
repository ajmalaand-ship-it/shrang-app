<?php

namespace App\Services;

use App\Jobs\GenerateSongJob;
use App\Jobs\SendReminder;
use App\Models\GenerationJob;
use App\Models\PaymentOrder;
use App\Models\User;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Reminders
{
    const TYPES = ['verify_reminder', 'first_song', 'unfinished_purchase', 'we_miss_you'];

    const EVENTS = ['sent', 'delivered', 'opened', 'clicked', 'unsubscribed', 'bounced'];

    public function __construct(private ReminderAddress $addresses) {}

    public static function postalAddress(): ?string
    {
        return Schema::hasTable('reminder_settings')
            ? DB::table('reminder_settings')->where('id', 1)->value('address')
            : null;
    }

    public static function settings(bool $lock = false): object
    {
        $s = DB::table('reminder_settings')->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
        $s->texts = json_decode($s->texts, true);
        $s->enabled = json_decode($s->enabled, true);

        return $s;
    }

    public static function hash(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }

    public static function blocked(User $u): bool
    {
        return DB::table('email_sends')->where('recipient', self::hash($u->email))->whereNotNull('bounced_at')->exists()
            || DB::table('email_suppressions')->whereIn('identity', [$u->id, self::hash($u->email)])->exists();
    }

    public static function localHour(?string $country): int
    {
        $zone = preg_match('/^[A-Z]{2}$/D', $country ?? '') ? (DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $country)[0] ?? 'UTC') : 'UTC';

        return now($zone)->hour;
    }

    private static function configured(): bool
    {
        return app()->environment('testing') || (filled(config('services.resend.key')) && filled(config('services.resend.webhook_secret')) && config('queue.default') !== 'sync');
    }

    private function canReceive(string $email): bool
    {
        if ($this->addresses->valid($email)) {
            return true;
        }
        if ($this->addresses->failedMx($email)) {
            DB::table('email_suppressions')->insertOrIgnore([
                'identity' => self::hash($email), 'reason' => 'failed_mx', 'created_at' => now(),
            ]);
        }

        return false;
    }

    public function schedule(): void
    {
        if (! Schema::hasTable('reminder_settings') || ! self::configured()) {
            return;
        }
        app(MailReputation::class)->record();
        DB::table('reminder_settings')->where('sending_enabled', true)->whereNull('cutoff')->update(['cutoff' => now()->subDays(14)]);
        $s = self::settings();
        if (! $s->sending_enabled || ! $s->enabled) {
            return;
        }
        $remaining = $s->cap - DB::table('email_sends')->where('type', '!=', 'preview')->where('reserved_at', '>=', now()->startOfDay())->count();
        foreach (User::where('role', 'user')->where('is_active', true)->where('is_test', false)->where('created_at', '>=', now()->subDays(14))->where('created_at', '<=', now()->subDay())->lazyById() as $u) {
            if ($remaining <= 0) {
                break;
            }
            if (self::localHour($u->last_country) !== 10 || self::blocked($u)) {
                continue;
            }
            foreach ($s->enabled as $type) {
                if (($ref = $this->due($u, $type, $s)) !== null && $this->canReceive($u->email)) {
                    SendReminder::dispatch($u->id, $type, $ref, self::hash($u->email));
                    $remaining--;
                    break;
                }
            }
        }
    }

    private function due(User $u, string $type, object $s): ?string
    {
        if (! $s->sending_enabled || ! $u->is_active || $u->is_test || $u->role !== 'user' || ! $s->cutoff || $u->created_at < $s->cutoff || $u->created_at < now()->subDays(14) || $u->created_at > now() || ! in_array($type, $s->enabled)) {
            return null;
        }
        $history = DB::table('email_sends')->where('user_id', $u->id);
        if ((clone $history)->where('reserved_at', '>', now()->subDays(3))->exists()) {
            return null;
        }
        $history->where('type', $type);
        if (in_array($type, ['verify_reminder', 'first_song']) && $history->exists()) {
            return null;
        }
        if ($type === 'verify_reminder') {
            return ! $u->hasVerifiedEmail() && $u->created_at <= now()->subDay() ? 'signup' : null;
        }
        if ($type === 'first_song') {
            if (! $u->hasVerifiedEmail()) {
                return null;
            }

            $grant = (int) $u->creditTransactions()->where('reason', 'signup_bonus')->value('amount');

            return $u->created_at <= now()->subDays(2) && $grant > 0 && $u->credit_balance >= $grant && ! GenerationJob::whereUserId($u->id)->whereJobClass(GenerateSongJob::class)->whereStatus('done')->exists() ? 'signup' : null;
        }
        if (! filled($s->address)) {
            return null;
        }
        if ($type === 'we_miss_you') {
            return $u->credit_balance > 0 && ($u->country_checked_on ?? $u->created_at->toDateString()) <= now()->subDays(30)->toDateString() && ! $history->where('reserved_at', '>', now()->subDays(60))->exists() ? now()->toDateString() : null;
        }
        if ($type !== 'unfinished_purchase' || $history->where('reserved_at', '>', now()->subDays(14))->exists()) {
            return null;
        }
        $orders = PaymentOrder::whereUserId($u->id);
        $order = (clone $orders)->whereNotNull('stripe_payment_intent_id')->latest()->first();
        if (! $order || $order->created_at > now()->subDay() || ($order->status !== 'pending' && ! $order->checkoutNotCompleted()) || $orders->where('paid_at', '>=', $order->created_at)->exists()) {
            return null;
        }

        return DB::table('email_sends')->where('user_id', $u->id)->where('type', $type)->where('reference', $order->id)->exists() ? null : $order->id;
    }

    public function reserve(SendReminder $job): ?array
    {
        $u = User::find($job->user);
        if (! $u || (! $job->preview && ! self::configured()) || self::hash($u->email) !== $job->recipient || ! $this->canReceive($u->email)) {
            return null;
        }

        return DB::transaction(function () use ($job) {
            $s = self::settings(true);
            $u = User::find($job->user);
            if (! $u || self::hash($u->email) !== $job->recipient || self::blocked($u)) {
                return null;
            }
            $id = (string) Str::uuid();
            if ($job->preview) {
                if (! $u->isAdmin() || ! $u->is_active) {
                    return null;
                }
                DB::table('email_sends')->insert(['id' => $id, 'user_id' => $u->id, 'type' => 'preview', 'reference' => $id, 'recipient' => $job->recipient, 'reserved_at' => now()]);
            } else {
                if (app(MailReputation::class)->unsafe() || self::localHour($u->last_country) !== 10 || $this->due($u, $job->type, $s) !== $job->reference || DB::table('email_sends')->where('type', '!=', 'preview')->where('reserved_at', '>=', now()->startOfDay())->count() >= $s->cap) {
                    return null;
                }
                DB::table('email_sends')->insert(['id' => $id, 'user_id' => $u->id, 'type' => $job->type, 'reference' => $job->reference, 'recipient' => $job->recipient, 'reserved_at' => now()]);
            }

            return [$u, $s, $id];
        });
    }
}
