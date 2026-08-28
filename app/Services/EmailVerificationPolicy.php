<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;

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
