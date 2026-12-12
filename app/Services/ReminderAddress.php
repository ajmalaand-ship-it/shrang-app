<?php

namespace App\Services;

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
        // CC0 snapshot from github.com/disposable-email-domains/disposable-email-domains.
        $this->blocked ??= array_flip(file(__DIR__.'/../../resources/disposable.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        for ($suffix = $domain; str_contains($suffix, '.'); $suffix = explode('.', $suffix, 2)[1]) {
            if (isset($this->blocked[$suffix]) || in_array($suffix, ['example.com', 'example.org', 'example.net'])) {
                return false;
            }
        }

        return $this->mx[$domain] ??= $this->hasMx($domain);
    }

    protected function hasMx(string $domain): bool
    {
        return @getmxrr($domain.'.', $hosts) && count(array_diff($hosts, ['', '.'])) > 0;
    }
}
