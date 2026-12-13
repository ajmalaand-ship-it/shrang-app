<?php

namespace App\Console\Commands;

use App\Models\MediaAsset;
use App\Models\GenerationJob;
use App\Services\GenerationTemporaryStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class MediaCleanupTempCommand extends Command
{
    protected $signature = 'media:cleanup-temp {--apply : Delete eligible application-owned temp artifacts} {--age-hours= : Conservative minimum age} {--plan : Read-only candidate JSON for the root safety helper} {--reconcile : Reconcile temp metadata for keys already deleted by the root helper}';

    protected $description = 'Safely clean managed media and private runtime temp; system /tmp uses the same hourly service';

    public function handle(): int
    {
        if ($this->option('apply') && function_exists('posix_geteuid') && posix_geteuid() !== 0 && config('temporary.system_timer', false)) {
            app(GenerationTemporaryStorage::class)->cleanup();
            $this->line('mode=REQUESTED');
            $this->line('deleted=0');
            $this->line('freed_bytes=0');

            return self::SUCCESS;
        }
        $diskName = (string) config('media.temp_disk', 'media_temp');
        $disk = Storage::disk($diskName);
        if ($this->option('reconcile')) {
            $keys = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($keys) || count($keys) > 100000) {
                throw new \RuntimeException('Invalid temporary cleanup reconciliation.');
            }
            foreach ($keys as $key) {
                if (! is_string($key) || str_starts_with($key, '/') || in_array('..', explode('/', $key), true)) {
                    throw new \RuntimeException('Invalid temporary cleanup key.');
                }
                // Reconcile only absent files and existing temporary metadata.
                if (! $disk->exists($key)) {
                    MediaAsset::query()->where('storage_disk', $diskName)->where('storage_key', $key)
                        ->where('is_temp', true)->where('lifecycle_status', '!=', 'ready')->delete();
                }
            }
            $this->line('Temporary cleanup metadata reconciled.');

            return self::SUCCESS;
        }
        $hours = max(6, (int) ($this->option('age-hours') ?: config('media.temp_retention_hours', 6)));
        $cutoff = now()->subHours($hours)->timestamp;
        $eligible = [];
        foreach ((array) config('media.temp_prefixes') as $prefix) {
            foreach ($disk->allFiles($prefix) as $key) {
                if ($disk->lastModified($key) >= $cutoff) {
                    continue;
                }
                $readyReference = MediaAsset::query()->where('storage_disk', $diskName)
                    ->where('storage_key', $key)->where(fn ($query) => $query
                        ->where('lifecycle_status', 'ready')->orWhere('is_temp', false)->orWhereNull('is_temp'))->exists();
                // A running job can close a file while FFmpeg/provider work is
                // in progress. Keep its artifacts even between open handles.
                preg_match_all('/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}/i', $key, $ids);
                $activeReference = $ids[0] !== [] && GenerationJob::query()->whereIn('id', $ids[0])
                    ->whereIn('status', ['pending', 'running'])->exists();
                if (! $readyReference && ! $activeReference) {
                    $eligible[] = $key;
                }
            }
        }
        if ($this->option('plan')) {
            $this->line(json_encode(['root' => rtrim($disk->path(''), '/'), 'keys' => array_values(array_unique($eligible)),
                'hours' => $hours, 'runtime_root' => app(GenerationTemporaryStorage::class)->root()], JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }
        // One safety helper for application/runtime and the root-owned /tmp
        // pass: lsof snapshot, fuser recheck, leases and no-follow unlink.
        $media = $this->clean($disk->path(''), $hours, array_values(array_unique($eligible)));
        $runtimeRoot = app(GenerationTemporaryStorage::class)->root();
        $runtime = is_dir($runtimeRoot) ? $this->clean($runtimeRoot, 6) : ['eligible' => 0, 'deleted' => 0, 'freed_bytes' => 0];
        foreach ($media['deleted_keys'] ?? [] as $key) {
            MediaAsset::query()->where('storage_disk', $diskName)->where('storage_key', $key)
                ->where('is_temp', true)->delete();
        }
        $deleted = $media['deleted'] + $runtime['deleted'];
        $bytes = $media['freed_bytes'] + $runtime['freed_bytes'];
        $this->line('mode='.($this->option('apply') ? 'APPLY' : 'DRY-RUN'));
        $this->line('eligible='.($media['eligible'] + $runtime['eligible']));
        $this->line('deleted='.$deleted);
        $this->line('freed_bytes='.$bytes);
        Log::info('Temporary storage cleanup', ['apply' => (bool) $this->option('apply'), 'deleted' => $deleted, 'freed_bytes' => $bytes]);

        return self::SUCCESS;
    }

    private function clean(string $root, int $hours, ?array $keys = null): array
    {
        if (! is_dir($root)) {
            return ['eligible' => 0, 'deleted' => 0, 'freed_bytes' => 0];
        }
        $args = ['/usr/bin/python3', base_path('scripts/cleanup-temp.py'), '--root', rtrim($root, '/'), '--age-hours', (string) $hours];
        if ($this->option('apply')) {
            $args[] = '--apply';
        }
        if ($keys !== null) {
            $args[] = '--files-from-stdin';
        }
        $process = new Process($args);
        $process->setTimeout(180);
        if ($keys !== null) {
            $process->setInput(json_encode($keys, JSON_THROW_ON_ERROR));
        }
        $process->run();
        if (! $process->isSuccessful()) {
            throw new \RuntimeException('Temporary cleanup safety check failed; unsafe files retained.');
        }

        return json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
    }
}
