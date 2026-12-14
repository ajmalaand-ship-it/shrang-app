<?php

namespace App\Services\AI;

use Illuminate\Support\Facades\Log;

/** Content-free, bounded diagnostics for the active Developer API response path. */
final class LyriaFailureDiagnostics
{
    private const REASONS = ['FINISH_REASON_UNSPECIFIED', 'BLOCK_REASON_UNSPECIFIED', 'STOP', 'MAX_TOKENS', 'SAFETY', 'RECITATION', 'LANGUAGE', 'OTHER', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII', 'MALFORMED_FUNCTION_CALL', 'IMAGE_SAFETY', 'IMAGE_PROHIBITED_CONTENT', 'IMAGE_OTHER', 'NO_IMAGE', 'UNEXPECTED_TOOL_CALL', 'TOO_MANY_TOOL_CALLS'];

    private const CATEGORIES = ['HARM_CATEGORY_UNSPECIFIED', 'HARM_CATEGORY_HARASSMENT', 'HARM_CATEGORY_HATE_SPEECH', 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'HARM_CATEGORY_DANGEROUS_CONTENT', 'HARM_CATEGORY_CIVIC_INTEGRITY'];

    // Only complete, content-free sentences survive. Regex redaction/truncation of
    // arbitrary prose cannot guarantee that unquoted lyrics or credentials are removed.
    private const MESSAGES = [
        'No audio returned.',
        'Unknown reason.',
        'The response was blocked due to safety reasons.',
        'The response was blocked due to recitation.',
        'The response was blocked due to prohibited content.',
        'The response was blocked for other reasons.',
        'The model stopped generating for an unknown reason.',
    ];

    public static function safeMessage(mixed $value): ?string
    {
        return is_string($value) && in_array(trim($value), self::MESSAGES, true) ? trim($value) : null;
    }

    public static function fields(mixed $data, int $status): array
    {
        $data = is_array($data) ? $data : [];

        return array_filter([
            'response_http_status' => $status,
            'provider_code' => \App\Services\JobFailureDetails::reason(data_get($data, 'error.code')),
            'provider_status' => \App\Services\JobFailureDetails::reason(data_get($data, 'error.status') ?? ($data['status'] ?? null)),
            'provider_message' => self::safeMessage(data_get($data, 'error.message') ?? data_get($data, 'candidates.0.finishMessage')),
            'prompt_ratings' => self::ratings(data_get($data, 'promptFeedback.safetyRatings')),
            'candidate_ratings' => self::ratings(data_get($data, 'candidates.0.safetyRatings')),
        ]);
    }

    public static function record(mixed $data, string $model, string $jobId, int $httpStatus, int $started): void
    {
        try {
            $data = is_array($data) ? $data : [];
            $candidates = is_array($data['candidates'] ?? null) ? $data['candidates'] : [];
            $prompt = is_array($data['promptFeedback'] ?? null) ? $data['promptFeedback'] : [];
            $summaries = [];
            foreach (array_slice($candidates, 0, 4) as $candidate) {
                $candidate = is_array($candidate) ? $candidate : [];
                $parts = $candidate['content']['parts'] ?? [];
                $parts = is_array($parts) ? $parts : [];
                $types = [];
                $audioPresent = false;
                $inlineDataPresent = false;
                foreach (array_slice($parts, 0, 32) as $part) {
                    if (! is_array($part)) {
                        $types[] = 'unknown';

                        continue;
                    }
                    $known = false;
                    foreach (['text', 'inlineData', 'inline_data', 'fileData', 'file_data', 'functionCall', 'functionResponse', 'executableCode', 'codeExecutionResult'] as $type) {
                        if (array_key_exists($type, $part)) {
                            $types[] = $type;
                            $known = true;
                        }
                    }
                    if (! $known) {
                        $types[] = 'unknown';
                    }
                    foreach (['inlineData', 'inline_data', 'fileData', 'file_data'] as $type) {
                        $blob = is_array($part[$type] ?? null) ? $part[$type] : [];
                        $mime = $blob['mimeType'] ?? $blob['mime_type'] ?? null;
                        $audioPresent = $audioPresent || (is_string($mime) && str_starts_with(strtolower($mime), 'audio/'));
                        if (in_array($type, ['inlineData', 'inline_data'], true)) {
                            $inlineDataPresent = $inlineDataPresent || isset($blob['data']);
                        }
                    }
                }
                $message = $candidate['finishMessage'] ?? null;
                $normalized = is_string($message) && strlen($message) <= 512
                    ? trim(preg_replace('/\s+/', ' ', $message)) : null;
                $summaries[] = [
                    'finish_reason' => self::enum($candidate['finishReason'] ?? null, self::REASONS),
                    'finish_message' => $message === null ? null : (in_array($normalized, self::MESSAGES, true) ? $normalized : '[redacted]'),
                    'finish_message_redacted' => $message !== null && ! in_array($normalized, self::MESSAGES, true),
                    'safety_ratings' => self::ratings($candidate['safetyRatings'] ?? null),
                    'part_count' => count($parts),
                    'parts_truncated' => count($parts) > 32,
                    'part_types' => array_values(array_unique($types)),
                    'audio_part_present' => $audioPresent,
                    'inline_data_present' => $inlineDataPresent,
                ];
            }
            Log::warning('LyriaProvider developer failure diagnostics', [
                'diagnostic_version' => 1,
                'provider' => 'lyria',
                'api' => 'developer',
                'generation_job_id' => preg_match('/\A[0-9a-f-]{36}\z/i', $jobId) ? $jobId : null,
                'model' => self::identifier($model),
                'http_status' => $httpStatus,
                'elapsed_ms' => max(0, (int) ((hrtime(true) - $started) / 1_000_000)),
                'response_id' => self::identifier($data['responseId'] ?? null),
                'model_version' => self::identifier($data['modelVersion'] ?? null),
                'prompt_block_reason' => self::enum($prompt['blockReason'] ?? null, self::REASONS),
                'prompt_safety_ratings' => self::ratings($prompt['safetyRatings'] ?? null),
                'candidate_count' => count($candidates),
                'candidates_truncated' => count($candidates) > 4,
                'candidates' => $summaries,
            ]);
        } catch (\Throwable) {
            // Observability must never change generation, retry or credit outcomes.
        }
    }

    private static function enum(mixed $value, array $allowed): ?string
    {
        return $value === null ? null : (in_array($value, $allowed, true) ? $value : 'UNRECOGNIZED');
    }

    private static function identifier(mixed $value): ?string
    {
        return is_string($value) && strlen($value) <= 128
            && preg_match('/\A[a-zA-Z0-9_.:-]+\z/', $value)
            && ! preg_match('/AIza|Bearer|secret|token|password|api.key/i', $value)
            ? $value : null;
    }

    public static function ratings(mixed $ratings): array
    {
        $safe = [];
        foreach (array_slice(is_array($ratings) ? $ratings : [], 0, 16) as $rating) {
            if (! is_array($rating)) {
                continue;
            }
            $safe[] = [
                'category' => self::enum($rating['category'] ?? null, self::CATEGORIES),
                'probability' => self::enum($rating['probability'] ?? null, ['HARM_PROBABILITY_UNSPECIFIED', 'NEGLIGIBLE', 'LOW', 'MEDIUM', 'HIGH']),
                'severity' => self::enum($rating['severity'] ?? null, ['HARM_SEVERITY_UNSPECIFIED', 'NEGLIGIBLE', 'LOW', 'MEDIUM', 'HIGH']),
                'blocked' => is_bool($rating['blocked'] ?? null) ? $rating['blocked'] : null,
            ];
        }

        return $safe;
    }
}
