<?php

namespace App\Services;

use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use Illuminate\Database\Eloquent\Collection;

final class PublicSongIndex
{
    public function __construct(private AdminSongPublication $publication) {}

    public function sitemap(): Collection
    {
        $songs = $this->publication->published()->whereNotNull('slug')
            ->orderBy('created_at')->orderBy('id')
            ->get(['id', 'slug', 'title', 'language', 'lyrics_input', 'updated_at']);

        return $songs->except($this->duplicates($songs))->sortByDesc('updated_at');
    }

    public function isDuplicate(Clip $song): bool
    {
        if (blank($song->lyrics_input)) {
            return false;
        }
        // The database collation can match different lyrics. Compare exact bytes below.
        $songs = $this->publication->published()->whereNotNull('slug')
            ->where('language', $song->language)->where('lyrics_input', $song->lyrics_input)
            ->orderBy('created_at')->orderBy('id')->get(['id', 'language', 'lyrics_input']);

        return in_array($song->id, $this->duplicates($songs), true);
    }

    private function duplicates(Collection $songs): array
    {
        $candidates = $songs->filter(fn ($song) => filled($song->lyrics_input))
            ->groupBy(fn ($song) => hash('sha256', serialize([$song->language, $song->lyrics_input])))
            ->filter(fn ($group) => $group->count() > 1);
        if ($candidates->isEmpty()) {
            return [];
        }

        // Read the style of the active recording, not a superseded generation.
        (new Collection($candidates->flatten(1)->all()))->load([
            'mediaAssets' => fn ($q) => $q->where('type', 'song_audio')->where('is_primary', true)
                ->where('is_temp', false)->where('lifecycle_status', 'ready')
                ->select(['clip_id', 'generation_job_id']),
            'generationJobs' => fn ($q) => $q->where('job_class', GenerateSongJob::class)->where('status', 'done')
                ->select(['id', 'clip_id', 'request_metadata', 'retry_request']),
        ]);
        $duplicates = [];
        foreach ($candidates as $group) {
            $seen = [];
            foreach ($group as $song) {
                $jobId = $song->mediaAssets->first()?->generation_job_id;
                $jobs = $jobId ? $song->generationJobs->where('id', $jobId) : $song->generationJobs;
                if ($jobs->count() !== 1) {
                    continue;
                }
                $job = $jobs->first();
                $style = $job->request_metadata['style'] ?? $job->retry_request['input']['style'] ?? '';
                if (! is_string($style)) {
                    continue;
                }
                if (isset($seen[$style])) {
                    $duplicates[] = $song->id;
                }
                $seen[$style] = true;
            }
        }

        return $duplicates;
    }
}
