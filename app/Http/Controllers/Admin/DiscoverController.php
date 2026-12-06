<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\Clip;
use App\Models\ClipFeature;
use App\Services\DiscoverService;
use App\Services\HomepageContent;
use App\Services\LanguageService;
use App\Services\LegalSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class DiscoverController extends Controller
{
    public function __construct(private readonly DiscoverService $discoverService) {}
    public function index(Request $request, HomepageContent $homepage, LanguageService $languages)
    {
        $featured  = $this->discoverService->getFeaturedForAdmin();
        $available = $this->discoverService->getPublicClipsForAdmin($request->get('search', ''));
        $scopes = [HomepageContent::WORLD => __('ui.home.world_page')] + array_map(fn ($language) => $language['english'], $languages->generationLanguages());
        $scope = $request->query('homepage', HomepageContent::WORLD);
        if (! is_string($scope) || ! isset($scopes[$scope])) {
            $scope = HomepageContent::WORLD;
        }
        $selection = $homepage->selection($scope);
        $clipSearch = $request->query('homepage_search');
        $eligible = $homepage->eligible($scope);
        $matches = fn ($query) => $query->when(is_string($clipSearch) && $clipSearch !== '',
            fn ($query) => $query->where('title', 'like', '%'.mb_substr($clipSearch, 0, 100).'%'));
        $heroQuery = $homepage->withReel(clone $eligible);
        $heroes = (clone $heroQuery)->whereKey($selection['hero'] ? [$selection['hero']] : [])->get()
            ->concat($matches($heroQuery)->latest()->limit(80)->get())->unique('id');
        $songQuery = $homepage->songs($eligible);
        $songs = (clone $songQuery)->whereKey($selection['songs'])->get()
            ->concat($matches($songQuery)->latest()->limit(80)->get())->unique('id');

        return view('pages.admin.discover.index', compact('featured', 'available', 'scope', 'scopes', 'selection', 'heroes', 'songs'));
    }

    public function saveHomepage(Request $request, HomepageContent $homepage)
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in([HomepageContent::WORLD, ...LanguageService::GENERATION])],
            'hero' => ['nullable', 'uuid'],
            'songs' => ['nullable', 'array', 'max:'.HomepageContent::EXAMPLE_LIMIT],
            'songs.*' => ['nullable', 'uuid'],
        ]);
        $scope = $data['scope'];
        $hero = $data['hero'] ?? null;
        $songs = array_values(array_filter($data['songs'] ?? []));
        $eligible = $homepage->eligible($scope);
        if ($hero !== null && ! $homepage->withReel(clone $eligible)->whereKey($hero)->exists()) {
            throw ValidationException::withMessages(['hero' => __('ui.home.invalid_hero')]);
        }
        if ($homepage->songs($eligible)->whereKey($songs)->count() !== count($songs)) {
            throw ValidationException::withMessages(['songs' => __('ui.home.invalid_songs')]);
        }
        $homepage->save($scope, $hero, $songs, (string) $request->user()->id);

        return redirect()->route('admin.discover.index', ['homepage' => $scope])
            ->with('success', __('ui.home.featured_saved'));
    }
    public function feature(Clip $clip, LegalSettings $legal)
    {
        return DB::transaction(function () use ($clip, $legal) {
            $clip = Clip::whereKey($clip->id)->lockForUpdate()->firstOrFail();
            if (! $legal->canFeature($clip)) {
                return back()->with('error', __('legal.no_permission'));
            }

            return $this->addToDiscover($clip);
        }, 3);
    }

    private function addToDiscover(Clip $clip)
    {
        if ($clip->filesUnavailable() || $clip->visibility !== 'public' || $clip->status !== 'ready' || $clip->moderation_status !== 'active') {
            return back()->with('error', 'Only public ready clips can be featured.');
        }
        ClipFeature::firstOrCreate(['clip_id' => $clip->id], [
            'id' => Str::uuid(), 'featured_by' => auth()->id(),
            'is_pinned' => false, 'is_blocked' => false, 'featured_at' => now(),
        ]);
        return back()->with('success', 'Clip added to Discover.');
    }
    public function unfeature(Clip $clip)
    {
        ClipFeature::where('clip_id', $clip->id)->delete();
        app(\App\Services\FileRetention::class)->syncExemptions();
        return back()->with('success', 'Clip removed from Discover.');
    }
    public function pin(Clip $clip)
    {
        $f = ClipFeature::where('clip_id', $clip->id)->firstOrFail();
        $f->update(['is_pinned' => !$f->is_pinned]);
        return back()->with('success', $f->is_pinned ? 'Pinned.' : 'Unpinned.');
    }
    public function block(Clip $clip)
    {
        $f = ClipFeature::where('clip_id', $clip->id)->firstOrFail();
        $f->update(['is_blocked' => !$f->is_blocked]);
        return back()->with('success', $f->is_blocked ? 'Blocked.' : 'Unblocked.');
    }
}
