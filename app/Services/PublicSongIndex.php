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

    private function candidates(): Builder
    {
        // Legacy internal flags require the catalog's existing approval. An
        // explicit owner publication needs no homepage or Showcase placement.
        $approved = $this->home->approvedForAutomaticLists(Clip::internalOwner())->select('clips.id');

        return Clip::publiclyAvailable()
            ->where(fn ($query) => $query->where('ai_metadata->owner_public', true)->orWhereIn('clips.id', $approved))
            ->where('lyrics_public', true)->whereNotNull('lyrics_input')
            ->whereNotNull('slug')->where('slug', '!=', '')
            ->whereHas('user', fn ($owner) => $owner->whereNotNull('email_verified_at'))
            ->whereDoesntHave('reports', fn ($report) => $report->whereIn('status', ['pending', 'in_review']))
            ->whereDoesntHave('feature', fn ($feature) => $feature->where('is_blocked', true))
            ->whereHas('generationJobs', fn ($job) => $job->where('job_class', GenerateSongJob::class)
                ->whereColumn('generation_jobs.user_id', 'clips.user_id')->where('status', 'done'))
            ->with(['mediaAssets' => fn ($assets) => $assets->where('type', 'song_audio')
                ->where('is_primary', true)->where('is_temp', false)->where('lifecycle_status', 'ready')]);
    }

    private function qualifies(Clip $song): bool
    {
        if (($song->ai_metadata['force_noindex'] ?? false)
            || preg_match_all('/[\p{L}\p{N}]/u', $song->lyrics_input) < 20) {
            return false;
        }
        $audio = $song->mediaAssets->first();
        return $audio && filled($audio->storage_key)
            && in_array($audio->storage_disk, [config('media.private_disk'), config('media.public_disk')], true)
            && \Illuminate\Support\Facades\Storage::disk($audio->storage_disk)->exists($audio->storage_key);
    }

    public function eligible(Clip $clip): bool
    {
        if (! app(AdminSongPublication::class)->enabled()) {
            return false;
        }
        $song = $this->candidates()->whereKey($clip->id)->first();
        return $song && $this->qualifies($song);
    }

    public function sitemap(): Collection
    {
        return $this->representatives()->sortByDesc('updated_at')->values();
    }

    public function canonicalRecording(Clip $clip, ?string &$distinction = null): Clip
    {
        if (! $clip->lyrics_public || blank($clip->lyrics_input)) {
            return $clip;
        }

        $titles = [];
        $winner = $this->representatives($this->lyricsKey($clip), $clip->public_display_title, $titles)->first();
        if (count($titles) > 1 && $clip->created_at) {
            $date = $clip->created_at->format('Y-m-d H:i:s');
            $distinction = $date.(count(array_keys($titles, $date, true)) > 1 ? ' · '.$clip->slug : '');
        }

        return $winner ?? $clip;
    }

    private function lyricsKey(Clip $clip): string
    {
        // Normalize only the search copy. Preserve letters, case and non-Arabic combining marks.
        $text = \Normalizer::normalize($clip->lyrics_input);
        $text = preg_replace('/[\x{0610}-\x{061A}\x{0640}\x{064B}-\x{0652}\x{0656}-\x{065F}\x{0670}'
            .'\x{06D6}-\x{06DC}\x{06DF}-\x{06E4}\x{06E7}\x{06E8}\x{06EA}-\x{06ED}\p{Cf}]/u', '', $text);
        $text = trim(preg_replace('/[\p{P}\p{Z}\s]+/u', ' ', $text));

        return $text === '' ? 'empty:'.$clip->id : hash('sha256', $text);
    }

    private function representatives(?string $only = null, ?string $title = null, array &$titles = []): Collection
    {
        if (! app(AdminSongPublication::class)->enabled()) {
            return new Collection;
        }
        $songs = $this->candidates()
            ->oldest()->orderBy('id')
            ->select(['id', 'slug', 'title', 'language', 'lyrics_input', 'updated_at', 'created_at', 'ai_metadata']);

        $groups = [];
        foreach ($songs->lazy(250) as $song) {
            if (! $this->qualifies($song)) {
                continue;
            }
            if ($title !== null && $song->public_display_title === $title) {
                $titles[] = $song->created_at?->format('Y-m-d H:i:s');
            }
            $key = $this->lyricsKey($song);
            if ($only === null || $key === $only) {
                $groups[$key][] = $song;
            }
        }

        // Scan oldest first. Only duplicate groups need the current homepage cards and hero.
        $enabled = array_column(app(LanguageService::class)->interfaceLocales(), 'song_default');
        $showcase = [];
        $selected = new Collection;
        foreach ($groups as $group) {
            if (count($group) === 1) {
                $selected->push($group[0]);
                continue;
            }
            $winner = $group[0];
            foreach ($group as $song) {
                $scope = $song->language === 'fa' ? 'fa_af' : $song->language;
                if (! in_array($scope, $enabled, true)) {
                    continue;
                }
                if (! isset($showcase[$scope])) {
                    $page = $this->home->forPage($scope);
                    $showcase[$scope] = [...$page['featured']->modelKeys(), $page['heroClip']?->id];
                }
                if (in_array($song->id, $showcase[$scope], true)) {
                    $winner = $song;
                    break;
                }
            }
            $selected->push($winner);
        }

        return $selected;
    }

    public function links(string $language, ?Clip $current = null, ?string $style = null): Collection
    {
        $query = $this->songs($language)->select(['id', 'slug', 'language', 'title', 'lyrics_input']);
        if ($current) {
            $query->whereKeyNot($current->id);
        }
        if ($current && $style !== null) {
            // Match the job behind the active audio, never a superseded recording.
            $query->withExists(['generationJobs as matching_style' => $this->matchingStyle($style)])
                ->orderByDesc('matching_style');
        }

        return $query->latest('created_at')->orderBy('id')->limit(6)->get();
    }

    public function examples(string $language, string $style): Collection
    {
        return $this->songs($language)->whereKey($this->sitemap()->modelKeys())
            ->whereHas('generationJobs', $this->matchingStyle($style))
            ->latest('created_at')->orderBy('id')->limit(6)->get();
    }

    private function matchingStyle(string $style): \Closure
    {
        return function ($jobs) use ($style) {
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
        };
    }
}
