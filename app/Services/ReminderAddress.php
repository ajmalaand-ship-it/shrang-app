<?php

namespace App\Services;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class ReminderAddress
{
    private array $mx = [];

    private ?array $blocked = null;

    private array $uncertain = [];

    private array $implicitMx = [];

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

        return ! isset($this->uncertain[$domain]) && ($this->mx[$domain] ?? null) === false;
    }

    public function checkDomain(string $email, string $field = 'email'): bool
    {
        $domain = strtolower(substr(strrchr($email, '@'), 1));
        if (function_exists('idn_to_ascii')) {
            $domain = idn_to_ascii($domain) ?: $domain;
        }
        if (! $this->acceptsMail($domain) && ! isset($this->uncertain[$domain])) {
            throw ValidationException::withMessages([$field => __('reminders.invalid_domain')]);
        }

        return isset($this->implicitMx[$domain]);
    }

    /** Return true when the user should double-check an implicit mail route. */
    public function checkSignup(string $email, string $ip): bool
    {
        $warn = $this->checkDomain($email);
        $key = 'signup-burst:'.hash('sha256', $ip);
        if (RateLimiter::hit($key, 600) > 6) {
            throw ValidationException::withMessages(['email' => __('reminders.signup_wait')]);
        }

        return $warn;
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
        if (! filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            return false;
        }
        $records = $this->records($domain, DNS_MX);
        if ($records === false) {
            // Defer optional reminders on lookup failure, but allow signup and confirmation.
            $this->uncertain[$domain] = true;

            return false;
        }
        if (! $records) {
            // SMTP can deliver directly to a domain with no MX but an A/AAAA record.
            // An explicit null MX below never uses this fallback.
            $fallback = $this->records($domain, DNS_A | DNS_AAAA);
            if ($fallback === false) {
                $this->uncertain[$domain] = true;
            } elseif ($fallback) {
                $this->implicitMx[$domain] = true;
            }

            return (bool) $fallback;
        }
        foreach ($records as $record) {
            $host = strtolower(rtrim($record['target'] ?? '', '.'));
            if (str_contains($host, '.') && ! str_ends_with($host, '.localhost')
                && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) && ! filter_var($host, FILTER_VALIDATE_IP)) {
                return true;
            }
        }

        return false;
    }

    protected function records(string $domain, int $type): array|false
    {
        return @dns_get_record($domain.'.', $type);
    }
}
