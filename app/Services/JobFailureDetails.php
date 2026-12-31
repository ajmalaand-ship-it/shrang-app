<?php

namespace App\Services;

use App\Jobs\GenerateSongJob;
use App\Models\GenerationJob;
use App\Services\AI\LyriaFailureDiagnostics;

final class JobFailureDetails
{
    // Never display arbitrary response text. A provider can echo private input in an error.
    private const REASONS = [
        'SAFETY', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'CONTENT_BLOCKED', 'CONTENT_FILTER',
        'RECITATION', 'COPYRIGHT', 'KNOWN_WORK', 'OTHER', 'MAX_TOKENS', 'STOP', 'SPII',
        'IMAGE_SAFETY', 'IMAGE_PROHIBITED_CONTENT', 'IMAGE_RECITATION', 'NO_IMAGE',
        'INVALID_ARGUMENT', 'RESOURCE_EXHAUSTED', 'PERMISSION_DENIED', 'UNAUTHENTICATED',
        'UNAVAILABLE', 'INTERNAL', 'FAILED', 'CANCELLED', 'DEADLINE_EXCEEDED',
        'SAFETY_BLOCKED', 'BLOCK_REASON_UNSPECIFIED', 'FINISH_REASON_UNSPECIFIED', 'LANGUAGE',
        'IMAGE_OTHER', 'MALFORMED_FUNCTION_CALL', 'UNEXPECTED_TOOL_CALL', 'TOO_MANY_TOOL_CALLS',
    ];

    public static function reason(mixed $value): ?string
    {
        return is_string($value) && in_array(strtoupper($value), self::REASONS, true) ? $value : null;
    }

    public static function safeFields(mixed $input): array
    {
        $status = filter_var($input['response_http_status'] ?? null, FILTER_VALIDATE_INT);

        return array_filter([
            'response_http_status' => $status >= 100 && $status <= 599 ? $status : null,
            'provider_code' => self::reason($input['provider_code'] ?? null),
            'provider_status' => self::reason($input['provider_status'] ?? null),
            'provider_message' => LyriaFailureDiagnostics::safeMessage($input['provider_message'] ?? null),
            'prompt_ratings' => LyriaFailureDiagnostics::ratings($input['prompt_ratings'] ?? null),
            'candidate_ratings' => LyriaFailureDiagnostics::ratings($input['candidate_ratings'] ?? null),
        ]);
    }

    public static function fields(GenerationJob $job): array
    {
        if (isset($job->request_metadata['scene_error'])) {
            return $job->request_metadata['scene_error'];
        }
        $failure = $job->request_metadata['failure'] ?? [];
        $response = $job->provider_response ?? [];
        $raw = self::safeFields($failure['provider_fields'] ?? []);
        $status = filter_var($failure['provider_http_status'] ?? $response['http_status'] ?? $raw['response_http_status'] ?? $job->request_metadata['studio_http'] ?? null, FILTER_VALIDATE_INT);

        return array_filter([
            'http_status' => $status >= 100 && $status <= 599 ? $status : null,
            'finish_reason' => self::reason($failure['finish_reason'] ?? $response['finish_reason'] ?? null),
            'block_reason' => self::reason($failure['block_reason'] ?? $response['block_reason'] ?? null),
            'error.code' => $raw['provider_code'] ?? null,
            'status' => $raw['provider_status'] ?? null,
            'message' => $raw['provider_message'] ?? null,
        ]);
    }

    public static function evidence(GenerationJob $job): ?string
    {
        $code = GenerationErrorCatalog::jobEvidence($job);
        $fields = array_map('strtoupper', array_map('strval', self::fields($job)));
        if ($job->job_class === GenerateSongJob::class && (array_intersect($fields, ['RECITATION', 'COPYRIGHT', 'KNOWN_WORK'])
            || ($fields['message'] ?? '') === 'THE RESPONSE WAS BLOCKED DUE TO RECITATION.')) {
            return 'known_work';
        }
        if (GenerationErrorCatalog::code(FailurePresentationService::safeFailureCode($code)) === 'unexpected_error') {
            if (array_intersect($fields, ['SAFETY', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'CONTENT_BLOCKED', 'SAFETY_BLOCKED'])) {
                return 'provider_rejected';
            }
            $stored = $job->request_metadata['failure']['error_code'] ?? null;
            if ($job->job_class === GenerateSongJob::class && $stored === 'recitation_copyright') {
                return 'known_work';
            }
            if (is_string($stored) && isset(GenerationErrorCatalog::MESSAGES[$stored])) {
                return $stored;
            }
            $status = (int) ($fields['http_status'] ?? 0);

            return match (true) {
                $status === 429 => 'provider_rate_limited',
                $status === 401 || $status === 403 => 'provider_credentials_unavailable',
                $status >= 500 => 'provider_500',
                default => $code,
            };
        }

        return $code;
    }

    public static function summary(GenerationJob $job, FailurePresentationService $presenter): string
    {
        if (isset($job->request_metadata['scene_error'])) {
            return Reels\SceneFailure::summary(self::fields($job));
        }
        $code = self::evidence($job);
        if ($job->ai_provider === 'lyria') {
            if ($code === 'known_work') {
                return __('admin_sections.lyria_known');
            }
            if (in_array($code, ['provider_rejected', 'prohibited_content'], true)) {
                $fields = self::fields($job);
                return __('admin_sections.'.(in_array('BLOCKLIST', $fields, true) ? 'lyria_words' : 'lyria_filter'));
            }
        }

        return $presenter->jobOperationalReason($code, $job->status);
    }
}
