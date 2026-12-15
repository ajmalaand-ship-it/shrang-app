<?php

namespace App\Services;

use App\Models\Clip;
use Illuminate\Database\Eloquent\Builder;

/** Resolve versions before applying the eight slots. Never rewrite stored clip IDs. */
final class HomepageSongs
{
    private array $representatives = [];

    private array $ordered = [];

    public function __construct(Builder $songs)
    {
        $versions = $songs->select(['id', 'user_id', 'title', 'language', 'lyrics_input'])
            ->withExists(['mediaAssets as covered' => fn ($asset) => $asset->where('type', 'cover_image')
                ->where('is_primary', true)->where('is_temp', false)->where('lifecycle_status', 'ready')])
            ->latest('created_at')->orderBy('id')->cursor();

        $byKey = $parent = $covered = [];
        foreach ($versions as $clip) {
            $id = $clip->id;
            $covered[$id] = $clip->covered;
            foreach ($this->keys($clip) as $key) {
                // A renamed copy can connect two previously separate groups.
                if (isset($byKey[$key])) {
                    $root = $this->root($parent, $byKey[$key]);
                    if ($root !== $id) {
                        $parent[$root] = $id;
                    }
                }
                $byKey[$key] = $id;
            }
        }

        // The cursor is newest first. Replace only for a better cover.
        $best = [];
        foreach ($covered as $id => $hasCover) {
            $root = $this->root($parent, $id);
            if (! isset($best[$root]) || ($hasCover && ! $covered[$best[$root]])) {
                $best[$root] = $id;
            }
            $this->representatives[$id] = $root;
        }
        foreach ($this->representatives as $id => $root) {
            $this->representatives[$id] = $best[$root];
        }
        $this->ordered = array_values(array_intersect(array_keys($covered), $best));
    }

    private function root(array &$parent, string $id): string
    {
        while (isset($parent[$id])) {
            $parent[$id] = $parent[$parent[$id]] ?? $parent[$id];
            $id = $parent[$id];
        }

        return $id;
    }

    public function ids(): array
    {
        return $this->ordered;
    }

    public function resolve(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($id) => $this->representatives[$id] ?? null, $ids))));
    }

    private function keys(Clip $clip): array
    {
        $normalize = static function (?string $value) use ($clip): string {
            $value = mb_strtolower($value ?? '');
            if (in_array($clip->language, ['ps', 'ar', 'fa', 'fa_af', 'fa_ir', 'ur'], true)) {
                $value = ShowcaseSearch::normalize($value);
            }

            return trim(preg_replace('/[\s\p{Z}\p{Cf}]+/u', ' ', $value));
        };
        $lyrics = $normalize($clip->lyrics_input);
        $title = $normalize($clip->title ?: ($lyrics === '' ? '' : $clip->display_title));

        // Some takes vary the opening spelling and repeat the closing refrain.
        // Require the entire remaining sequence of distinct lines from the same creator.
        $lines = array_values(array_filter(array_map($normalize, preg_split('/\R/u', $clip->lyrics_input ?? '')), 'strlen'));
        $body = array_slice($lines, 1);
        $distinct = array_unique($body);
        $refrain = count($distinct) >= 4 && count($distinct) < count($body)
            ? 'refrain:'.$clip->user_id.':'.hash('sha256', implode("\n", $distinct))
            : null;

        return array_filter([
            $refrain,
            $lyrics === '' ? null : 'lyrics:'.hash('sha256', $lyrics),
            $title === '' ? null : 'title:'.$clip->user_id.':'.$title,
        ]);
    }
}
