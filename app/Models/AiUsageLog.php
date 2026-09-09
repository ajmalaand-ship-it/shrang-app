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
        'capability', 'prompt_tokens', 'output_tokens',
        'duration_seconds', 'provider_cost_usd', 'provider_exposure_key',
        'latency_ms', 'status', 'error_code', 'created_at',
    ];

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
