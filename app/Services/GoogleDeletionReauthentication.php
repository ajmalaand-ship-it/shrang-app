<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use RuntimeException;

class GoogleDeletionReauthentication
{
    public const KEY = 'google_account_deletion_auth';

    public function verify(Request $request, mixed $subject, string $identityId): void
    {
        $user = $request->user()->fresh();
        $identity = $user?->socialIdentities()->where('provider', 'google')->first();
        if (! $user?->is_active || ! $identity || $identity->id !== $identityId
            || ! is_string($subject) || $subject === ''
            || ! hash_equals($identity->provider_subject, $subject)) {
            throw new RuntimeException('Unable to verify deletion identity.');
        }
        $request->session()->put(self::KEY, [
            'user_id' => $user->id,
            'identity_id' => $identity->id,
            'session' => hash('sha256', $request->session()->getId()),
            'expires_at' => now()->addMinutes(5)->timestamp,
        ]);
    }

    public function valid(Request $request): bool
    {
        $proof = $request->session()->get(self::KEY);
        $user = $request->user();
        if (! is_array($proof) || ! $user || ($proof['user_id'] ?? null) !== $user->id
            || ($proof['expires_at'] ?? 0) <= now()->timestamp
            || ! hash_equals($proof['session'] ?? '', hash('sha256', $request->session()->getId()))) {
            return false;
        }

        return User::whereKey($user->id)->where('is_active', true)->exists()
            && $user->socialIdentities()->where('provider', 'google')->whereKey($proof['identity_id'] ?? '')->exists();
    }
}
