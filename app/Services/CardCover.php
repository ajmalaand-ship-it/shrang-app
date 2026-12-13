<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\MediaAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

final class CardCover
{
    public const WIDTHS = [400, 800];

    public static function key(MediaAsset $asset, int $width): string
    {
        return "covers/{$asset->clip_id}/cards/{$asset->id}-{$width}.webp";
    }

    public static function disk(): \Illuminate\Filesystem\FilesystemAdapter
    {
        return Storage::disk(config('media.private_disk'));
    }

    public static function eligible(): \Illuminate\Database\Eloquent\Builder
    {
        return MediaAsset::query()->where('type', 'cover_image')
            ->whereIn('storage_disk', [config('media.public_disk'), config('media.private_disk')])
            ->where('lifecycle_status', 'ready')->where('is_primary', true)->where('is_temp', false)
            ->whereHas('clip', fn ($q) => $q->publiclyAvailable()->withFeaturePermission());
    }

    public static function url(MediaAsset $asset, int $width): string
    {
        return self::disk()->exists(self::key($asset, $width))
            ? route('card.cover', [$asset->id, $width]) : $asset->delivery_url;
    }

    public static function forget(MediaAsset $asset): void
    {
        if ($asset->type === 'cover_image') {
            self::disk()->delete(array_map(fn ($width) => self::key($asset, $width), self::WIDTHS));
        }
    }

    public static function forgetClip(Clip $clip): void
    {
        if ($clip->id) {
            self::disk()->deleteDirectory("covers/{$clip->id}/cards");
        }
    }

    public function build(string $id): void
    {
        $asset = self::eligible()->find($id);
        if (! $asset || ! app(DiscoverService::class)->isInShowcase($asset->clip)) {
            return;
        }
        $source = Storage::disk($asset->storage_disk);
        if (! $source->exists($asset->storage_key)) {
            return;
        }
        $bytes = $source->get($asset->storage_key);
        if (! is_string($bytes)) {
            return;
        }
        $info = @getimagesizefromstring($bytes);
        $format = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpeg', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
        if (! $format || $info[0] * $info[1] > 32000000) {
            return;
        }
        foreach (self::WIDTHS as $width) {
            $key = self::key($asset, $width);
            if (self::disk()->exists($key)) {
                continue;
            }
            // Decode outside the locks. Only a still raster frame is accepted.
            $process = new Process(['/usr/bin/magick', '-limit', 'thread', '1', $format.':-[0]',
                '-auto-orient', '-thumbnail', $width.'x>', '-strip', '-quality', '74', 'webp:-']);
            $process->setInput($bytes)->setTimeout(15)->run();
            $out = $process->getOutput();
            if (! $process->isSuccessful() || (@getimagesizefromstring($out)[2] ?? null) !== IMAGETYPE_WEBP) {
                throw new \RuntimeException('Card conversion failed');
            }
            DB::transaction(function () use ($asset, $key, $out) {
                $clip = Clip::query()->publiclyAvailable()->lockForUpdate()->find($asset->clip_id);
                $current = self::eligible()->lockForUpdate()->find($asset->id);
                if ($clip && $current && $current->storage_key === $asset->storage_key
                    && app(DiscoverService::class)->isInShowcase($clip)) {
                    self::disk()->put($key, $out);
                }
            });
        }
    }
}
