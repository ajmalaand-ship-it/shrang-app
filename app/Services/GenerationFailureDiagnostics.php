<?php

namespace App\Services;

use Throwable;

final class GenerationFailureDiagnostics
{
    public const CODES = [
        'provider_500', 'provider_rejected', 'prohibited_content', 'provider_blocked_other',
        'known_work', 'recitation_copyright', 'no_audio', 'timeout', 'rate_limited', 'redis_unavailable',
        'worker_killed', 'storage_error', 'billing_insufficient_credits',
        'billing_reservation_error', 'provider_unavailable', 'provider_credentials_unavailable', 'no_image', 'unknown',
    ];

    public static function fromResult(array $result, string $detail, int $attempt, ?Throwable $exception = null, bool $song = false): array
    {
        $http = filter_var($result['http_status'] ?? null, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
        $finish = self::token($result['provider_finish_reason'] ?? $result['finish_reason'] ?? null);
        $block = self::token($result['provider_block_reason'] ?? $result['block_reason'] ?? null);
        $category = strtolower((string) ($result['error_category'] ?? ''));
        $haystack = strtolower(implode(' ', [$detail, $category, $finish, $block, $exception ? class_basename($exception) : ($result['exception_class'] ?? '')]));

        $code = match (true) {
            $song && (in_array('RECITATION', [$finish, $block], true)
                || in_array($category, ['copyright', 'recitation', 'known_work'], true)
                || $detail === 'recitation_copyright' || str_contains(strtolower($detail), 'existing copyrighted')) => 'known_work',
            str_contains($haystack, 'recitation'), str_contains($haystack, 'copyright') => 'recitation_copyright',
            str_contains($haystack, 'prohibited_content'), str_contains($haystack, 'prohibited content') => 'prohibited_content',
            str_contains($haystack, 'blocklist'), str_contains($haystack, 'safety'), str_contains($haystack, 'rejected') => 'provider_rejected',
            $block === 'OTHER' || $category === 'other' => 'provider_blocked_other',
            $http === 401 || $http === 403 => 'provider_credentials_unavailable',
            $http === 429 || str_contains($haystack, 'rate limit') || str_contains($haystack, 'resource_exhausted') => 'rate_limited',
            $http !== null && $http >= 500 => 'provider_500',
            str_contains($haystack, 'timeout'), str_contains($haystack, 'timed out'), str_contains($haystack, 'curl error 28') => 'timeout',
            str_contains($haystack, 'redis'), str_contains($haystack, 'redis connection refused') => 'redis_unavailable',
            str_contains($haystack, 'worker killed'), str_contains($haystack, 'terminated by signal'), str_contains($haystack, 'max attempts'), str_contains($haystack, 'maxattemptsexceeded') => 'worker_killed',
            str_contains($haystack, 'connectionexception') => 'provider_network',
            str_contains($haystack, 'known lyric'), str_contains($haystack, 'lyric alignment') => 'alignment_failed',
            str_contains($haystack, 'needs lyrics') => 'invalid_input',
            str_contains($haystack, 'needs ready audio'), str_contains($haystack, 'audio file not found'), str_contains($haystack, 'default background found') => 'missing_media',
            str_contains($haystack, 'ffmpeg'), str_contains($haystack, 'reel rendering'), str_contains($haystack, 'reel output') => 'render_failed',
            str_contains($haystack, 'invalid image'), str_contains($haystack, 'non-square image') => 'no_image',
            str_contains($haystack, 'queue execution'), str_contains($haystack, 'queue dispatch') => 'queue_failed',
            str_contains($haystack, 'storage'), str_contains($haystack, 'file '), str_contains($haystack, 'filesystem'), str_contains($haystack, 'publication') => 'storage_error',
            str_contains($haystack, 'no audio'), str_contains($haystack, 'no_audio'), str_contains($haystack, 'missing_or_invalid_audio'), str_contains($haystack, 'invalid audio'), str_contains($haystack, 'audio data'), str_contains($haystack, 'playable mp3') => 'no_audio',
            isset(GenerationErrorCatalog::MESSAGES[$detail]) || in_array($detail, self::CODES, true) => $detail,
            default => 'unexpected_error',
        };

        $diagnostics = self::make($code, $detail, $attempt, $http, $finish, $block, $exception);
        if (! $exception && is_string($result['exception_class'] ?? null)) {
            $class = class_basename($result['exception_class']);
            $diagnostics['exception_class'] = strlen($class) <= 120 ? $class : null;
            $source = $result['exception_source'] ?? '';
            $diagnostics['exception_source'] = is_string($source) && preg_match('/^[a-zA-Z0-9_.-]{1,100}:\d{1,6}$/D', $source)
                ? $source : null;
        }

        if (isset($result['diagnostic_fields'])) {
            $diagnostics['provider_fields'] = JobFailureDetails::safeFields($result['diagnostic_fields']);
        }

        return $diagnostics;
    }

    public static function make(string $code, string $detail, int $attempt = 0, ?int $http = null, ?string $finish = null, ?string $block = null, ?Throwable $exception = null): array
    {
        return [
            'error_code' => in_array($code, self::CODES, true) || isset(GenerationErrorCatalog::MESSAGES[$code]) ? $code : GenerationErrorCatalog::code($detail),
            'internal_error_detail' => GenerationErrorCatalog::admin($code),
            'exception_source' => $exception ? basename($exception->getFile()).':'.$exception->getLine() : null,
            'provider_http_status' => $http !== null && $http >= 100 && $http <= 599 ? $http : null,
            'finish_reason' => self::token($finish),
            'block_reason' => self::token($block),
            'exception_class' => $exception ? class_basename($exception) : null,
            'attempt' => max(0, $attempt),
        ];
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
