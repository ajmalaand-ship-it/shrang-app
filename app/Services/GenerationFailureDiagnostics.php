<?php

namespace App\Services;

use Throwable;

final class GenerationFailureDiagnostics
{
    public const CODES = [
        'provider_500', 'provider_rejected', 'prohibited_content', 'provider_blocked_other',
        'recitation_copyright', 'no_audio', 'timeout', 'rate_limited', 'redis_unavailable',
        'worker_killed', 'storage_error', 'billing_insufficient_credits',
        'billing_reservation_error', 'provider_unavailable', 'provider_credentials_unavailable', 'no_image', 'unknown',
    ];

    public static function fromResult(array $result, string $detail, int $attempt, ?Throwable $exception = null): array
    {
        $http = filter_var($result['http_status'] ?? null, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
        $finish = self::token($result['provider_finish_reason'] ?? $result['finish_reason'] ?? null);
        $block = self::token($result['provider_block_reason'] ?? $result['block_reason'] ?? null);
        $category = strtolower((string) ($result['error_category'] ?? ''));
        $haystack = strtolower(implode(' ', [$detail, $category, $finish, $block, $exception ? class_basename($exception) : ($result['exception_class'] ?? '')]));

        $code = match (true) {
            str_contains($haystack, 'recitation'), str_contains($haystack, 'copyright') => 'recitation_copyright',
            str_contains($haystack, 'prohibited_content'), str_contains($haystack, 'prohibited content') => 'prohibited_content',
            str_contains($haystack, 'blocklist'), str_contains($haystack, 'safety'), str_contains($haystack, 'rejected') => 'provider_rejected',
            $block === 'OTHER' || $category === 'other' => 'provider_blocked_other',
            $http === 429 || str_contains($haystack, 'rate limit') || str_contains($haystack, 'resource_exhausted') => 'rate_limited',
            $http !== null && $http >= 500 => 'provider_500',
            str_contains($haystack, 'timeout'), str_contains($haystack, 'timed out'), str_contains($haystack, 'curl error 28') => 'timeout',
            str_contains($haystack, 'redis'), str_contains($haystack, 'connection refused') => 'redis_unavailable',
            str_contains($haystack, 'worker killed'), str_contains($haystack, 'terminated by signal'), str_contains($haystack, 'max attempts'), str_contains($haystack, 'maxattemptsexceeded') => 'worker_killed',
            str_contains($haystack, 'storage'), str_contains($haystack, 'file '), str_contains($haystack, 'filesystem'), str_contains($haystack, 'publication') => 'storage_error',
            str_contains($haystack, 'no audio'), str_contains($haystack, 'no_audio'), str_contains($haystack, 'missing_or_invalid_audio'), str_contains($haystack, 'invalid audio') => 'no_audio',
            in_array($detail, self::CODES, true) => $detail,
            default => 'unknown',
        };

        $diagnostics = self::make($code, $detail, $attempt, $http, $finish, $block, $exception);
        if (! $exception && is_string($result['exception_class'] ?? null)) {
            $class = class_basename($result['exception_class']);
            $diagnostics['exception_class'] = strlen($class) <= 120 ? $class : null;
        }

        return $diagnostics;
    }

    public static function make(string $code, string $detail, int $attempt = 0, ?int $http = null, ?string $finish = null, ?string $block = null, ?Throwable $exception = null): array
    {
        return [
            'error_code' => in_array($code, self::CODES, true) ? $code : 'unknown',
            'internal_error_detail' => self::sanitize($detail),
            'provider_http_status' => $http !== null && $http >= 100 && $http <= 599 ? $http : null,
            'finish_reason' => self::token($finish),
            'block_reason' => self::token($block),
            'exception_class' => $exception ? class_basename($exception) : null,
            'attempt' => max(0, $attempt),
        ];
    }

    private static function sanitize(string $detail): string
    {
        $detail = preg_replace('/(?:key|token|secret|password)\s*[=:]\s*[^\s,;]+/i', '[redacted]', $detail) ?? '';
        $detail = preg_replace('#https?://\S+#i', '[url redacted]', $detail) ?? '';
        $detail = preg_replace('/\s+/u', ' ', trim($detail)) ?? '';

        return mb_substr($detail === '' ? 'No additional diagnostic detail.' : $detail, 0, 500);
    }

    private static function token(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        $value = strtoupper($value);

        return strlen($value) <= 80 && preg_match('/\A[A-Z0-9._:-]+\z/', $value) ? $value : null;
    }
}
