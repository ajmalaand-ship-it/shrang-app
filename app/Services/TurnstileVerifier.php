<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

class TurnstileVerifier
{
    public function passes(mixed $token, ?string $ip, ?string $action = null): bool
    {
        $secret = config('turnstile.secret_key');
        if (! is_string($token) || trim($token) === '' || strlen($token) > 2048
            || ! is_string($secret) || trim($secret) === '') {
            return false;
        }

        try {
            $response = Http::asForm()->acceptJson()->connectTimeout(2)->timeout(5)
                ->withoutRedirecting()->post(config('turnstile.verify_url'), [
                    'secret' => $secret,
                    'response' => $token,
                    'remoteip' => $ip,
                ]);
            $result = $response->json();

            return $response->successful() && is_array($result)
                && ($result['success'] ?? null) === true
                && ($result['hostname'] ?? null) === config('turnstile.hostname')
                && ($result['action'] ?? null) === ($action ?? config('turnstile.action'));
        } catch (Throwable) {
            // Fail closed without logging tokens, credentials or remote response details.
            return false;
        }
    }
}
