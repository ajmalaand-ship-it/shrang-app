<?php

namespace App\Services\Reels;

use App\Models\Clip;
use App\Models\GenerationJob;
use App\Services\AccountWriteGuard;
use App\Services\AdminSettingsService;
use Illuminate\Support\Facades\Storage;

final class ReelScenes
{
    public const PRICES = ['story_reel' => 8, 'living_cover' => 15, 'music_video' => 20];

    public static function styles(Clip $clip, bool $admin, AdminSettingsService $settings): array
    {
        $styles = [];
        foreach (self::PRICES as $style => $_) {
            if (($admin || filter_var($settings->get($style.'_everyone', false), FILTER_VALIDATE_BOOLEAN))
                && ($style === 'living_cover' || count(LyricTiming::lines(ClipLyricTiming::lyrics($clip))) >= 4)) {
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
            ->whereIn('request_metadata->scene_style', [$style, 'music_video'])
            ->where('request_metadata->scene_cover', $cover)
            ->where('request_metadata->scene_audio', $audio)
            ->latest()->get(['id', 'request_metadata']);
        foreach ($jobs as $source) {
            $path = self::directory($clip).'/'.$source->id;
            if (self::complete($path, $style, $source->request_metadata['scene_style'] === 'music_video')) {
                return $path;
            }
        }

        return null;
    }

    public static function quote(Clip $clip, string $style, string $cover, string $audio, bool $fresh = false): array
    {
        $parts = $style === 'music_video' ? ['story_reel', 'living_cover'] : [$style];
        $saved = [];
        foreach ($parts as $part) {
            if (!$fresh && ($path = self::saved($clip, $part, $cover, $audio))) {
                $saved[$part] = $path;
            }
        }
        $missing = array_values(array_diff($parts, array_keys($saved)));
        $cost = !$missing ? 0 : self::price(count($missing) === 1 ? $missing[0] : $style);

        return ['scene_quote' => $cost, 'new_scenes' => $fresh, 'scene_cover' => $cover, 'scene_audio' => $audio,
            'scene_saved' => $saved[$style] ?? null, 'scene_parts' => $saved];
    }

    public static function choruses(array $cues, string $lyrics = ''): array
    {
        $marked = [];
        $line = 0;
        foreach (preg_split('/\R/u', $lyrics) as $text) {
            $text = trim($text);
            if (preg_match('/^\[(?:Chorus|Refrain)\b[^]]*\]$/iu', $text)) {
                $marked[] = $line;
            } elseif ($text !== '' && !preg_match('/^\[[^]]+\]$/u', $text)) {
                $line++;
            }
        }
        if ($line === count($cues) && $marked) {
            return array_values(array_map(fn ($i) => $cues[$i]['start'], array_intersect($marked, array_keys($cues))));
        }
        // Older timing caches contain only the words. Match repeated adjacent lines
        // as a unit, not every repeated word or every line inside the same chorus.
        $keys = array_map(fn ($c) => preg_replace('/[^\pL\pN]/u', '', mb_strtolower(
            implode(' ', array_column($c['words'], 'text')))), $cues);
        $pairs = [];
        for ($i = 0; $i + 1 < count($keys); $i++) {
            if ($keys[$i] !== '' && $keys[$i+1] !== '') {
                $pairs[$keys[$i].' '.$keys[$i+1]][] = $i;
            }
        }
        $best = [];
        foreach ($pairs as $indices) {
            if (count($indices) > max(1, count($best))) {
                $best = $indices;
            }
        }

        return array_map(fn ($i) => (float) $cues[$i]['start'], $best);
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

    private static function complete(string $path, string $style, bool $combined): bool
    {
        $disk = Storage::disk(config('media.private_disk'));
        foreach (($style === 'story_reel' ? [0, 1, 2] : [$combined ? 3 : 0]) as $i) {
            if (! $disk->exists("$path/$i") || ! $disk->size("$path/$i")) {
                return false;
            }
        }

        return true;
    }

    public static function prepare(GenerationJob $job, Clip $clip, string $style, string $cover, array $input, array $cues, string $dir): array
    {
        $groups = $style !== 'living_cover' ? self::split($cues) : [];
        $disk = Storage::disk(config('media.private_disk'));
        $saved = $input['scene_saved'] ?? null;
        $asset = $clip->mediaAssets()->whereKey($input['scene_cover'])->where('type', 'cover_image')->where('is_primary', true)->firstOrFail();
        throw_unless(Storage::disk($asset->storage_disk)->path($asset->storage_key) === $cover
            && $job->request_metadata['scene_style'] === $style
            && (int) $job->credits_reserved === $input['scene_quote'], \RuntimeException::class, 'invalid_quote');
        $parts = $style === 'music_video' ? ['story_reel', 'living_cover'] : [$style];
        $savedParts = $input['scene_parts'] ?? ($saved ? [$style => $saved] : []);
        $paths = [];
        $focus = $loopFocus = null;
        $generator = app(SceneGenerator::class);
        $artLanguage = \App\Services\ArtworkDirection::enabled($clip->user) ? $clip->language : null;
        $artist = $artLanguage && $asset->generation_job_id
            ? $clip->generationJobs()->where('user_id',$clip->user_id)->find($asset->generation_job_id)?->retry_request['input']['visual_direction'] ?? ''
            : '';
        $record = static function (array $values) use ($job): void {
            throw_unless(AccountWriteGuard::generationOutput($job->id, function () use ($job, $values) {
                $job->refresh()->update(['request_metadata' => [...$job->request_metadata, ...$values]]);
            }), \RuntimeException::class, 'inactive');
        };
        // A repaired starting image belongs only to these private reel parts.
        foreach ($savedParts as $kind => $folder) {
            if ($folder && in_array($kind, $parts, true) && $folder === self::saved($clip, $kind, $asset->id, $input['scene_audio'])
                && $disk->exists("$folder/start")) {
                $cover = $disk->path("$folder/start");
                break;
            }
        }
        if ($cover === Storage::disk($asset->storage_disk)->path($asset->storage_key)
            && ($asset->metadata['source'] ?? '') === 'ai_generated' && ($asset->metadata['picture_check'] ?? '') !== 'good'
            && array_filter($parts, fn ($kind) => empty($savedParts[$kind]))) {
            throw_unless($input['scene_quote'] > 0 && (int) $job->attempts === 1, \RuntimeException::class, 'duplicate_attempt');
            $original = file_get_contents($cover);
            $fixed = $generator->paint($record, $cover, 'Repaint this square cover retaining its identity, setting and palette. No lettering.', $artist, 'start', $original);
            $bytes = base64_decode($fixed['image_data'], true);
            if ($bytes !== $original) {
                $cover = $dir.'/checked-cover.png';
                throw_unless($bytes && @getimagesizefromstring($bytes) && file_put_contents($cover, $bytes), \RuntimeException::class, 'invalid_image');
            }
        }
        foreach ($parts as $part) {
            $story = $part === 'story_reel';
            $path = $savedParts[$part] ?? null;
            if ($path) {
                throw_unless($path === self::saved($clip, $part, $asset->id, $input['scene_audio']),
                    \RuntimeException::class, 'missing_saved_files');
                $metadata = $clip->generationJobs()->findOrFail(basename($path))->request_metadata;
                $indices = $story ? [0, 1, 2] : [($metadata['scene_style'] === 'music_video' ? 3 : 0)];
                foreach ($indices as $index) {
                    $paths[] = $disk->path("$path/$index");
                }
            } else {
                throw_unless($input['scene_quote'] > 0 && (int) $job->attempts === 1, \RuntimeException::class, 'duplicate_attempt');
                array_push($paths, ...$generator->make($record, $cover, $story ? $groups : [], $dir, $artLanguage, $artist));
                $metadata = $job->request_metadata;
            }
            if ($story) {
                $focus = $metadata['scene_focus'] ?? null;
            } else {
                $loopFocus = $metadata['loop_focus'] ?? null;
            }
        }
        $choruses = [];
        if ($style === 'music_video') {
            $audio = $clip->mediaAssets()->findOrFail($input['scene_audio']);
            $metadata = $clip->generationJobs()->find($audio->generation_job_id)?->request_metadata ?? [];
            $last = collect($metadata['song_outbound_attempts'] ?? [])->last();
            $choruses = self::choruses($cues, $last['lyrics'] ?? ClipLyricTiming::lyrics($clip));
        }

        return ['cover' => $cover, 'files' => $paths, 'focus' => $focus, 'starts' => array_column($groups, 'start'),
            'loop_focus' => $loopFocus, 'choruses' => $choruses];
    }

    public static function publish(GenerationJob $job, Clip $clip, array $input, array $paths, ?string $cover = null): void
    {
        if ($input['scene_saved'] || !$input['scene_quote']) {
            return;
        }
        $disk = Storage::disk(config('media.private_disk'));
        $dir = self::directory($clip).'/'.$job->id;
        if ($cover && in_array(basename($cover), ['start', 'checked-cover.png'], true)) {
            throw_unless($disk->put("$dir/start", file_get_contents($cover), 'private'), \RuntimeException::class, 'storage_failed');
        }
        foreach ($paths as $i => $file) {
            if (isset($input['scene_parts'][$i === 3 ? 'living_cover' : 'story_reel'])) {
                continue;
            }
            throw_unless($disk->put("$dir/$i", file_get_contents($file), 'private')
                && $disk->size("$dir/$i") === filesize($file), \RuntimeException::class, 'storage_failed');
        }
        $job->refresh()->update(['request_metadata' => [...$job->request_metadata,
            'scene_cover' => $input['scene_cover'], 'scene_audio' => $input['scene_audio']]]);
    }
}
