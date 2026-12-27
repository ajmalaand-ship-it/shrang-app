<?php

namespace App\Services\Reels;

use App\Services\JobFailureDetails;

final class SceneFailure
{
    private const BLOCKS = [
        'SAFETY', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'CONTENT_BLOCKED', 'CONTENT_FILTER',
        'RECITATION', 'COPYRIGHT', 'SPII', 'IMAGE_SAFETY', 'IMAGE_PROHIBITED_CONTENT',
        'IMAGE_RECITATION', 'SAFETY_BLOCKED', 'RESPONSIBLE_AI_POLICY',
    ];

    // Responses may quote customer input. Retain only known codes and complete safe sentences.
    public static function fields(int $http, mixed $body): array
    {
        $error = data_get($body, 'error', []);
        $code = data_get($error, 'code');
        $message = data_get($error, 'message') ?? data_get($body, 'candidates.0.finishMessage');
        $block = data_get($body, 'promptFeedback.blockReason') ?? data_get($error, 'details.0.reason')
            ?? data_get($error, 'block_reason') ?? data_get($body, 'block_reason');
        $finish = data_get($body, 'candidates.0.finishReason');
        $safe = static fn ($value) => is_string($value) && in_array(strtoupper($value), self::BLOCKS, true)
            ? strtoupper($value) : JobFailureDetails::reason($value);

        return array_filter([
            'http_status' => $http,
            'error.code' => is_int($code) && $code >= 100 && $code <= 599 ? $code : $safe($code),
            'status' => $safe(data_get($error, 'status') ?? data_get($body, 'status')),
            'block_reason' => $safe($block),
            'finish_reason' => $safe($finish),
            'message' => match ($message) {
                'Request contains an invalid argument.', 'Invalid image data.', 'Unsupported image format.',
                'The input image was blocked by safety filters.', 'The prompt was blocked for safety reasons.',
                'The request was blocked due to safety reasons.' => $message,
                default => \App\Services\AI\LyriaFailureDiagnostics::safeMessage($message),
            },
        ]);
    }

    public static function refused(array $fields): bool
    {
        return (bool) array_intersect(self::BLOCKS, array_map('strtoupper', array_values($fields)))
            || in_array($fields['message'] ?? '', ['The input image was blocked by safety filters.',
                'The prompt was blocked for safety reasons.', 'The request was blocked due to safety reasons.'], true);
    }

    public static function summary(array $fields): string
    {
        if (self::refused($fields)) {
            return __('scenes.blocked');
        }

        return __('scenes.'.match ($fields['http_status'] ?? null) {
            400, 422 => 'invalid',
            429 => 'limit',
            default => 'unavailable',
        });
    }
}
