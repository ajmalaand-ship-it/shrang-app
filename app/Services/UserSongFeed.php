<?php

namespace App\Services;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class UserSongFeed
{
    public const TYPES = [
        'song' => GenerateSongJob::class,
        'bed' => GenerateBedMusicJob::class,
        'cover' => GenerateCoverImageJob::class,
        'reel' => GenerateReelJob::class,
    ];

    public static function query(bool $internal = false): Builder
    {
        if ($internal) {
            return GenerationOutcome::live(GenerationJob::query())->where('job_class', GenerateSongJob::class)
                ->whereIn('user_id', ReportAccounts::internalIds())
                ->whereHas('user', fn ($owner) => $owner->whereNull('deletion_started_at'))
                ->whereHas('clip', fn ($clip) => $clip->whereColumn('clips.user_id', 'generation_jobs.user_id'));
        }

        return GenerationOutcome::live(GenerationJob::query())
            ->whereIn('job_class', self::TYPES)
            ->whereHas('user', fn (Builder $user) => $user->whereNotIn('role', User::SHOWCASE_TEAM_ROLES)
                ->where('is_test', false)->whereNull('deletion_started_at'));
    }

    public static function assets(HasMany $assets): void
    {
        $assets->whereIn('type', ['song_audio', 'bed_audio', 'uploaded_audio', 'cover_image', 'reel_video'])
            ->where('is_primary', true)->where('is_temp', false)->where('lifecycle_status', 'ready')
            ->whereIn('storage_disk', [config('media.public_disk'), config('media.private_disk')]);
    }

    public static function mayReadContent(GenerationJob $job): bool
    {
        return $job->clip && $job->clip->user_id === $job->user_id;
    }

    public static function asset(GenerationJob $job, string $kind): ?MediaAsset
    {
        $clip = $job->clip;
        if ($job->status !== 'done' || ! self::mayReadContent($job)
            || $clip->status !== 'ready' || $clip->filesUnavailable()) {
            return null;
        }

        $types = $kind === 'cover' ? ['cover_image'] : match ($job->job_class) {
            GenerateSongJob::class => ['song_audio', 'uploaded_audio'],
            GenerateBedMusicJob::class => ['bed_audio'],
            GenerateReelJob::class => ['reel_video'],
            default => ['song_audio', 'bed_audio', 'uploaded_audio'],
        };
        $matching = $clip->mediaAssets->where('user_id', $job->user_id)->whereIn('type', $types);

        return $matching->firstWhere('generation_job_id', $job->id)
            ?? ($kind === 'cover' || $job->job_class === GenerateCoverImageJob::class
                ? $matching->first()
                : $matching->firstWhere('generation_job_id', null));
    }
}
