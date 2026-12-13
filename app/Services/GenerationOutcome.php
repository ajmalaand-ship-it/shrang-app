<?php

namespace App\Services;

use App\Models\GenerationJob;
use App\Jobs\GenerateSongJob;
use App\Jobs\GenerateCoverImageJob;
use Illuminate\Database\Eloquent\Builder;

final class GenerationOutcome
{
    public const EXPERIMENT = 'admin_experiment';
    public const LOW_HARAKAT = 'harakat_under_80';

    public static function live(Builder $jobs): Builder
    {
        return $jobs->where(fn ($q) => $q->whereNull('request_metadata->source')
            ->orWhere('request_metadata->source', '!=', self::EXPERIMENT));
    }

    public static function real(?\DateTimeInterface $since = null, ?\DateTimeInterface $before = null): Builder
    {
        return self::live(GenerationJob::query())->where(function ($q) use ($since, $before) {
            $q->where(function ($failed) use ($since, $before) {
                $failed->where('status', 'failed')->where(fn ($job) => $job
                    ->where('job_class', '!=', GenerateCoverImageJob::class)
                    ->orWhereNull('request_metadata->cover_mode')
                    ->orWhere('request_metadata->cover_mode', '!=', 'automatic'));
                self::window($failed, 'coalesce(completed_at, updated_at, created_at)', $since, $before);
            })->orWhere(function ($song) use ($since, $before) {
                $song->where('job_class', GenerateSongJob::class)->where('status', '!=', 'failed')
                    ->where(fn ($q) => $q->whereNull('request_metadata->song_content_retry->result')
                        ->orWhere('request_metadata->song_content_retry->result', '!=', 'recovered'))
                    ->where('request_metadata->language', 'ps')
                    ->whereIn('request_metadata->requested_duration', [60, 180])
                    ->where('request_metadata->music_generation_attempts[0]->requested_model_id', 'lyria-3.5')
                    ->where(fn ($q) => $q->where('status', 'done')
                        ->orWhereNotNull('request_metadata->music_generation_attempts[0]->reported_model_identity'))
                    ->whereRaw("json_extract(request_metadata, '$.pashto_singing.marking.eligible_letters') * 4 >
                        json_extract(request_metadata, '$.pashto_singing.marking.vocalized_letters') * 5");
                self::window($song, 'coalesce(completed_at, started_at, created_at)', $since, $before);
            });
        });
    }

    private static function window(Builder $jobs, string $column, ?\DateTimeInterface $since, ?\DateTimeInterface $before): void
    {
        if ($since !== null) {
            $jobs->whereRaw("$column >= ?", [$since]);
        }
        if ($before !== null) {
            $jobs->whereRaw("$column < ?", [$before]);
        }
    }

    public static function code(GenerationJob $job): string
    {
        return $job->status === 'failed' ? GenerationErrorCatalog::code(GenerationErrorCatalog::jobEvidence($job)) : self::LOW_HARAKAT;
    }

    public static function message(string $code): string
    {
        return $code === self::LOW_HARAKAT
            ? 'Lyria received a Pashto song with under 80% pronunciation-mark coverage.'
            : GenerationErrorCatalog::admin($code);
    }
}
