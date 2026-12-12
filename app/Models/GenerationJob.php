<?php

namespace App\Models;

use App\Models\Concerns\GuardsAccountCreation;
use App\Services\AccountWriteGuard;
use App\Services\FailurePresentationService;
use App\Services\GenerationFailureDiagnostics;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class GenerationJob extends Model
{
    protected static function booted(): void
    {
        static::saved(function (self $job) {
            if ($job->job_class === \App\Jobs\GenerateSongJob::class && $job->status === 'done'
                && ($job->wasRecentlyCreated || $job->wasChanged('status')) && $job->user_id && $job->clip_id) {
                $userId = $job->user_id;
                DB::afterCommit(fn () => rescue(fn () => app(\App\Services\UserRegions::class)->refreshMainLanguage($userId)));
            }
        });
    }

    protected function performUpdate(Builder $query)
    {
        if ($this->isDirty('status') && in_array($this->status, ['pending', 'running'], true)) {
            return DB::transaction(function () use ($query) {
                AccountWriteGuard::lock((string) $this->user_id);

                return parent::performUpdate($query);
            });
        }

        return parent::performUpdate($query);
    }

    use GuardsAccountCreation;
    use HasUuids;

    protected $fillable = [
        'user_id', 'clip_id', 'job_class', 'ai_provider',
        'status', 'progress_pct', 'progress_message', 'progress_stage', 'retry_request',
        'credits_reserved', 'credits_charged',
        'provider_job_id', 'provider_response', 'request_metadata',
        'error_message', 'attempts',
        'started_at', 'completed_at', 'parent_generation_job_id', 'audio_saved_at', 'cover_sequence',
    ];

    protected $hidden = ['retry_request'];

    protected $casts = [
        'retry_request' => 'encrypted:array',
        'provider_response' => 'array',
        'request_metadata' => 'array',
        'audio_saved_at' => 'datetime',
        'cover_sequence' => 'integer',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function setErrorMessageAttribute(mixed $value): void
    {
        if (is_string($value) && in_array($value, GenerationFailureDiagnostics::CODES, true)) {
            $this->attributes['error_message'] = $value;

            return;
        }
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
