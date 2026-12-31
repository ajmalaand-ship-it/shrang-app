<?php

namespace App\Jobs;

use App\Models\GenerationJob;
use App\Services\AccountWriteGuard;
use App\Services\AudioValidationService;
use App\Services\GenerationTemporaryStorage;
use App\Services\GenerationTerminalService;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Symfony\Component\Process\Process;

final class FinishVoice implements ShouldQueue, ShouldBeEncrypted
{
    use Queueable;

    public int $tries = 2;
    public int $timeout = 480;
    public int $backoff = 10;

    public function __construct(private string $id, private array $params, private string $original, private ?array $selection)
    {
        $this->onQueue('voice-only');
    }

    private static function source(string $id): string
    {
        return storage_path("app/voice-originals/{$id}.mp3");
    }

    public static function queueOriginal(GenerationJob $job, string $bytes, array $params, string $original, ?array $selection): void
    {
        AccountWriteGuard::generationOutput($job->id, function () use ($job, $bytes, $params, $original, $selection) {
            $job->refresh();
            if (isset($job->request_metadata['voice_finish'])) return;
            $metadata = $job->request_metadata;
            unset($metadata['lyria_edit']);
            $metadata['voice_finish'] = true;
            $job->update(['progress_stage'=>'removing','request_metadata'=>$metadata,'retry_request'=>null]);
            $path = self::source($job->id);
            if (!is_dir(dirname($path)) && !mkdir(dirname($path),0700,true) && !is_dir(dirname($path))) {
                throw new \RuntimeException('Private storage unavailable');
            }
            if (file_put_contents($path,$bytes,LOCK_EX) !== strlen($bytes) || !chmod($path,0600)) {
                throw new \RuntimeException('Private storage failed');
            }
            self::dispatch($job->id,$params,$original,$selection)->afterCommit();
        });
    }

    public function handle(GenerationTemporaryStorage $storage, AudioValidationService $validation): void
    {
        $job = GenerationJob::find($this->id);
        if (!$job || $job->status !== 'running') return;
        if (!$job->user?->isAdmin() || empty($job->request_metadata['voice_finish'])) {
            throw new \RuntimeException('Unavailable');
        }
        $workspace = $storage->begin($this->id);
        try {
            $out = $workspace->directory.'/voice.mp3';
            $process = new Process([dirname(base_path()).'/.local/shrang-demucs-4.0.1/bin/python',
                base_path('scripts/music-library.py'),self::source($this->id),$out,'voice']);
            $process->setTimeout(435)->run();
            if (!$process->isSuccessful() || !$validation->probeMp3($out)) {
                throw new \RuntimeException('Voice processing failed');
            }
            $bytes = file_get_contents($out);
            if (!$bytes) throw new \RuntimeException('Voice output unavailable');
            (new GenerateSongJob($this->id,$this->params))->saveVoice($job,$bytes,$this->original,$this->selection);
        } finally {
            $workspace->close();
        }
    }

    public function failed(?\Throwable $error): void
    {
        app(GenerationTerminalService::class)->failOrDefer($this->id,'media_processing_failure');
    }
}
