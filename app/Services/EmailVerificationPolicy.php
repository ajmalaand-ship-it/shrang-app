<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmailVerificationPolicy
{
    public const MASTER = 'email_verification_enabled';

    public const RESTRICT = 'email_verification_restrict_unverified';

    public const GENERATION = 'email_verification_require_generation';

    public const EXISTING_LOGIN = 'email_verification_allow_existing_login';

    public const ACTIVATED_AT = 'email_verification_activated_at';

    public static function settingKeys(): array
    {
        return [self::MASTER, self::RESTRICT, self::GENERATION, self::EXISTING_LOGIN, self::ACTIVATED_AT];
    }

    public function __construct(private readonly AdminSettingsService $settings) {}

    public function enabled(): bool
    {
        return $this->boolean(self::MASTER, false);
    }

    public function restrictsUnverifiedUsers(): bool
    {
        return $this->enabled() && $this->boolean(self::RESTRICT, true);
    }

    public function requiresVerificationForGeneration(): bool
    {
        return $this->enabled() && $this->boolean(self::GENERATION, true);
    }

    public function allowsExistingUnverifiedLogin(): bool
    {
        return $this->boolean(self::EXISTING_LOGIN, true);
    }

    public function needsCorrection(User $user): bool
    {
        return ! $user->hasVerifiedEmail() && MailReputation::undeliverable($user->email);
    }

    public function saveProfile(User $user, array $validated): bool
    {
        $user->fill($validated);
        $changed = $user->isDirty('email');
        if ($changed) {
            $user->email_verified_at = null;
        }
        $user->save();

        return $changed;
    }

    // Signed-out login recovery still requires a failed mailbox. No profile or
    // verification fields from the request are passed to the account update.
    public function correct(Request $request, User $user): User
    {
        $email = trim((string) $request->validate([
            'corrected_email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
        ])['corrected_email']);
        app(ReminderAddress::class)->checkDomain($email, 'corrected_email');
        if (MailReputation::undeliverable($email)) {
            throw ValidationException::withMessages(['corrected_email' => __('reminders.undeliverable')]);
        }

        return DB::transaction(function () use ($user, $email, $request) {
            $current = AccountWriteGuard::lock((string) $user->id);
            abort_unless($current->is_active && $current->email === $user->email
                && ! $current->hasVerifiedEmail()
                && ($this->needsCorrection($current) || ($request->routeIs('verification.send')
                    && $request->boolean('change_address') && $request->user()?->is($current))), 409);
            $this->saveProfile($current, ['email' => $email]);

            return $current;
        });
    }

    public function maySignIn(User $user): bool
    {
        if (! $this->enabled() || $user->hasVerifiedEmail() || $this->allowsExistingUnverifiedLogin()) {
            return true;
        }

        $activatedAt = $this->activatedAt();

        return ! $activatedAt || ! $user->created_at || $user->created_at->greaterThanOrEqualTo($activatedAt);
    }

    public function activatedAt(): ?Carbon
    {
        try {
            $value = $this->settings->get(self::ACTIVATED_AT);

            return $value ? Carbon::parse($value) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function boolean(string $key, bool $default): bool
    {
        try {
            return (bool) $this->settings->get($key, $default);
        } catch (\Throwable) {
            return $default;
        }
    }
}
