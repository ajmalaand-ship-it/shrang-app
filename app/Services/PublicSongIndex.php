<?php

namespace App\Services;

use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class PublicSongIndex
{
    public function __construct(private HomepageContent $home) {}

    private function songs(?string $language = null): Builder
    {
        $clips = $language ? $this->home->eligible($language) : $this->home->allLanguages();

        return $this->home->approvedForAutomaticLists($this->home->songs($clips))
            ->whereNotNull('slug')->where('slug', '!=', '');
    }

    public function sitemap(): Collection
    {
        // Each published recording has its own URL, even when two use the same words.
        return $this->songs()->where('lyrics_public', true)->whereNotNull('lyrics_input')
            ->latest('updated_at')->orderBy('id')
            ->get(['id', 'slug', 'title', 'language', 'lyrics_input', 'updated_at'])
            ->filter(fn (Clip $clip) => filled($clip->lyrics_input));
    }

    public function edition(Clip $current, string $language): int
    {
        // Only publicly visible recordings can affect numbering for shared titles.
        $matches = $this->songs($language)->where('lyrics_public', true)
            ->where(fn (Builder $query) => $query->where('title', $current->public_display_title)
                ->orWhereNull('title')->orWhere('title', ''))
            ->oldest()->orderBy('id')
            ->get(['id', 'title', 'lyrics_input'])
            ->filter(fn (Clip $song) => $song->public_display_title === $current->public_display_title)
            ->values();

        return 1 + (int) $matches->search(fn (Clip $song) => $song->is($current));
    }

    public function links(string $language, ?Clip $current = null, ?string $style = null): Collection
    {
        $query = $this->songs($language)->select(['id', 'slug', 'language', 'title', 'lyrics_input']);
        if ($current) {
            $query->whereKeyNot($current->id);
        }
        if ($current && $style !== null) {
            // Match the job behind the active audio, never a superseded recording.
            $query->withExists(['generationJobs as matching_style' => function ($jobs) use ($style) {
                $jobs->where('job_class', GenerateSongJob::class)->where('status', 'done')
                    ->where(fn ($q) => $q->where('request_metadata->style', $style)
                        ->orWhere(fn ($retry) => $retry->whereNull('request_metadata->style')
                            ->where('retry_request->input->style', $style)))
                    ->whereExists(function ($audio) {
                        $audio->selectRaw('1')->from('media_assets')
                            ->whereColumn('media_assets.clip_id', 'generation_jobs.clip_id')
                            ->whereColumn('media_assets.generation_job_id', 'generation_jobs.id')
                            ->where('type', 'song_audio')->where('is_primary', true)
                            ->where('is_temp', false)->where('lifecycle_status', 'ready');
                    });
            }])->orderByDesc('matching_style');
        }

        return $query->latest('created_at')->orderBy('id')->limit(6)->get();
    }
}
