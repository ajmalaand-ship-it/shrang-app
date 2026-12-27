<?php

namespace App\Services;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Models\AiUsageLog;
use App\Models\Clip;
use App\Models\CreditReservation;
use App\Models\CreditTransaction;
use App\Models\GenerationJob;

final class FailurePresentationService
{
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

        if (preg_match('/^reading_(?:http_[1-5][0-9]{2}|transport|blocked(?:_safety|_blocklist|_prohibited_content|_image_safety|_other)?|finish|missing|json|theme|energy|speaker|world)$/D', $value)) return $value;
        if (in_array($value, self::SAFE_FAILURE_CODES, true) || isset(GenerationErrorCatalog::MESSAGES[$value])) {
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
     * @return array{known_work_job: ?string, reason_key: string, billing_key: string, help_url: string}
     */
    public function forClip(Clip $clip, ?GenerationJob $job = null): array
    {
        $job ??= $clip->generationJobs()->where('status', 'failed')
            ->whereIn('job_class', [GenerateSongJob::class, GenerateBedMusicJob::class])->latest()->first()
            ?? $clip->generationJobs()->latest()->first();
        $evidence = $job ? (string) JobFailureDetails::evidence($job) : '';

        if ($job && ($evidence === '' || GenerationErrorCatalog::code(self::safeFailureCode($evidence)) === 'unexpected_error')) {
            $usageEvidence = AiUsageLog::query()
                ->where('generation_job_id', $job->id)
                ->when(($job->request_metadata['effective_model'] ?? null) === \App\Services\Pashto\SingingPipeline::MODEL, fn ($q) => $q->where('capability', 'song'))
                ->whereIn('status', ['error', 'timeout'])
                ->latest('created_at')
                ->value('error_code');
            $evidence = $usageEvidence ?? $evidence;
        }

        $output = match ($job?->job_class) {
            GenerateCoverImageJob::class => 'cover',
            GenerateReelJob::class => 'reel',
            default => null,
        };

        $code = self::safeFailureCode($evidence);

        if ($job && $output === null && $code === 'provider_unavailable'
            && ((JobFailureDetails::fields($job)['http_status'] ?? 0) >= 500
                || preg_match('/\b5\d\d\b/', (string) $evidence))) {
            $code = 'provider_500';
        }
        if ($job && $output === null && self::safetyBlock($job, $code)) {
            $code = 'prohibited_content';
        }

        return [
            'recovery' => $job ? $this->recovery($job, $code) : null,
            'known_work_job' => $code === 'known_work' ? $job?->id : null,
            'edit_job' => $job?->user_id === $clip->user_id ? $job?->id : null,
            'reason_key' => $output === null ? self::audioMessage($code) : GenerationErrorCatalog::user($code, $output),
            'help_url' => GenerationErrorCatalog::helpUrl($code, $output),
            'billing_key' => $job ? $this->creditMessage($job) : '',
        ];
    }

    private static function safetyBlock(GenerationJob $job, string $code): bool
    {
        return $code !== 'known_work' && (bool) array_intersect(
            ['SAFETY', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'CONTENT_BLOCKED', 'SAFETY_BLOCKED'],
            array_map('strtoupper', array_map('strval', JobFailureDetails::fields($job)))
        );
    }

    private function recovery(GenerationJob $job, string $code): ?array
    {
        if ($job->status !== 'failed' || $job->user_id !== auth()->id()
            || ! in_array($job->job_class, [GenerateSongJob::class, GenerateBedMusicJob::class], true)) {
            return null;
        }

        $song = $job->job_class === GenerateSongJob::class;
        $valid = GenerationRetryService::hasReplay($job);
        $action = match (GenerationErrorCatalog::code($code)) {
            'known_work' => 'known',
            'provider_rejected', 'provider_blocked_other' => $song ? 'review' : 'settings',
            'invalid_input', 'invalid_lyrics' => 'settings',
            'provider_rate_limited', 'provider_unavailable' => 'retry',
            'queue_failed' => in_array($code, ['queue_dispatch_failed', 'lost_pending_generation'], true) ? 'retry' : 'clips',
            default => 'clips',
        };
        if (! $valid && $action !== 'known') {
            $action = 'clips';
        }
        $edit = match ($action) {
            'review', 'settings' => __('recovery.'.$action),
            default => __('recovery.draft'),
        };
        $settings = app(AdminSettingsService::class);
        $seconds = (int) ($job->request_metadata['requested_duration'] ?? 0);
        $cost = ! $song ? $settings->creditCost('bed')
            : (in_array($seconds, [30, 60, 180], true) ? $settings->songCreditCost($seconds) : null);
        $short = $alternatives = $price = '';
        if ($valid && $cost !== null) {
            $available = app(CreditService::class)->spendableBalance(auth()->user());
            $points = fn ($n) => ArabicCount::points($n, 'ui.home.credits_word', true);

            if ($available < $cost) {
                $short = __('conversion.short', ['n' => $points($cost - $available)]);
                $price = __('ui.credits.balance').' · '.$points($available).' — '
                    .($song ? __('ui.song_studio.lengths.'.$seconds) : __('ui.progress.kind.bed')).' · '.$points($cost);
                $options = [];
                foreach ([30, 60] as $length) {
                    if ($song && $length < $seconds && ($amount = $settings->songCreditCost($length)) <= $available) {
                        $options[] = __('ui.song_studio.lengths.'.$length).' · '.$points($amount);
                    }
                }
                $alternatives = implode(' / ', $options);
                if ($action === 'retry') {
                    $action = 'draft';
                }
            }
        }
        return compact('action', 'edit', 'valid', 'short', 'alternatives', 'price');
    }

    private static function audioMessage(string $code): string
    {
        if ($code === 'prohibited_content') {
            return __('recovery.safety');
        }
        if (in_array($code, ['generation_lifecycle_failure', 'worker_killed', 'stale_generation_abandoned', 'overdue_generation_abandoned'], true)) {
            return __('recovery.uncertain');
        }
        if ($code === 'timeout') {
            return __('recovery.timeout');
        }
        if (in_array(GenerationErrorCatalog::code($code), ['provider_network', 'provider_500', 'unexpected_error', 'storage_error'], true)) {
            return __('recovery.uncertain');
        }

        return GenerationErrorCatalog::user($code);
    }

    /** Resolve only the failed audio cards on this page, without any credit lookups. */
    public function cardReasons(string $owner, array $clipIds): array
    {
        if (! $clipIds) {
            return [];
        }

        $jobs = GenerationJob::whereUserId($owner)->whereIn('clip_id', $clipIds)->whereStatus('failed')
            ->whereIn('job_class', [GenerateSongJob::class, GenerateBedMusicJob::class])
            ->latest()->get(['id', 'clip_id', 'job_class', 'error_message', 'provider_response',
                'request_metadata->failure as diagnostic', 'request_metadata->effective_model as requested_model'])
            ->unique('clip_id');
        $codes = [];
        $missing = [];
        foreach ($jobs as $job) {
            $job->request_metadata = ['failure' => json_decode($job->diagnostic ?? '', true)];
            $code = self::safeFailureCode(JobFailureDetails::evidence($job));
            if (self::safetyBlock($job, $code)) {
                $code = 'prohibited_content';
            }
            $codes[$job->clip_id] = $code;
            if (GenerationErrorCatalog::code($code) === 'unexpected_error') {
                $missing[$job->id] = $job;
            }
        }
        if ($missing) {
            $logs = AiUsageLog::whereIn('generation_job_id', array_keys($missing))->whereIn('status', ['error', 'timeout'])
                ->latest('created_at')->get(['generation_job_id', 'capability', 'error_code']);
            foreach ($logs as $log) {
                $job = $missing[$log->generation_job_id] ?? null;
                if ($job && ($job->requested_model !== \App\Services\Pashto\SingingPipeline::MODEL || $log->capability === 'song')) {
                    $codes[$job->clip_id] = self::safeFailureCode($log->error_code);
                    unset($missing[$job->id]);
                }
            }
        }

        return array_map(fn ($code) => self::audioMessage($code), $codes);
    }

    public function creditMessage(GenerationJob $job): string
    {
        $reservations = CreditReservation::query()->where('generation_job_id', $job->id)
            ->where('amount', '>', 0)->pluck('status');
        if ($reservations->contains('held')) {
            return __('ui.progress.credits_held');
        }
        if ((int) $job->credits_charged === 0 && $reservations->isNotEmpty()
            && $reservations->every(fn ($status) => in_array($status, ['released', 'expired'], true))
            && ! CreditTransaction::query()->where('reference_id', $job->id)->where('type', 'debit')->exists()) {
            return __('recovery.free');
        }

        return '';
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

        return GenerationErrorCatalog::admin($value);
    }

    public function jobOperationalReason(?string $evidence, ?string $status = null): string
    {
        if ($status !== null && ! in_array($status, ['failed', 'cancelled'], true)) {
            return '—';
        }
        $reason = $this->operationalReason($evidence, $status);

        return match ($reason) {
            'Timeout' => 'Generation timed out',
            'Media/output processing failed' => 'Audio or media processing failed',
            'Storage/media unavailable' => 'Storage or media unavailable',
            'Generation lifecycle failure' => 'Generation failed',
            default => $reason,
        };
    }

}
