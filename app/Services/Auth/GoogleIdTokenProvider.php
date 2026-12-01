<?php

namespace App\Services\Auth;

use Laravel\Socialite\Two\GoogleProvider;
use RuntimeException;

/** Keep Socialite's state/code exchange and reuse its existing Google JWT verifier. */
class GoogleIdTokenProvider extends GoogleProvider
{
    protected function userInstance(array $response, array $user)
    {
        $token = $response['id_token'] ?? null;
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Google ID token unavailable.');
        }
        // The parent validates signature, expiry, issuer and this OAuth client's audience.
        $claims = $this->getUserFromJwtToken($token);
        if (! isset($claims['exp']) || ! is_int($claims['exp'])
            || ! is_string($claims['sub'] ?? null)
            || ! hash_equals($claims['sub'], (string) ($user['sub'] ?? ''))) {
            throw new RuntimeException('Google identity mismatch.');
        }

        return parent::userInstance($response, array_replace($user, [
            'sub' => $claims['sub'], 'email' => $claims['email'] ?? null,
            // Missing token claims must never inherit a true flag from userinfo.
            'email_verified' => $claims['email_verified'] ?? false,
        ]));
    }
}
