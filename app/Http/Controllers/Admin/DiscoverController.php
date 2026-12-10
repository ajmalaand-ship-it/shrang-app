<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Clip;
use App\Models\ClipFeature;
use App\Models\User;
use App\Services\AccountWriteGuard;
use App\Services\DiscoverService;
use App\Services\HomepageContent;
use App\Services\LanguageService;
use App\Services\ShowcasePublication;
use App\Services\ShowcaseSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class DiscoverController extends Controller
{
    public function index(Request $request, DiscoverService $discover, HomepageContent $homepage, LanguageService $languages, ShowcaseSearch $search)
    {
        $labels = array_map(fn ($language) => $language['english'], $languages->generationLanguages());
        $scopes = [HomepageContent::ENGLISH => $labels[HomepageContent::ENGLISH]] + $labels;
        $filters = $request->validate([
            'tab' => ['nullable', Rule::in(['discover', 'homepage'])],
            'homepage' => ['nullable', Rule::in(array_keys($scopes))],
            'source' => ['nullable', Rule::in(['shrang', 'users'])],
            'language' => ['nullable', Rule::in(array_keys($languages->generationLanguages()))],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $tab = $filters['tab'] ?? ($request->has('homepage') ? 'homepage' : 'discover');
        $scope = $filters['homepage'] ?? HomepageContent::ENGLISH;
        $source = $filters['source'] ?? 'shrang';
        $picker = Clip::query()->showcaseSongs();
        if ($tab === 'homepage') {
            $picker->whereIn('clips.id', $homepage->eligible($scope, includePrivate: true)->select('clips.id'));
        }

        $picker->when($filters['language'] ?? null, fn (Builder $query, string $language) =>
            $query->whereIn('clips.language', $language === 'fa_af' ? ['fa_af', 'fa'] : [$language]));
        if (isset($filters['search'])) {
            $search->apply($picker, $filters['search']);
        }

        $bySource = fn (string $type) => (clone $picker)->whereHas('user', fn (Builder $user) =>
            $type === 'shrang'
                ? $user->whereIn('role', User::SHOWCASE_TEAM_ROLES)
                : $user->whereNotIn('role', User::SHOWCASE_TEAM_ROLES));
        $counts = ['shrang' => $bySource('shrang')->count(), 'users' => $bySource('users')->count()];
        $available = $bySource($source)->with(['user:id,name,role', 'feature', 'mediaAssets' => fn ($assets) =>
            $assets->whereIn('type', ['cover_image', 'reel_video', 'song_audio'])
                ->where('is_primary', true)->where('is_temp', false)->where('lifecycle_status', 'ready')])
            ->latest('clips.created_at')->orderBy('clips.id')->paginate(18)->withQueryString();
        $featured = $tab === 'discover' ? $discover->showcasePlacements()->with('clip')->get() : collect();

        $selection = $homepage->selection($scope);
        $slots = $tab === 'homepage' ? $homepage->songs($homepage->eligible($scope))
            ->whereKey(array_values(array_filter([$selection['hero'], ...$selection['songs']])))->get()->keyBy('id') : collect();
        $heroUnavailable = $tab === 'homepage' && $selection['hero'] !== null
            && ! $homepage->withReel($homepage->eligible($scope))->whereKey($selection['hero'])->exists();

        return view('pages.admin.discover.index', compact(
            'available', 'counts', 'featured', 'scope', 'scopes', 'selection', 'slots', 'heroUnavailable', 'source', 'tab', 'filters'
        ));
    }

    public function saveHomepage(Request $request, HomepageContent $homepage)
    {
        $data = $request->validate([
            'scope' => ['required', Rule::in(LanguageService::GENERATION)],
            'hero' => ['nullable', 'uuid'],
            'songs' => ['nullable', 'array', 'list', 'max:'.HomepageContent::EXAMPLE_LIMIT],
            'songs.*' => ['nullable', 'uuid', 'distinct'],
            'publish' => ['nullable', 'uuid'],
        ]);
        $scope = $data['scope'];
        $hero = $data['hero'] ?? null;
        $songs = $data['songs'] ?? [];
        $lastFilled = array_key_last(array_filter($songs));
        $songs = $lastFilled === null ? [] : array_slice($songs, 0, $lastFilled + 1);
        $ids = array_values(array_filter($songs));
        $eligible = $homepage->songs($homepage->eligible($scope, includePrivate: true));
        if ($hero !== null && $hero !== $homepage->selection($scope)['hero']
            && ! $homepage->withReel(clone $eligible)->whereKey($hero)->exists()) {
            throw ValidationException::withMessages(['hero' => __('ui.home.invalid_hero')]);
        }
        if ((clone $eligible)->whereKey($ids)->count() !== count($ids)) {
            throw ValidationException::withMessages(['songs' => __('ui.home.invalid_songs')]);
        }
        $publishIds = array_key_exists('publish', $data) ? array_filter([$data['publish']]) : null;
        $homepage->save($scope, $hero, $songs, (string) $request->user()->id, $publishIds);

        return $this->saved($request, ['tab' => 'homepage', 'homepage' => $scope]);
    }

    public function feature(Request $request, Clip $clip, ShowcasePublication $publication)
    {
        try {
            $publication->place(function ($publish) use ($request, $clip): void {
                AccountWriteGuard::lock((string) $clip->user_id);
                $song = Clip::query()->showcaseSongs()->whereKey($clip->id)->lockForUpdate()->first();
                if ($song === null) {
                    throw ValidationException::withMessages(['song' => __('showcase.unavailable')]);
                }

                $publish($song);
                $song->feature()->firstOrCreate([], [
                    'featured_by' => $request->user()->id,
                    'featured_at' => now(),
                    'sort_order' => (int) ClipFeature::max('sort_order') + 1,
                ]);
            });
        } catch (ValidationException $error) {
            if ($request->expectsJson()) {
                throw $error;
            }

            return back()->with('error', $error->validator->errors()->first());
        }

        return $this->saved($request);
    }

    public function unfeature(Request $request, Clip $clip, ShowcasePublication $publication)
    {
        $publication->place(fn () => $clip->feature()->delete());

        return $this->saved($request);
    }

    public function reorder(Request $request, DiscoverService $discover)
    {
        $data = $request->validate([
            'order' => ['required', 'array', 'list'],
            'order.*' => ['required', 'uuid', 'distinct'],
        ]);

        DB::transaction(function () use ($data, $discover): void {
            $features = $discover->showcasePlacements()->reorder()->orderBy('id')
                ->lockForUpdate()->get()->keyBy('clip_id');
            if ($features->count() !== count($data['order']) || array_diff($data['order'], $features->keys()->all()) !== []) {
                throw ValidationException::withMessages(['order' => __('showcase.order_changed')]);
            }
            foreach ($data['order'] as $position => $id) {
                $features[$id]->update(['sort_order' => $position]);
            }
        }, 3);

        return $this->saved($request);
    }

    public function pin(Clip $clip)
    {
        $feature = ClipFeature::where('clip_id', $clip->id)->firstOrFail();
        $feature->update(['is_pinned' => ! $feature->is_pinned]);

        return back()->with('success', __('showcase.saved'));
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
