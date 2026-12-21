<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class SignupBonusService
{
    public const LIMITS = ['signup_bonus_ip_limit' => 3, 'signup_bonus_alert_floor' => 50];

    public function __construct(private readonly AdminSettingsService $settings) {}

    public function amount(?User $user = null): int
    {
        if ($user && ($previous = $this->settings->previousSignupBonus($user)) !== null) {
            return $previous;
        }

        return max(0, (int) $this->settings->get('free_tier_bonus', PricingService::DEFAULTS['free_tier_bonus']));
    }

    private function keyedHash(string $purpose, string $value): string
    {
        $key = config('app.key');
        if (! is_string($key) || $key === '') {
            throw new \RuntimeException('Bonus hashing key unavailable.');
        }

        return hash_hmac('sha256', $purpose.'|'.$value, $key);
    }

    public function emailHash(string $email): string
    {
        [$local, $domain] = explode('@', mb_strtolower(trim($email)), 2);
        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $domain = 'gmail.com';
            $local = str_replace('.', '', explode('+', $local, 2)[0]);
        }

        return $this->keyedHash('inbox', $local.'@'.$domain);
    }

    public function ipHash(?string $ip): ?string
    {
        $packed = is_string($ip) ? @inet_pton($ip) : false;

        return $packed === false ? null : $this->keyedHash('ip', bin2hex($packed));
    }

    public function grant(User $user): string
    {
        return DB::transaction(function () use ($user) {
            // A durable singleton serializes both inbox claims and the rolling IP count.
            // It works across web processes without relying on per-host cache locks.
            DB::table('signup_bonus_state')->where('id', 1)->lockForUpdate()->firstOrFail();
            $current = AccountWriteGuard::lock((string) $user->id);
            if ($current->signup_bonus_status !== 'pending' || ! $current->hasVerifiedEmail() || ! $current->is_active) {
                return $current->signup_bonus_status;
            }
            $hash = $this->emailHash($current->email);
            $ip = $current->signup_bonus_ip_hash;
            $outcome = $this->eligibilityOutcome($current);
            // Even blocked inboxes are handled once; deletion/re-registration is not a retry.
            DB::table('signup_bonus_inboxes')->insertOrIgnore(['email_hash' => $hash]);
            $amount = $this->amount($current);
            if ($outcome === 'granted' && $amount > 0) {
                app(CreditService::class)->manualAdjust($current, $amount, 'signup_bonus', 'system');
            } elseif ($outcome === 'granted') {
                $outcome = 'disabled';
            }
            DB::table('signup_bonus_decisions')->insert(['ip_hash' => $ip, 'outcome' => $outcome, 'created_at' => now()]);
            $current->forceFill(['signup_bonus_status' => $outcome])->save();

            // Only the locked pending-to-final transition can schedule a welcome.
            $credits = $outcome === 'granted' ? $amount : 0;
            DB::afterCommit(fn () => \App\Mail\WelcomeMail::afterVerification($current, $credits));

            return $outcome;
        }, 3);
    }

    private function eligibilityOutcome(User $user): string
    {
        if (DB::table('signup_bonus_inboxes')->where('email_hash', $this->emailHash($user->email))->exists()) {
            return 'blocked_email';
        }
        if ($user->signup_bonus_ip_hash === null || DB::table('signup_bonus_decisions')->where('ip_hash', $user->signup_bonus_ip_hash)
            ->where('outcome', 'granted')->where('created_at', '>', now()->subDay())->count()
            >= max(0, (int) $this->settings->get('signup_bonus_ip_limit', 3))) {
            return 'blocked_ip';
        }

        return 'granted';
    }

    public function canPromiseVerificationBonus(User $user): bool
    {
        return $user->signup_bonus_status === 'pending' && ! $user->hasVerifiedEmail()
            && $user->is_active && $user->deletion_started_at === null
            && $this->amount($user) > 0
            && $this->eligibilityOutcome($user) === 'granted';
    }

    public function message(string $status, ?User $user = null): string
    {
        return match ($status) {
            'blocked_email' => __('ui.verification_notices.blocked_email'),
            'blocked_ip' => __('ui.verification_notices.blocked_ip'),
            'pending' => \App\Services\ArabicCount::label('ui.verification_notices.pending', ['credits' => $this->amount($user)]),
            'granted' => \App\Services\ArabicCount::label('ui.verification_notices.granted', ['credits' => $this->amount($user)]),
            default => __('ui.verification_notices.welcome'),
        };
    }

    public function blockedCount(): int
    {
        return DB::table('signup_bonus_decisions')->whereIn('outcome', ['blocked_email', 'blocked_ip'])
            ->where('created_at', '>', now()->subDay())->count();
    }

    public function alert(): ?string
    {
        $started = DB::table('signup_bonus_state')->where('id', 1)->value('started_at');
        $floor = max(0, (int) $this->settings->get('signup_bonus_alert_floor', 50));
        $grants = DB::table('signup_bonus_decisions')->where('outcome', 'granted');
        $count = (clone $grants)->where('created_at', '>', now()->subDay())->count();
        $threshold = $floor;
        if ($started && Carbon::parse($started)->lte(now()->subDays(7))) {
            // Previous seven complete UTC days, including zero-grant days; today's spike cannot inflate its baseline.
            $average = (clone $grants)->where('created_at', '>=', today()->subDays(7))
                ->where('created_at', '<', today())->count() / 7;
            $threshold = max($floor, 3 * $average);
        }

        return $count > $threshold ? 'Signup bonus grants in the last 24 hours: '.$count.'. The alert threshold is '.round($threshold, 2).'. Review signup activity in Admin.' : null;
    }
}
