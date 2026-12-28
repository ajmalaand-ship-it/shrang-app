<?php

namespace App\Services;

use App\Jobs\GenerateSongJob;
use App\Jobs\SendReminder;
use App\Models\AdminSetting;
use App\Models\GenerationJob;
use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class Reminders
{
    const TYPES = ['verify_reminder', 'first_song', 'unfinished_purchase', 'we_miss_you'];

    public const MISS_YOU_CAP_KEY = 'we_miss_you_daily_cap';
    public const MAX_MISS_YOU = 20;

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
        $s->we_miss_you_cap = min(self::MAX_MISS_YOU, (int) (AdminSetting::where('key', self::MISS_YOU_CAP_KEY)->value('value') ?? self::MAX_MISS_YOU));
        $s->texts = json_decode($s->texts, true);
        // Retain the verification template and history, including old signed links.
        $s->enabled = array_values(array_diff(json_decode($s->enabled, true), ['verify_reminder']));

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

    public static function marketingAddress(): ?string
    {
        $address = config('mail.marketing.address');

        return is_string($address)
            && filter_var($address, FILTER_VALIDATE_EMAIL)
            && ! in_array(strtolower($address), ['noreply@shrang.com', 'support@shrang.com', strtolower((string) config('mail.from.address'))], true)
            ? $address : null;
    }

    public static function senderReady(): bool
    {
        return config('mail.marketing.ready') === true && self::marketingAddress() !== null;
    }

    // Repeat consent and account checks after rendering, immediately before transport.
    public static function mayDeliver(string $email, string $type, bool $sample, string $id): bool
    {
        $s = self::settings();
        if (! self::senderReady() || ! filled($s->address) || $type === 'verify_reminder'
            || ! in_array($type, self::TYPES, true) || app(MailReputation::class)->unsafe()) {
            return false;
        }
        $reservation = DB::table('email_sends')->where('id', $id)->whereNull('sent_at')
            ->where('type', $sample ? 'preview' : $type)->where('recipient', self::hash($email))->first();
        $user = $reservation ? User::find($reservation->user_id) : null;
        if (! $user || self::hash($user->email) !== $reservation->recipient || ! $user->hasVerifiedEmail()
            || ! $user->is_active || self::blocked($user)) {
            return false;
        }

        return $sample ? $user->isAdmin()
            : $s->sending_enabled && in_array($type, $s->enabled, true) && ! self::excludedAccount($user);
    }

    public static function excludedAccount(User $u): bool
    {
        return ! $u->is_active || $u->is_test || $u->role !== 'user'
            || in_array(strtolower(trim($u->email)), self::EXCLUDED, true);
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

    private const EXCLUDED = ['editor@hindara.com', 'ajmalaand@gmail.com', 'aandwawrina@gmail.com'];

    public function fillLocations(ReminderLocation $locations): void
    {
        $users = User::query()->whereNull('last_country')->whereNull('signup_country')
            ->whereNull('reminder_location_guess')->where('is_active', true)
            ->where('is_test', false)->where('role', 'user');
        foreach ($users->lazyById() as $user) {
            if (! in_array(strtolower(trim($user->email)), self::EXCLUDED, true)) {
                $locations->resolve($user);
            }
        }
    }

    private function cohort(User $u, string $type): ?array
    {
        $created = $u->created_at;
        // Historical eligibility only. users() and reserve() disable all dispatch.
        if ($type === 'verify_reminder') {
            return $created && ! $u->hasVerifiedEmail() && $created->betweenIncluded(now()->subDays(30), now()->subDay())
                ? ['signup', $created] : null;
        }
        // Google signup also verifies the email. A linked Google ID survives an
        // address change and cannot establish ownership of the new address.
        if (! $created || ! $u->hasVerifiedEmail()) {
            return null;
        }
        if ($type === 'we_miss_you') {
            // Visits were only tracked recently. Include earlier proof of activity.
            $activity = array_filter([$created, $u->email_verified_at, $u->country_checked_on,
                $u->latest_generation, $u->latest_checkout]);
            $last = Carbon::parse(max(array_map(fn ($value) => (string) $value, $activity)));

            return $u->credit_balance > 0 && $last->betweenIncluded(now()->subDays(180)->startOfDay(), now()->subDays(30))
                ? ['away', $last] : null;
        }
        if ($type === 'unfinished_purchase') {
            $orders = PaymentOrder::whereUserId($u->id);
            $order = (clone $orders)->whereNotNull('stripe_payment_intent_id')->where('created_at', '>=', now()->subDays(30))->latest()->first();
            if (! $order || $order->created_at > now()->subDay() || ($order->status !== 'pending' && ! $order->checkoutNotCompleted())
                || $orders->where('paid_at', '>=', $order->created_at)->exists()) {
                return null;
            }

            return [$order->id, $order->created_at];
        }
        if ($created < now()->subDays(30)) {
            return null;
        }
        if ($type === 'first_song' && $created <= now()->subDays(2)
            && ! GenerationJob::whereUserId($u->id)->whereJobClass(GenerateSongJob::class)->whereStatus('done')->exists()) {
            return ['signup', $created];
        }

        return null;
    }

    private function exclusion(User $u, string $type, object $s, ?array $index = null): ?string
    {
        if (self::excludedAccount($u)) {
            return 'excluded';
        }
        $blocked = $index === null ? self::blocked($u)
            : isset($index['blocked'][$u->id]) || isset($index['blocked'][self::hash($u->email)]);
        if ($blocked) {
            return 'blocked';
        }
        if (! filled($s->address)) {
            return 'postal';
        }
        if ($index !== null) {
            return $index[$type][$u->id] ?? $index['recent'][$u->id] ?? null;
        }
        $history = DB::table('email_sends')->where('user_id', $u->id)->whereIn('type', self::TYPES);
        if ((clone $history)->where('type', $type)->exists()) {
            return 'reserved';
        }
        if ($history->where('reserved_at', '>', now()->subDays(3))->exists()) {
            return 'cooldown';
        }

        return null;
    }

    private function due(User $u, string $type, object $s): ?string
    {
        if (! $s->sending_enabled || ! in_array($type, $s->enabled, true) || $this->exclusion($u, $type, $s)) {
            return null;
        }
        return $this->cohort($u, $type)[0] ?? null;
    }

    // Only the dashboard and monitor use this snapshot. Dispatch and reservation
    // always check the current records and validate the address independently.
    private function reportingIndex(): array
    {
        $index = ['blocked' => array_fill_keys(DB::table('email_suppressions')->pluck('identity')->all(), true)];
        $recent = now()->subDays(3)->toDateTimeString();
        foreach (DB::table('email_sends')->select('user_id', 'type', 'reserved_at', 'bounced_at', 'recipient')->cursor() as $row) {
            if ($row->bounced_at) {
                $index['blocked'][$row->recipient] = true;
            }
            if (in_array($row->type, self::TYPES, true)) {
                $index[$row->type][$row->user_id] = 'reserved';
                if ($row->reserved_at > $recent) {
                    $index['recent'][$row->user_id] = 'cooldown';
                }
            }
        }

        return $index;
    }

    public function report(bool $live = false): array
    {
        $runs = app(OwnerAlertState::class)->read('reminder-runs.json');
        foreach (self::TYPES as $type) {
            $runs[$type] ??= ['last' => null, 'eligible' => null, 'skipped' => []];
            $runs[$type]['sent'] = DB::table('email_sends')->where('type', $type)->where('sent_at', '>=', now()->subDay())->count();
        }
        if ($live) {
            $index = $this->reportingIndex();
            $checks = Cache::get('reminders:address-results', []);
            $s = self::settings();
            foreach (self::TYPES as $type) {
                $runs[$type]['eligible'] = 0;
                foreach ($this->users($type) as $user) {
                    if ($this->cohort($user, $type) && ! $this->exclusion($user, $type, $s, $index)
                        && ($checks[self::hash($user->email)] ?? $this->addresses->valid($user->email))) {
                        $runs[$type]['eligible']++;
                    }
                }
            }
        }

        return $runs;
    }

    private function activityQuery()
    {
        return User::query()->addSelect([
            'latest_generation' => GenerationJob::select('created_at')->whereColumn('user_id', 'users.id')->latest()->limit(1),
            'latest_checkout' => PaymentOrder::select('created_at')->whereColumn('user_id', 'users.id')->latest()->limit(1),
        ]);
    }

    private function users(string $type): iterable
    {
        if ($type === 'verify_reminder') {
            return [];
        }
        $users = User::query();
        if ($type === 'unfinished_purchase') {
            $users->whereIn('id', PaymentOrder::select('user_id')->where('created_at', '>=', now()->subDays(30)));
        } elseif ($type === 'we_miss_you') {
            $users = $this->activityQuery()->where('credit_balance', '>', 0);
        } else {
            $users->where('created_at', '>=', now()->subDays(30));
        }

        return $users->lazyById();
    }

    // Count reservations as soon as workers claim them, including in-flight messages.
    public function remainingSlots(object $settings, Carbon $at): array
    {
        $day = $at->copy()->utc()->startOfDay();
        $used = DB::table('email_sends')->whereIn('type', self::TYPES)
            ->where('reserved_at', '>=', $day)->where('reserved_at', '<', $day->copy()->addDay())
            ->get(['id', 'type', 'sent_at']);
        // Missing evidence (including an evicted cache entry) always counts against the cap.
        $pending = $used->whereNull('sent_at')->map(fn ($row) => "reminders:rejected:$row->id")->values()->all();
        $rejected = $pending ? Cache::many($pending) : [];
        $used = $used->reject(fn ($row) => ! $row->sent_at && ($rejected["reminders:rejected:$row->id"] ?? false))
            ->countBy('type');

        return [
            $settings->cap - $used->sum(),
            $settings->we_miss_you_cap - ($used['we_miss_you'] ?? 0),
        ];
    }

    public function schedule(): void
    {
        if (! Schema::hasTable('reminder_settings')) {
            return;
        }
        app(MailReputation::class)->record();
        // Reminder health uses first activation to allow a full day before stalled alerts.
        DB::table('reminder_settings')->where('sending_enabled', true)->whereNull('cutoff')->update(['cutoff' => now()]);
        $s = self::settings();
        $runs = $this->report();
        [$remaining, $awayRemaining] = $this->remainingSlots($s, now());
        $pool = [];
        $checks = [];
        foreach (self::TYPES as $type) {
            $runs[$type]['last'] = now()->utc()->toDateTimeString();
            $runs[$type]['eligible'] = 0;
            $runs[$type]['skipped'] = [];
            $runs[$type]['queued'] = 0;
            foreach ($this->users($type) as $u) {
                if (! $candidate = $this->cohort($u, $type)) {
                    continue;
                }
                $reason = $this->exclusion($u, $type, $s);
                if (! $reason) {
                    $valid = self::senderReady() && $s->sending_enabled && in_array($type, $s->enabled, true)
                        ? $this->canReceive($u->email) : $this->addresses->valid($u->email);
                    $checks[self::hash($u->email)] = $valid;
                    if (! $valid) {
                        $reason = 'invalid';
                    }
                }
                if (! $reason) {
                    $runs[$type]['eligible']++;
                    if (! $s->sending_enabled || ! in_array($type, $s->enabled, true)) {
                        $reason = 'paused';
                    } elseif (! self::senderReady() || ! self::configured()) {
                        $reason = 'configuration';
                    }
                }
                if ($reason) {
                    $runs[$type]['skipped'][$reason] = 1 + ($runs[$type]['skipped'][$reason] ?? 0);

                    continue;
                }
                $pool[] = [$candidate[1]->timestamp, $u, $type, $candidate[0]];
            }
        }
        $priority = array_flip(['unfinished_purchase', 'first_song', 'we_miss_you']);
        usort($pool, fn ($a, $b) => ($priority[$a[2]] <=> $priority[$b[2]]) ?: ($b[0] <=> $a[0]));
        $selected = [];
        foreach ($pool as [, $u,$type,$ref]) {
            $limited = $remaining <= 0 || ($type === 'we_miss_you' && $awayRemaining <= 0);
            if ($limited || isset($selected[$u->id])) {
                $reason = $limited ? 'limit' : 'cooldown';
                $runs[$type]['skipped'][$reason] = 1 + ($runs[$type]['skipped'][$reason] ?? 0);

                continue;
            }
            SendReminder::dispatch($u->id, $type, $ref, self::hash($u->email))->delay(count($selected));
            $selected[$u->id] = true;
            $runs[$type]['queued']++;
            $remaining--;
            if ($type === 'we_miss_you') {
                $awayRemaining--;
            }
        }
        app(OwnerAlertState::class)->write('reminder-runs.json', $runs);
        Log::info('Reminder scan', $runs);
        Cache::put('reminders:address-results', $checks, 7200);
    }

    public function reserve(SendReminder $job): ?array
    {
        $marketing = in_array($job->type, self::TYPES, true);
        if ($job->type === 'verify_reminder' || ($marketing && ! self::senderReady())) {
            return null;
        }
        $u = User::find($job->user);
        if (! $u || (! $job->preview && ! self::configured()) || self::hash($u->email) !== $job->recipient || ! $this->canReceive($u->email)) {
            return null;
        }

        return DB::transaction(function () use ($job, $marketing) {
            $s = self::settings(true);
            $u = $job->type === 'we_miss_you' ? $this->activityQuery()->find($job->user) : User::find($job->user);
            if (! $u || self::hash($u->email) !== $job->recipient || self::blocked($u)) {
                return null;
            }
            if ($marketing && (! filled($s->address) || ! $u->hasVerifiedEmail() || app(MailReputation::class)->unsafe())) {
                return null;
            }
            $id = (string) Str::uuid();
            if ($job->preview) {
                if (! $u->isAdmin() || ! $u->is_active) {
                    return null;
                }
                DB::table('email_sends')->insert(['id' => $id, 'user_id' => $u->id, 'type' => 'preview', 'reference' => $id, 'recipient' => $job->recipient, 'reserved_at' => now()]);
            } else {
                if (! $marketing || $this->due($u, $job->type, $s) !== $job->reference) {
                    return null;
                }
                // The settings row is locked, so competing workers cannot claim the same last slot.
                $reservedAt = now();
                [$remaining, $awayRemaining] = $this->remainingSlots($s, $reservedAt);
                if ($remaining <= 0 || ($job->type === 'we_miss_you' && $awayRemaining <= 0)) {
                    return null;
                }
                DB::table('email_sends')->insert(['id' => $id, 'user_id' => $u->id, 'type' => $job->type, 'reference' => $job->reference, 'recipient' => $job->recipient, 'reserved_at' => $reservedAt]);
            }

            return [$u, $s, $id];
        });
    }
}
