<?php

namespace App\Models;

use App\Services\FailurePresentationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiUsageLog extends Model
{
    use HasUuids;

    public $timestamps = false;

    const CREATED_AT = 'created_at';

    protected $fillable = [
        'user_id', 'generation_job_id', 'provider',
        'model', 'capability', 'prompt_tokens', 'output_tokens', 'finish_reason', 'thinking_tokens', 'attempt_number',
        'duration_seconds', 'provider_cost_usd', 'provider_exposure_key',
        'latency_ms', 'status', 'error_code', 'created_at',
    ];

    public const LYRICS_FINISH_REASONS = ['STOP', 'MAX_TOKENS', 'SAFETY', 'RECITATION', 'LANGUAGE', 'OTHER', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII', 'MALFORMED_FUNCTION_CALL', 'FINISH_REASON_UNSPECIFIED', 'UNEXPECTED_TOOL_CALL', 'TOO_MANY_TOOL_CALLS', 'MISSING_THOUGHT_SIGNATURE', 'IMAGE_SAFETY', 'IMAGE_PROHIBITED_CONTENT', 'IMAGE_RECITATION', 'IMAGE_OTHER', 'NO_IMAGE'];

    public static function safeLyricsFinishReason(mixed $reason): ?string
    {
        if ($reason === null) return null;
        return in_array($reason, self::LYRICS_FINISH_REASONS, true) ? $reason : 'UNKNOWN';
    }

    public function setErrorCodeAttribute(mixed $value): void
    {
        $this->attributes['error_code'] = $value === null
            ? null
            : FailurePresentationService::safeFailureCode((string) $value, $this->attributes['status'] ?? null);
    }

    protected $casts = [
        'provider_cost_usd' => 'decimal:6',
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function generationJob(): BelongsTo
    {
        return $this->belongsTo(GenerationJob::class);
    }

    public function scopeRateLimited(Builder $query): Builder
    {
        return $query->whereRaw(self::rateLimitSql());
    }

    public static function rateLimitSql(string $errorColumn = 'error_code', string $statusColumn = 'status'): string
    {
        return "({$statusColumn} IN ('error', 'timeout') AND ({$errorColumn} = 'provider_rate_limited' OR {$errorColumn} LIKE '%429%' OR {$errorColumn} LIKE '%rate limit%' OR {$errorColumn} LIKE '%RESOURCE_EXHAUSTED%'))";
    }
}
