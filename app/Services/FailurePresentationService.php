<?php

namespace App\Services;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateSongJob;
use App\Models\AiUsageLog;
use App\Models\Clip;
use App\Models\CreditReservation;
use App\Models\CreditTransaction;
use App\Models\GenerationJob;
use Carbon\CarbonImmutable;

final class FailurePresentationService
{
    private const LIFECYCLE_HARDENING_AT = '2026-08-23 06:47:51';

    private const SAFE_FAILURE_CODES = [
        'timeout',
        'provider_rejected',
        'provider_unavailable',
        'provider_credentials_unavailable',
        'no_image',
        'alignment_input_unavailable',
        'alignment_incomplete',
        'alignment_invalid_json',
        'alignment_invalid_intervals',
        'alignment_no_matches',
        'provider_rate_limited',
        'no_audio',
        'generation_lifecycle_failure',
        'storage_failure',
        'validation_failure',
        'media_processing_failure',
        'unknown_failure',
        'provider_500',
        'prohibited_content',
        'provider_blocked_other',
        'recitation_copyright',
        'rate_limited',
        'redis_unavailable',
        'worker_killed',
        'storage_error',
        'billing_insufficient_credits',
        'billing_reservation_error',
        'unknown',
    ];

    private const PROVIDER_METADATA_KEYS = [
        'status',
        'provider',
        'duration_seconds',
        'engine',
        'model',
        'error_category',
        'retryable',
        'http_status',
        'finish_reason',
        'block_reason',
    ];

    public static function safeFailureCode(?string $evidence, ?string $status = null): string
    {
        $value = strtolower(trim((string) $evidence));

        if (in_array($value, self::SAFE_FAILURE_CODES, true)) {
            return $value;
        }
        if ($status === 'timeout' || str_contains($value, 'timeout') || str_contains($value, 'timed out')
            || str_contains($value, 'curl error 28')) {
            return 'timeout';
        }
        if ($status === 'rate_limited') {
            return 'provider_rate_limited';
        }
        if (str_contains($value, 'prohibited_content') || str_contains($value, 'prohibited content')
            || str_contains($value, 'safety') || str_contains($value, 'blocklist')
            || str_contains($value, 'copyright') || str_contains($value, 'rejected')) {
            return 'provider_rejected';
        }
        if (preg_match('/\b429\b/', $value) || str_contains($value, 'rate limit')
            || str_contains($value, 'resource_exhausted')) {
            return 'provider_rate_limited';
        }
        if (str_contains($value, 'quota') || str_contains($value, 'capacity')
            || str_contains($value, 'internal_error')
            || preg_match('/\b5\d\d\b/', $value)) {
            return 'provider_unavailable';
        }
        if (str_contains($value, 'no audio') || str_contains($value, 'no_audio')
            || str_contains($value, 'audio data missing') || str_contains($value, 'missing_or_invalid_audio')) {
            return 'no_audio';
        }
        if (str_contains($value, 'generation ended before durable output')
            || str_contains($value, 'queue_attempts_exhausted')
            || str_contains($value, 'terminal_provider_or_output_failure')) {
            return 'generation_lifecycle_failure';
        }
        if (str_contains($value, 'storage') || str_contains($value, 'file not found')
            || str_contains($value, 'disk') || str_contains($value, 'filesystem')) {
            return 'storage_failure';
        }
        if (str_contains($value, 'validation') || str_contains($value, 'invalid input')
            || str_contains($value, 'unprocessable')) {
            return 'validation_failure';
        }
        if (str_contains($value, 'audio') || str_contains($value, 'media')
            || str_contains($value, 'output') || str_contains($value, 'decode')
            || str_contains($value, 'ffprobe') || str_contains($value, 'ffmpeg')) {
            return 'media_processing_failure';
        }

        return 'unknown_failure';
    }

    /** @return array<string, string|int|float|bool|null> */
    public static function allowlistedProviderMetadata(?array $metadata): array
    {
        $safe = [];
        foreach (self::PROVIDER_METADATA_KEYS as $key) {
            $value = $metadata[$key] ?? null;
            if (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
                if (array_key_exists($key, $metadata ?? [])) {
                    $safe[$key] = $value;
                }

                continue;
            }
            if (is_string($value) && strlen($value) <= 80 && preg_match('/\A[a-zA-Z0-9._:-]+\z/', $value)) {
                $safe[$key] = $value;
            }
        }

        return $safe;
    }

    /**
     * Return presentation keys only. Stored provider and technical text is never returned.
     *
     * @return array{reason_key: string, billing_key: string}
     */
    public function forClip(Clip $clip, ?GenerationJob $job = null): array
    {
        $job ??= $clip->generationJobs()->where('status', 'failed')
            ->whereIn('job_class', [GenerateSongJob::class, GenerateBedMusicJob::class])->latest()->first()
            ?? $clip->generationJobs()->latest()->first();
        $evidence = (string) ($job?->error_message ?? '');

        if ($job && $this->category($evidence) === null) {
            $usageEvidence = AiUsageLog::query()
                ->where('generation_job_id', $job->id)
                ->whereIn('status', ['error', 'timeout'])
                ->latest('created_at')
                ->value('error_code');
            $evidence = (string) ($usageEvidence ?? '');
        }

        $reasonKey = match ($this->category($evidence)) {
            'provider_unavailable', 'provider_rate_limited' => 'ui.failure.reason_provider_unavailable',
            'timeout' => 'ui.failure.reason_timeout',
            'provider_blocked' => 'ui.failure.reason_restricted_content',
            'no_audio' => 'ui.failure.reason_no_audio',
            'incomplete' => 'ui.failure.reason_incomplete',
            default => $clip->created_at && $clip->created_at->lt(CarbonImmutable::parse(self::LIFECYCLE_HARDENING_AT))
                ? 'ui.failure.reason_unavailable_older'
                : 'ui.failure.reason_unavailable',
        };

        return [
            'reason_key' => $reasonKey,
            'billing_key' => $job && $this->releaseIsProven($job)
                ? 'ui.failure.billing_released'
                : 'ui.failure.billing_review',
        ];
    }

    public function operationalReason(?string $evidence, ?string $status = null): string
    {
        if ($status === 'success') {
            return '—';
        }

        $value = self::safeFailureCode($evidence, $status);

        if ($value === 'timeout') {
            return 'Timeout';
        }
        if ($value === 'provider_rejected') {
            return 'Provider rejected request';
        }
        if (in_array($value, ['provider_unavailable', 'provider_credentials_unavailable', 'provider_rate_limited'], true)) {
            return 'Provider unavailable / rate limited';
        }
        if ($value === 'no_image') {
            return 'No usable image returned';
        }
        if ($value === 'generation_lifecycle_failure') {
            return 'Generation lifecycle failure';
        }
        if ($value === 'storage_failure') {
            return 'Storage/media unavailable';
        }
        if ($value === 'validation_failure') {
            return 'Validation/input failure';
        }
        if (in_array($value, ['no_audio', 'media_processing_failure'], true)) {
            return 'Media/output processing failed';
        }

        return 'Unknown operational failure';
    }

    public function jobOperationalReason(?string $evidence, ?string $status = null): string
    {
        $reason = $this->operationalReason($evidence, $status);

        return match ($reason) {
            'Timeout' => 'Generation timed out',
            'Media/output processing failed' => 'Audio or media processing failed',
            'Storage/media unavailable' => 'Storage or media unavailable',
            'Generation lifecycle failure' => 'Generation failed',
            'Unknown operational failure' => 'Generation failed — detailed cause not recorded.',
            default => $reason,
        };
    }

    private function category(string $evidence): ?string
    {
        if (trim($evidence) === '') {
            return null;
        }

        return match (self::safeFailureCode($evidence)) {
            'generation_lifecycle_failure' => 'incomplete',
            'provider_rejected', 'prohibited_content', 'recitation_copyright' => 'provider_blocked',
            'provider_blocked_other', 'worker_killed' => 'incomplete',
            'storage_error', 'storage_failure' => 'provider_unavailable',
            'timeout' => 'timeout',
            'provider_unavailable', 'provider_credentials_unavailable', 'provider_rate_limited', 'provider_500', 'rate_limited', 'redis_unavailable' => 'provider_unavailable',
            'no_audio' => 'no_audio',
            default => null,
        };
    }

    private function releaseIsProven(GenerationJob $job): bool
    {
        $released = CreditReservation::query()
            ->where('generation_job_id', $job->id)
            ->whereIn('status', ['released', 'expired'])
            ->exists();
        $debited = CreditTransaction::query()
            ->where('reference_id', $job->id)
            ->where('type', 'debit')
            ->exists();

        return $released && ! $debited;
    }
}
