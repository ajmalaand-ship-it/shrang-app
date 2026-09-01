<?php

namespace App\Models;

use App\Services\FailurePresentationService;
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
        'duration_seconds', 'provider_cost_usd',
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
}
