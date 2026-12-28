<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Clip;
use App\Models\ClipFeature;
use App\Services\HomepageContent;
use App\Services\HomepageSongs;
use App\Services\LanguageService;
use App\Services\ShowcasePublication;
use App\Services\ShowcaseSearch;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class DiscoverController extends Controller
{
    public function index(Request $request, HomepageContent $homepage, LanguageService $languages, ShowcaseSearch $search)
    {
        $scopes = ['en' => __('showcase.main')] + array_map(fn ($language) => $language['english'], $languages->generationLanguages());
        $filters = $request->validate([
            'homepage' => ['nullable', Rule::in(array_keys($scopes))],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $scope = $filters['homepage'] ?? HomepageContent::ENGLISH;
        $picker = $homepage->songs($homepage->eligible($scope));
        $catalog = new HomepageSongs(clone $picker);
        $picker->whereKey($catalog->ids())->latest('created_at')->orderBy('id');
        if ($request->expectsJson() && isset($filters['search'])) {
            $search->apply($picker, $filters['search']);

            return response()->json(['ids' => $picker->pluck('id')]);
        }
        $songs = $picker->with(['user', 'mediaAssets' => fn ($asset) => $asset->where('type', 'song_audio')
            ->where('is_primary', true)->where('is_temp', false)->where('lifecycle_status', 'ready')])
            ->get();
        $current = $catalog->resolve($homepage->selection($scope)['songs']);

        $world = $homepage->worldEditor();

        return view('pages.admin.discover.index', compact('world', 'scopes', 'scope', 'songs', 'current'));
    }

    public function saveHomepage(Request $request, HomepageContent $homepage)
    {
        if ($request->input('scope') === HomepageContent::WORLD) {
            $codes = implode(',', HomepageContent::ORDER);
            $data = $request->validate([
                'songs' => ['required', 'array:'.$codes, 'required_array_keys:'.$codes],
                'songs.*' => ['nullable', 'uuid', 'distinct'],
            ]);
            $homepage->save(HomepageContent::WORLD, null, $data['songs'], (string) $request->user()->id);

            return $this->saved($request);
        }

        $data = $request->validate([
            'scope' => ['required', Rule::in(LanguageService::GENERATION)],
            'songs' => ['present', 'array', 'list', 'max:'.HomepageContent::EXAMPLE_LIMIT],
            'songs.*' => ['required', 'uuid', 'distinct'],
            'publish' => ['prohibited'],
            'hero' => ['nullable', 'uuid'],
        ]);
        $scope = $data['scope'];
        $previous = $homepage->selection($scope);
        $hero = $data['hero'] ?? $previous['hero'];
        if (! isset($data['hero']) && $hero) {
            $removed = in_array($hero, $previous['songs'], true) && ! in_array($hero, $data['songs'], true);
            if ($removed || ! $homepage->withReel($homepage->songs($homepage->eligible($scope)))->whereKey($hero)->exists()) {
                $hero = null;
            }
        }
        $homepage->save($scope, $hero, $data['songs'], (string) $request->user()->id);

        if ($request->expectsJson()) {
            return response()->json(['current' => $data['songs']]);
        }

        return $this->saved($request, ['homepage' => $scope]);
    }

    public function unfeature(Request $request, Clip $clip, ShowcasePublication $publication)
    {
        $publication->place(fn () => $clip->feature()->delete());

        return $this->saved($request);
    }

    public function block(Clip $clip, ShowcasePublication $publication)
    {
        $publication->place(function () use ($clip): void {
            $feature = ClipFeature::where('clip_id', $clip->id)->firstOrFail();
            $feature->update(['is_blocked' => ! $feature->is_blocked]);
        });

        return back()->with('success', __('showcase.saved'));
    }

    private function saved(Request $request, array $parameters = [])
    {
        return $request->expectsJson()
            ? response()->json(['message' => __('showcase.saved')])
            : ($parameters === [] ? back() : redirect()->route('admin.discover.index', $parameters))
                ->with('success', __('showcase.saved'));
    }
}
