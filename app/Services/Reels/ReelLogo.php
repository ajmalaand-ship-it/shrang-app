<?php

namespace App\Services\Reels;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

final class ReelLogo
{
    public static function key(string $owner): string
    {
        return 'reel-logos/'.hash('sha256', $owner).'.png';
    }

    public static function read(string $owner): ?string
    {
        $disk = Storage::disk(config('media.private_disk'));
        $key = self::key($owner);

        return $disk->exists($key) ? $disk->get($key) : null;
    }

    public static function normalize(UploadedFile $file): string
    {
        $info = @getimagesize($file->getPathname());
        $format = match ($info[2] ?? null) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => 'jpeg',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };
        if (! $format || $info[0] * $info[1] > 40000000) {
            throw ValidationException::withMessages(['logo' => __('reel_photo.logo_help')]);
        }

        // Decode only the verified image format and first frame. Never keep the uploaded bytes.
        $process = new Process(['/usr/bin/magick', '-limit', 'thread', '2', '-limit', 'memory', '128MiB',
            '-limit', 'disk', '256MiB', $format.':'.$file->getPathname().'[0]', '-auto-orient',
            '-strip', '-thumbnail', '216x72', 'PNG32:-']);
        $process->setTimeout(12);
        $process->run();
        if (! $process->isSuccessful() || ! $process->getOutput()) {
            throw ValidationException::withMessages(['logo' => __('reel_photo.logo_help')]);
        }

        return $process->getOutput();
    }

    public static function replace(string $owner, ?string $png): void
    {
        $disk = Storage::disk(config('media.private_disk'));
        $key = self::key($owner);
        if ($png === null) {
            if ($disk->exists($key) && ! $disk->delete($key)) {
                throw new \RuntimeException('Logo deletion failed.');
            }
            return;
        }

        $temporary = $key.'.'.bin2hex(random_bytes(12));
        try {
            if (! $disk->put($temporary, $png, 'private') || ! $disk->move($temporary, $key)) {
                throw new \RuntimeException('Logo storage failed.');
            }
        } finally {
            if ($disk->exists($temporary)) {
                $disk->delete($temporary);
            }
        }
    }
}
