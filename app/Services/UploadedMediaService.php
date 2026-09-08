<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\MediaAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class UploadedMediaService
{
    public function __construct(private readonly MediaStorageService $storage) {}

    public function videoMetadata(UploadedFile $file): array
    {
        $probe = new Process(['/usr/bin/ffprobe', '-v', 'error', '-select_streams', 'v:0',
            '-show_entries', 'stream=width,height:format=duration', '-of', 'json', $file->getPathname()]);
        $probe->setTimeout(15);
        $probe->run();
        $data = $probe->isSuccessful() ? json_decode($probe->getOutput(), true) : null;

        return ['width' => (int) ($data['streams'][0]['width'] ?? 0),
            'height' => (int) ($data['streams'][0]['height'] ?? 0),
            'duration_seconds' => (float) ($data['format']['duration'] ?? 0)];
    }

    public function store(Clip $clip, UploadedFile $file, string $type): void
    {
        // Shared production Redis lock bounds duplicate expensive work across requests.
        // The transaction's row lock remains the authority for final primary-asset consistency.
        $lock = Cache::lock('media-upload:user:'.$clip->user_id, 120);
        if (! $lock->get()) {
            throw ValidationException::withMessages([
                $type === 'cover_image' ? 'cover_file' : 'video_file' => 'An upload is already in progress. Please try again shortly.',
            ]);
        }
        try {
            $this->storeValidated($clip, $file, $type);
        } finally {
            $lock->release();
        }
    }

    private function storeValidated(Clip $clip, UploadedFile $file, string $type): void
    {
        $cover = $type === 'cover_image';
        $field = $cover ? 'cover_file' : 'video_file';
        $mime = $file->getMimeType();
        $extensions = $cover ? ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp']
            : ['video/mp4' => 'mp4', 'video/quicktime' => 'mov', 'video/webm' => 'webm'];
        if (! isset($extensions[$mime])) {
            throw ValidationException::withMessages([$field => 'Media upload failed validation.']);
        }
        // Inspect PHP's request-scoped upload before anything reaches managed media storage.
        if ($cover) {
            $size = @getimagesize($file->getPathname());
            $metadata = ['width' => (int) ($size[0] ?? 0), 'height' => (int) ($size[1] ?? 0)];
            // Bound decoded-image memory to about 153 MiB RGBA within the 256 MiB web budget.
            if (($size['mime'] ?? null) !== $mime || $metadata['width'] * $metadata['height'] > 40_000_000) {
                throw ValidationException::withMessages([$field => 'Media upload failed validation.']);
            }
        } else {
            $metadata = $this->videoMetadata($file);
        }
        if ($metadata['width'] <= 0 || $metadata['height'] <= 0
            || (! $cover && $metadata['duration_seconds'] <= 0)) {
            throw ValidationException::withMessages([$field => 'Media upload failed validation.']);
        }
        if (! $cover) {
            $metadata['duration_seconds'] = (int) round($metadata['duration_seconds']);
        }

        $key = ($cover ? 'covers/' : 'uploaded-videos/').$clip->id.'-'.Str::random(24).'.'.$extensions[$mime];
        $disk = null;
        try {
            DB::transaction(function () use ($clip, $file, $type, $cover, $key, $mime, $metadata, &$disk): void {
                // Serialize competing uploads and resolve current visibility after acquiring the lock.
                AccountWriteGuard::lock((string) $clip->user_id);
                $current = Clip::query()->lockForUpdate()->findOrFail($clip->id);
                $disk = $this->storage->diskForVisibility($current->visibility);
                if (! Storage::disk($disk)->putFileAs(dirname($key), $file, basename($key))) {
                    throw new RuntimeException('Media upload storage failed.');
                }
                $attributes = $this->storage->canonicalAssetAttributes($current, $key);
                MediaAsset::where('clip_id', $current->id)->where('type', $type)
                    ->update(['is_primary' => false, 'lifecycle_status' => 'retired']);
                MediaAsset::create([
                    'clip_id' => $current->id, 'user_id' => $current->user_id, 'type' => $type,
                    ...$attributes, ...$metadata, 'mime_type' => $mime,
                    'is_primary' => true, 'is_temp' => false,
                    'metadata' => ['source' => 'upload'],
                ]);
                if ($cover) {
                    $current->update(['cover_image_key' => $key]);
                }
            });
        } catch (Throwable $error) {
            if ($disk !== null) {
                try {
                    if (Storage::disk($disk)->exists($key) && ! Storage::disk($disk)->delete($key)) {
                        Log::error('Upload cleanup requires review', ['clip_id' => $clip->id, 'failure_code' => 'upload_cleanup_failed']);
                    }
                } catch (Throwable) {
                    Log::error('Upload cleanup requires review', ['clip_id' => $clip->id, 'failure_code' => 'upload_cleanup_failed']);
                }
            }
            throw $error;
        }
    }
}
