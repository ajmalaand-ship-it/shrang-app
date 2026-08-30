<?php

namespace App\Services;

use App\Models\AiUsageLog;
use App\Models\Clip;
use App\Models\CreditReservation;
use App\Models\CreditTransaction;
use App\Models\GenerationJob;
use Carbon\CarbonImmutable;

final class FailurePresentationService
{
    private const LIFECYCLE_HARDENING_AT = '2026-08-23 06:47:51';

    /**
     * Return presentation keys only. Stored provider and technical text is never returned.
     *
     * @return array{reason_key: string, billing_key: string}
     */
    public function forClip(Clip $clip, ?GenerationJob $job = null): array
    {
        $job ??= $clip->generationJobs()->latest()->first();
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
            'provider_unavailable' => 'ui.failure.reason_provider_unavailable',
            'timeout' => 'ui.failure.reason_timeout',
            'provider_blocked' => 'ui.failure.reason_provider_blocked',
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

        $value = strtolower(trim((string) $evidence));

        if ($status === 'timeout' || str_contains($value, 'timeout') || str_contains($value, 'timed out')
            || str_contains($value, 'curl error 28')) {
            return 'Timeout';
        }
        if (str_contains($value, 'prohibited_content') || str_contains($value, 'prohibited content')
            || str_contains($value, 'safety') || str_contains($value, 'blocklist')
            || str_contains($value, 'copyright') || str_contains($value, 'rejected')) {
            return 'Provider rejected request';
        }
        if (str_contains($value, '429') || str_contains($value, 'rate limit')
            || str_contains($value, 'resource_exhausted') || str_contains($value, 'quota')
            || str_contains($value, 'capacity') || str_contains($value, 'internal_error')
            || preg_match('/\b5\d\d\b/', $value)) {
            return 'Provider unavailable / rate limited';
        }
        if (str_contains($value, 'generation ended before durable output')
            || str_contains($value, 'queue_attempts_exhausted')
            || str_contains($value, 'terminal_provider_or_output_failure')) {
            return 'Generation lifecycle failure';
        }
        if (str_contains($value, 'storage') || str_contains($value, 'file not found')
            || str_contains($value, 'disk') || str_contains($value, 'filesystem')) {
            return 'Storage/media unavailable';
        }
        if (str_contains($value, 'validation') || str_contains($value, 'invalid input')
            || str_contains($value, 'unprocessable')) {
            return 'Validation/input failure';
        }
        if (str_contains($value, 'audio') || str_contains($value, 'media')
            || str_contains($value, 'output') || str_contains($value, 'decode')
            || str_contains($value, 'ffprobe')) {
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
        $value = strtolower(trim($evidence));
        if ($value === '') {
            return null;
        }
        if (str_contains($value, 'generation ended before durable output')) {
            return 'incomplete';
        }
        if (str_contains($value, 'prohibited_content') || str_contains($value, 'prohibited content')
            || str_contains($value, 'safety') || str_contains($value, 'blocklist')
            || str_contains($value, 'copyright')) {
            return 'provider_blocked';
        }
        if (str_contains($value, 'timeout') || str_contains($value, 'timed out')
            || str_contains($value, 'curl error 28')) {
            return 'timeout';
        }
        if (str_contains($value, '429') || str_contains($value, 'rate limit')
            || str_contains($value, 'quota') || str_contains($value, 'capacity')
            || str_contains($value, 'internal_error') || preg_match('/\b5\d\d\b/', $value)) {
            return 'provider_unavailable';
        }
        if (str_contains($value, 'no audio') || str_contains($value, 'no_audio')
            || str_contains($value, 'audio data missing') || str_contains($value, 'missing_or_invalid_audio')
            || str_contains($value, 'invalid audio') || str_contains($value, 'invalid_audio')) {
            return 'no_audio';
        }

        return null;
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
