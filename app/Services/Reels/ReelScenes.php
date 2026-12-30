<?php

namespace App\Services\Reels;

use App\Models\Clip;
use App\Models\GenerationJob;
use App\Services\AccountWriteGuard;
use App\Services\AdminSettingsService;
use Illuminate\Support\Facades\Storage;

final class ReelScenes
{
    public const WIDE = 'youtube_video';
    // Ten image attempts plus checks, planning, alignment, rendering and publication.
    public const WIDE_TIMEOUT = 1200;
    public const PRICES = ['story_reel' => 8, 'living_cover' => 15, 'music_video' => 20, self::WIDE => 12];

    public static function styles(Clip $clip, bool $admin, AdminSettingsService $settings): array
    {
        $styles = [];
        foreach (self::PRICES as $style => $_) {
            if (($admin || \App\Services\StudioAccess::open() || filter_var($settings->get($style.'_everyone', false), FILTER_VALIDATE_BOOLEAN))
                && (in_array($style,['living_cover', self::WIDE],true) || ClipLyricTiming::reelLines($clip))) {
                $styles[$style] = __('scenes.'.$style);
            }
        }

        return $styles;
    }

    public const PREVIEW_PRICES = ['story_reel'=>10,self::WIDE=>18];

    public static function price(string $style, ?bool $preview=null): int
    {
        if (($preview ?? auth()->user()?->isAdmin()) && isset(self::PREVIEW_PRICES[$style])) {
            return max(1,(int)app(AdminSettingsService::class)->get('preview_'.$style.'_price',self::PREVIEW_PRICES[$style]));
        }
        return max(1, (int) app(AdminSettingsService::class)->get($style.'_price', self::PRICES[$style]));
    }

    public static function directory(Clip $clip): string
    {
        return 'reel-scenes/'.$clip->getKey();
    }

    public static function saved(Clip $clip, string $style, string $cover, string $audio): ?string
    {
        $jobs = $clip->generationJobs()->where('status', 'done')
            ->whereIn('request_metadata->scene_style', $style === self::WIDE ? [$style] : [$style, 'music_video'])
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

    public static function quote(Clip $clip, string $style, string $cover, string $audio, bool $fresh = false, ?string $origin = null): array
    {
        $parts = $style === 'music_video' ? ['story_reel', 'living_cover'] : [$style];
        $saved = [];
        foreach ($parts as $part) {
            if (!$fresh && ($path = self::saved($clip, $part, $cover, $audio))) {
                $saved[$part] = $path;
            }
        }
        $resume = self::resume($clip, $style, $cover, $audio, $origin);
        $missing = array_values(array_diff($parts, array_keys($saved)));
        if ($resume && $style === self::WIDE) {
            if (count($resume['files'] ?? []) === 5) $missing = [];
        } elseif ($resume) {
            if (isset($resume['files'][0], $resume['files'][1], $resume['files'][2])) {
                $missing = array_diff($missing, ['story_reel']);
            }
            if (isset($resume['files'][3])) $missing = array_diff($missing, ['living_cover']);
            $missing = array_values($missing);
        }
        $cost = !$missing ? 0 : self::price(count($missing) === 1 ? $missing[0] : $style);

        return [...($resume ? ['scene_resume'=>$origin] : []), 'scene_quote' => $cost, 'new_scenes' => $fresh, 'scene_cover' => $cover, 'scene_audio' => $audio,
            'scene_saved' => $saved[$style] ?? null, 'scene_parts' => $saved];
    }

    // Only the server-supplied retry origin can supply unfinished work.
    private static function resume(Clip $clip, string $style, string $cover, string $audio, ?string $origin): array
    {
        if (!$origin || !in_array($style, ['story_reel','music_video',self::WIDE], true)) return [];
        $prior = $clip->generationJobs()->where('user_id',$clip->user_id)->where('status','failed')
            ->where('request_metadata->scene_style',$style)->where('request_metadata->scene_cover',$cover)
            ->where('request_metadata->scene_audio',$audio)->find($origin);
        if (!$prior) return [];
        $disk = Storage::disk(config('media.private_disk'));
        $meta = $prior->request_metadata;
        $reuse = array_intersect_key($meta, array_flip(['scene_descriptions','scene_focus','loop_focus']));
        foreach ($meta['scene_files'] ?? [] as $slot => $size) {
            $key = self::directory($clip)."/$prior->id/$slot";
            if ($size > 0 && $disk->exists($key) && $disk->size($key) === $size) {
                $reuse['files'][$slot] = $disk->path($key);
            }
        }
        return $reuse;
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

    public static function split(array $cues, ?float $duration = null): array
    {
        $count = count($cues);
        throw_if(!$count, \RuntimeException::class, 'missing_timing');
        // Short poems still get four visual scenes. Caption cues stay untouched.
        if ($count < 4) {
            $duration ??= (float) $cues[$count - 1]['end'];
            return array_map(static fn ($i) => [
                'start' => $duration * $i / 4,
                'lines' => [implode(' ', array_column($cues[intdiv($i * $count, 4)]['words'], 'text'))],
            ], range(0, 3));
        }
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
        $indices = match ($style) {
            self::WIDE => range(0,4), 'story_reel' => [0,1,2], default => [$combined ? 3 : 0],
        };
        foreach ($indices as $i) {
            if (! $disk->exists("$path/$i") || ! $disk->size("$path/$i")) {
                return false;
            }
        }

        return true;
    }

    public static function prepare(GenerationJob $job, Clip $clip, string $style, string $cover, array $input, array $cues, string $dir, ?float $duration = null): array
    {
        $wide = $style === self::WIDE;
        if ($wide) {
            $lines = array_column(LyricTiming::lines((string)$clip->lyrics_input),'text')
                ?: array_column(ClipLyricTiming::reelLines($clip),'text') ?: [$clip->display_title];
            $groups = [];
            for ($i=0; $i<5; ++$i) {
                $first = intdiv($i*count($lines),5);
                $groups[] = ['start'=>$i*$duration/5,'lines'=>array_slice($lines,$first,max(1,intdiv(($i+1)*count($lines),5)-$first))];
            }
        } else {
            $groups = $style !== 'living_cover' ? self::split($cues, $duration) : [];
        }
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
        $record = static function (array $values) use ($job): void {
            throw_unless(AccountWriteGuard::generationOutput($job->id, function () use ($job, $values) {
                $job->refresh()->update(['request_metadata' => [...$job->request_metadata, ...$values]]);
            }), \RuntimeException::class, 'inactive');
        };
        $storyJob = $style !== 'living_cover';
        $reuse = self::resume($clip, $style, $asset->id, $input['scene_audio'], $input['scene_resume'] ?? null);
        $save = static function ($slot, string $path) use ($disk, $clip, $job): void {
            throw_unless(AccountWriteGuard::generationOutput($job->id, function () use ($slot, $path, $disk, $clip, $job) {
                $key = self::directory($clip)."/$job->id/$slot";
                $size = filesize($path);
                throw_unless($size && $disk->put($key, file_get_contents($path), 'private')
                    && $disk->size($key) === $size, \RuntimeException::class, 'storage_failed');
                $files = $job->refresh()->request_metadata['scene_files'] ?? [];
                $files[$slot] = $size;
                $job->update(['request_metadata'=>[...$job->request_metadata,'scene_files'=>$files]]);
            }), \RuntimeException::class, 'inactive');
        };
        if ($storyJob) {
            $record(['scene_cover'=>$asset->id,'scene_audio'=>$input['scene_audio']]);
            // A handled picture rejection must not block retry of a later video failure.
            $pictureRecord = static function (array $values) use ($record, $job): void {
                if (isset($values['scene_error'])) {
                    $record(['picture_responses'=>[...($job->request_metadata['picture_responses'] ?? []), $values['scene_error']]]);
                } else {
                    $record($values);
                }
            };
            if (isset($reuse['files']['start'])) {
                $cover = $reuse['files']['start'];
                $save('start',$cover);
            }
        }
        // A repaired starting image belongs only to these private reel parts.
        foreach ($savedParts as $kind => $folder) {
            if ($folder && in_array($kind, $parts, true) && $folder === self::saved($clip, $kind, $asset->id, $input['scene_audio'])
                && $disk->exists("$folder/start")) {
                $cover = $disk->path("$folder/start");
                break;
            }
        }
        if (!$wide && (!$storyJob || $input['scene_quote'] > 0)
            && $cover === Storage::disk($asset->storage_disk)->path($asset->storage_key)
            && ($asset->metadata['source'] ?? '') === 'ai_generated' && ($asset->metadata['picture_check'] ?? '') !== 'good'
            && array_filter($parts, fn ($kind) => empty($savedParts[$kind]))) {
            try {
                throw_unless($input['scene_quote'] > 0 && (int) $job->attempts === 1, \RuntimeException::class, 'duplicate_attempt');
                $original = file_get_contents($cover);
                $fixed = $generator->paint($pictureRecord ?? $record, $cover, 'Repaint this square cover retaining its identity, setting and palette. No lettering.', 'start', $original);
                $bytes = base64_decode($fixed['image_data'], true);
                if ($bytes !== $original) {
                    $cover = $dir.'/checked-cover.png';
                    throw_unless($bytes && @getimagesizefromstring($bytes) && file_put_contents($cover, $bytes), \RuntimeException::class, 'invalid_image');
                }
                if ($storyJob && $bytes !== $original) $save('start',$cover);
            } catch (\RuntimeException $e) {
                if (!$storyJob || !preg_match('/^(invalid_image|no_output|unknown_response|http_\d{3})$/D', $e->getMessage())) throw $e;
                $cover = Storage::disk($asset->storage_disk)->path($asset->storage_key);
                $record(['scene_failure'=>'start: '.$e->getMessage()]);
            }
        }
        foreach ($parts as $part) {
            $story = $wide || $part === 'story_reel';
            $path = $savedParts[$part] ?? null;
            if ($path) {
                throw_unless($path === self::saved($clip, $part, $asset->id, $input['scene_audio']),
                    \RuntimeException::class, 'missing_saved_files');
                $metadata = $clip->generationJobs()->findOrFail(basename($path))->request_metadata;
                $indices = $story ? range(0,$wide ? 4 : 2) : [($metadata['scene_style'] === 'music_video' ? 3 : 0)];
                foreach ($indices as $index) {
                    $paths[] = $disk->path("$path/$index");
                }
            } elseif (!$story && isset($reuse['files'][3])) {
                $paths[] = $reuse['files'][3];
                $save(3,$reuse['files'][3]);
                $metadata = $reuse;
                $record(['loop_focus'=>$reuse['loop_focus'] ?? null]);
            } else {
                $completeStory = $wide ? count($reuse['files'] ?? []) === 5
                    : $story && isset($reuse['files'][0],$reuse['files'][1],$reuse['files'][2]);
                throw_unless(($input['scene_quote'] > 0 || $completeStory) && (int) $job->attempts === 1, \RuntimeException::class, 'duplicate_attempt');
                $made = $generator->make($record, $cover, $story ? $groups : [], $dir, $reuse, $save, $pictureRecord ?? null);
                if (!$story && $storyJob) $save(3,$made[0]);
                array_push($paths, ...$made);
                $metadata = $job->request_metadata;
            }
            if ($story) {
                $focus = $metadata['scene_focus'] ?? null;
            } else {
                $loopFocus = $metadata['loop_focus'] ?? null;
            }
        }
        if ($wide) {
            // Exhausted Story slots contain the original cover. Never pan a portrait as a wide scene.
            $images = array_values(array_filter($paths, static function ($file) use ($cover) {
                $size = @getimagesize($file);
                return $size && abs($size[0]/$size[1]-16/9)<.04 && hash_file('sha256',$file) !== hash_file('sha256',$cover);
            }));
            $starts = array_map(fn($i)=>$duration*$i/count($images),array_keys($images));
            return ['wide'=>true,'cover'=>$cover,'files'=>$images,'starts'=>$starts];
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
        // Wide slots are already durable under their original indices, including fallbacks.
        if (($job->request_metadata['scene_style'] ?? null) === self::WIDE) return;
        if ($input['scene_saved'] || (!$input['scene_quote'] && empty($input['scene_resume']))) {
            return;
        }
        $disk = Storage::disk(config('media.private_disk'));
        $dir = self::directory($clip).'/'.$job->id;
        if ($cover && in_array(basename($cover), ['start', 'checked-cover.png'], true)) {
            throw_unless($disk->put("$dir/start", file_get_contents($cover), 'private'), \RuntimeException::class, 'storage_failed');
        }
        foreach ($paths as $i => $file) {
            if (isset($job->request_metadata['scene_files'][$i])) continue;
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
