<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\MediaAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

final class CardCover
{
    public const WIDTHS = [480, 960];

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
            ->whereIn('lifecycle_status', ['ready', 'retired'])->where('is_temp', false)
            ->whereHas('clip', fn ($q) => $q->whereNull('file_expiry_started_at')->whereNull('files_expired_at'));
    }

    public static function url(MediaAsset $asset, int $width): string
    {
        return self::disk()->exists(self::key($asset, $width))
            ? route('card.cover', [$asset->id, $width, 'v' => self::version($asset)]) : $asset->delivery_url;
    }

    public static function version(MediaAsset $asset): string
    {
        return substr(hash('sha256', 'revalidate-v1|'.$asset->storage_key.'|'.$asset->checksum_sha256), 0, 16);
    }

    public static function response(\Illuminate\Http\Request $request, string $key, bool $public): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $response = response()->file(self::disk()->path($key), [
            'Content-Type' => 'image/webp',
            'X-Content-Type-Options' => 'nosniff',
            // Recheck visibility before reuse, even in a browser that saw the public version.
            'CDN-Cache-Control' => 'no-store',
            'Surrogate-Control' => 'no-store',
            'Cache-Control' => $public ? 'public, max-age=31536000, s-maxage=0, no-cache, must-revalidate'
                : 'private, no-cache, must-revalidate',
        ]);
        if (! $public) {
            $response->setPrivate();
            $response->headers->set('X-Robots-Tag', 'noindex');
            $response->headers->set('Referrer-Policy', 'no-referrer');
        }
        $response->setAutoEtag();
        $response->isNotModified($request);

        return $response;
    }

    public static function forget(MediaAsset $asset): void
    {
        if ($asset->type === 'cover_image') {
            self::disk()->delete(array_map(fn ($width) => self::key($asset, $width), [...self::WIDTHS, 400, 800]));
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
        if (! $asset) {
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
            $limit = $width === 480 ? 85000 : 215000;
            foreach ([80, 70, 58, 42, 25] as $quality) {
                $process = new Process(['/usr/bin/magick', '-limit', 'thread', '1', $format.':-[0]',
                    '-auto-orient', '-thumbnail', $width.'x>', '-strip', '-quality', (string) $quality, 'webp:-']);
                $process->setInput($bytes)->setTimeout(15)->run();
                $out = $process->getOutput();
                if (! $process->isSuccessful() || (@getimagesizefromstring($out)[2] ?? null) !== IMAGETYPE_WEBP) {
                    throw new \RuntimeException('Card conversion failed');
                }
                if (strlen($out) <= $limit) {
                    break;
                }
            }
            if (strlen($out) > $limit) {
                throw new \RuntimeException('Card exceeds size limit');
            }
            DB::transaction(function () use ($asset, $key, $out) {
                // Serialize the final write with the account deletion manifest and clip cleanup.
                AccountWriteGuard::lock((string) $asset->user_id);
                $clip = Clip::query()->lockForUpdate()->find($asset->clip_id);
                $current = self::eligible()->lockForUpdate()->find($asset->id);
                if ($clip && $current && self::version($current) === self::version($asset)) {
                    self::disk()->put($key, $out);
                }
            });
        }
    }
}
