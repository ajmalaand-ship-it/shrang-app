<?php

namespace App\Services\Reels;

use App\Models\Clip;
use App\Models\GenerationJob;
use App\Services\AccountWriteGuard;
use App\Services\AdminSettingsService;
use Illuminate\Support\Facades\Storage;

final class ReelScenes
{
    public const PRICES = ['story_reel' => 8, 'living_cover' => 15];

    public static function styles(Clip $clip, bool $admin, AdminSettingsService $settings): array
    {
        $styles = [];
        foreach (self::PRICES as $style => $_) {
            if (($admin || filter_var($settings->get($style.'_everyone', false), FILTER_VALIDATE_BOOLEAN))
                && ($style !== 'story_reel' || count(LyricTiming::lines(ClipLyricTiming::lyrics($clip))) >= 4)) {
                $styles[$style] = __('scenes.'.$style);
            }
        }

        return $styles;
    }

    public static function price(string $style): int
    {
        return max(1, (int) app(AdminSettingsService::class)->get($style.'_price', self::PRICES[$style]));
    }

    public static function directory(Clip $clip): string
    {
        return 'reel-scenes/'.$clip->getKey();
    }

    public static function saved(Clip $clip, string $style, string $cover, string $audio): ?string
    {
        $jobs = $clip->generationJobs()->where('status', 'done')
            ->where('request_metadata->scene_style', $style)
            ->where('request_metadata->scene_cover', $cover)
            ->where('request_metadata->scene_audio', $audio)
            ->latest()->pluck('id');
        foreach ($jobs as $id) {
            $path = self::directory($clip).'/'.$id;
            if (self::complete($path, $style)) {
                return $path;
            }
        }

        return null;
    }

    public static function split(array $cues): array
    {
        $count = count($cues);
        throw_if($count < 4, \RuntimeException::class, 'missing_timing');
        $groups = [];
        for ($i = 0; $i < 4; $i++) {
            $first = intdiv($i * $count, 4);
            $part = array_slice($cues, $first, intdiv(($i + 1) * $count, 4) - $first);
            $groups[] = [
                'start' => $i ? (float) $part[0]['start'] : 0,
                'lines' => array_map(fn ($cue) => implode(' ', array_column($cue['words'], 'text')), $part),
            ];
        }

        for ($i = 1; $i < 4; $i++) {
            throw_if($groups[$i]['start'] - $groups[$i - 1]['start'] < .1, \RuntimeException::class, 'missing_timing');
        }

        return $groups;
    }

    private static function complete(string $path, string $style): bool
    {
        $disk = Storage::disk(config('media.private_disk'));
        foreach (range(0, $style === 'story_reel' ? 2 : 0) as $i) {
            if (! $disk->exists("$path/$i") || ! $disk->size("$path/$i")) {
                return false;
            }
        }

        return true;
    }

    public static function prepare(GenerationJob $job, Clip $clip, string $style, string $cover, array $input, array $cues, string $dir): array
    {
        $groups = $style === 'story_reel' ? self::split($cues) : [];
        $disk = Storage::disk(config('media.private_disk'));
        $saved = $input['scene_saved'] ?? null;
        $asset = $clip->mediaAssets()->whereKey($input['scene_cover'])->where('type', 'cover_image')->where('is_primary', true)->firstOrFail();
        throw_unless(Storage::disk($asset->storage_disk)->path($asset->storage_key) === $cover
            && $job->request_metadata['scene_style'] === $style
            && (int) $job->credits_reserved === $input['scene_quote'], \RuntimeException::class, 'invalid_quote');
        if ($saved) {
            throw_unless($saved === self::saved($clip, $style, $asset->id, $input['scene_audio']), \RuntimeException::class, 'missing_saved_files');
            $focus = $clip->generationJobs()->findOrFail(basename($saved))->request_metadata['scene_focus'] ?? null;
            $paths = array_map(fn ($i) => $disk->path("$saved/$i"), range(0, $groups ? 2 : 0));
        } else {
            throw_unless($input['scene_quote'] > 0 && (int) $job->attempts === 1, \RuntimeException::class, 'duplicate_attempt');
            $record = static function (array $values) use ($job): void {
                throw_unless(AccountWriteGuard::generationOutput($job->id, function () use ($job, $values) {
                    $job->refresh()->update(['request_metadata' => [...$job->request_metadata, ...$values]]);
                }), \RuntimeException::class, 'inactive');
            };
            $paths = app(SceneGenerator::class)->make($record, $cover, $groups, $dir);
            $focus = $job->request_metadata['scene_focus'] ?? null;
        }

        return ['files' => $paths, 'focus' => $focus, 'starts' => array_column($groups, 'start')];
    }

    public static function publish(GenerationJob $job, Clip $clip, array $input, array $paths): void
    {
        if ($input['scene_saved']) {
            return;
        }
        $disk = Storage::disk(config('media.private_disk'));
        $dir = self::directory($clip).'/'.$job->id;
        foreach ($paths as $i => $file) {
            throw_unless($disk->put("$dir/$i", file_get_contents($file), 'private')
                && $disk->size("$dir/$i") === filesize($file), \RuntimeException::class, 'storage_failed');
        }
        $job->refresh()->update(['request_metadata' => [...$job->request_metadata,
            'scene_cover' => $input['scene_cover'], 'scene_audio' => $input['scene_audio']]]);
    }
}
