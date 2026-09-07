<?php

namespace App\Services;

use App\Models\SocialIdentity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Laravel\Socialite\Two\User as GoogleUser;
use RuntimeException;

class GoogleIdentityService
{
    public function evidence(GoogleUser $googleUser): array
    {
        $raw = $googleUser->getRaw();
        $subject = $googleUser->getId();
        $email = $googleUser->getEmail();
        if (! is_string($subject) || $subject === '' || strlen($subject) > 255
            || trim($subject) !== $subject || ($raw['email_verified'] ?? null) !== true
            || ! is_string($email)
            || Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            throw new RuntimeException('Invalid Google identity evidence.');
        }

        return [$subject, $email];
    }

    public function connect(User $user, string $subject): SocialIdentity
    {
        return DB::transaction(function () use ($user, $subject) {
            $current = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (! $current->is_active) {
                throw new RuntimeException('Account unavailable.');
            }
            $existing = $current->socialIdentities()->where('provider', 'google')->first();
            if ($existing) {
                if ($existing->provider_subject !== $subject) {
                    throw new RuntimeException('Identity conflict.');
                }

                return $existing;
            }

            // Both unique constraints arbitrate concurrent or cross-account attempts.
            $identity = $current->socialIdentities()->create([
                'provider' => 'google', 'provider_subject' => $subject, 'linked_at' => now(),
            ]);
            DB::afterCommit(fn () => Log::notice('Google identity connected.',
                ['user_id' => $current->id, 'identity_id' => $identity->id]));

            return $identity;
        });
    }
}
