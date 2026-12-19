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
        $songs = $this->songs()->where('lyrics_public', true)->whereNotNull('lyrics_input')
            ->latest('updated_at')->orderBy('id')
            ->get(['id', 'user_id', 'slug', 'title', 'language', 'lyrics_public', 'lyrics_input', 'updated_at']);

        return $this->indexable($songs->filter(fn (Clip $song) => filled($song->lyrics_input)));
    }

    public function canIndex(Clip $clip): bool
    {
        return $this->indexable(new Collection([$clip]))->isNotEmpty();
    }

    private function indexable(Collection $songs): Collection
    {
        $songs->loadMissing('user');
        $enabled = array_column(app(LanguageService::class)->interfaceLocales(), 'song_default');
        $showcase = [];

        return $songs->filter(function (Clip $clip) use (&$showcase, $enabled) {
            if (! $clip->lyrics_public) {
                return false;
            }
            if (! ReportAccounts::internal($clip->user)) {
                return true;
            }

            // Resolve the actual homepage cards and hero once per language, including automatic picks.
            $scope = $clip->language === 'fa' ? 'fa_af' : $clip->language;
            if (! in_array($scope, $enabled, true)) {
                return false;
            }
            if (! isset($showcase[$scope])) {
                $page = $this->home->forPage($scope);
                $showcase[$scope] = [...$page['featured']->modelKeys(), $page['heroClip']?->id];
            }

            return in_array($clip->id, $showcase[$scope], true);
        });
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
