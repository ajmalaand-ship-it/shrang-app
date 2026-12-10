<?php

namespace App\Services\Reels;

use App\Models\Clip;
use App\Services\DiscoverService;
use App\Services\HomepageContent;
use App\Services\LanguageService;
use Illuminate\Database\Eloquent\Builder;

final class ShowcaseReelRefresh
{
    public function clips(): Builder
    {
        $home = app(HomepageContent::class);
        $ids = app(DiscoverService::class)->showcasePlacements()->pluck('clip_id')->all();
        foreach (LanguageService::GENERATION as $scope) {
            $selection = $home->selection($scope);
            $page = $home->forPage($scope);
            $ids = [...$ids, $selection['hero'], ...$selection['songs'], $page['heroClip']?->id, ...$page['featured']->modelKeys()];
        }

        return $home->eligible(HomepageContent::ENGLISH)->whereHas('user', fn (Builder $query) => $query->where('role', 'admin'))
            ->whereKey(array_values(array_unique(array_filter($ids))));
    }
}
