<?php

namespace App\Models;

use App\Services\FailurePresentationService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GenerationJob extends Model
{
    protected function performUpdate(\Illuminate\Database\Eloquent\Builder $query)
    {
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'deletion_started_at') && $this->isDirty('status') && in_array($this->status, ['pending', 'running'], true)) {
            return \Illuminate\Support\Facades\DB::transaction(function () use ($query) {
                \App\Services\AccountWriteGuard::lock((string) $this->user_id);
                return parent::performUpdate($query);
            });
        }
        return parent::performUpdate($query);
    }

    use \App\Models\Concerns\GuardsAccountCreation;

    use HasUuids;

    protected $fillable = [
        'user_id', 'clip_id', 'job_class', 'ai_provider',
        'status', 'progress_pct', 'progress_message',
        'credits_reserved', 'credits_charged',
        'provider_job_id', 'provider_response', 'request_metadata',
        'error_message', 'attempts',
        'started_at', 'completed_at',
    ];

    protected $casts = [
        'provider_response' => 'array',
        'request_metadata' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function setErrorMessageAttribute(mixed $value): void
    {
        $this->attributes['error_message'] = $value === null
            ? null
            : FailurePresentationService::safeFailureCode((string) $value);
    }

    public function setProviderResponseAttribute(mixed $value): void
    {
        $metadata = is_array($value) ? $value : [];
        $this->attributes['provider_response'] = json_encode(
            FailurePresentationService::allowlistedProviderMetadata($metadata),
            JSON_THROW_ON_ERROR,
        );
    }

    public function clip(): BelongsTo
    {
        return $this->belongsTo(Clip::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
