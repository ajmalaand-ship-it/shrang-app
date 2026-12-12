<?php

namespace App\Services;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class ReminderAddress
{
    private array $mx = [];

    private ?array $blocked = null;

    public function valid(string $email): bool
    {
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        [$local,$domain] = explode('@', strtolower($email), 2);
        if (preg_match('/^(?:(?:test|fake|spam|bot|asdf|qwerty|noreply|no-reply)[._+\d-]*|[a-f0-9]{24,}|(.)\1{6,}|\d{15,})$/D', $local)) {
            return false;
        }

        return ! in_array($domain, ['example.com', 'example.org', 'example.net'])
            && $this->acceptsMail($domain);
    }

    public function failedMx(string $email): bool
    {
        $domain = strtolower(substr(strrchr($email, '@'), 1));

        return ($this->mx[$domain] ?? null) === false;
    }

    public function checkSignup(string $email, string $ip): void
    {
        $domain = strtolower(substr(strrchr($email, '@'), 1));
        if (! $this->acceptsMail($domain)) {
            throw ValidationException::withMessages(['email' => __('reminders.invalid_domain')]);
        }

        $key = 'signup-burst:'.hash('sha256', $ip);
        if (RateLimiter::hit($key, 600) > 6) {
            throw ValidationException::withMessages(['email' => __('reminders.signup_wait')]);
        }
    }

    private function acceptsMail(string $domain): bool
    {
        // CC0 snapshot from github.com/disposable-email-domains/disposable-email-domains.
        $this->blocked ??= array_flip(file(__DIR__.'/../../resources/disposable.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        for ($suffix = $domain; str_contains($suffix, '.'); $suffix = explode('.', $suffix, 2)[1]) {
            if (isset($this->blocked[$suffix])) {
                return false;
            }
        }

        return $this->mx[$domain] ??= $this->hasMx($domain);
    }

    protected function hasMx(string $domain): bool
    {
        if (! filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || ! @getmxrr($domain.'.', $hosts)) {
            return false;
        }
        foreach ($hosts as $host) {
            $host = strtolower(rtrim($host, '.'));
            if (str_contains($host, '.') && ! str_ends_with($host, '.localhost')
                && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) && ! filter_var($host, FILTER_VALIDATE_IP)) {
                return true;
            }
        }

        return false;
    }
}
