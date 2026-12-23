<?php

namespace App\Services\AI;

use App\Models\MusicLabSong;
use App\Services\AdminSettingsService;
use App\Services\AudioValidationService;
use App\Services\GenerationTemporaryStorage;
use App\Services\PromptService;
use App\Services\Reels\ReelEnding;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;

final class PoemMusic
{
    public const LEVELS = ['low' => -9, 'medium' => -5, 'high' => -2];

    public static function quote(): int
    {
        $mode = LyriaModeResolver::resolve(app(AdminSettingsService::class)->get('lyria_bed_mode'), 'dev_pro_180');

        return app(LyriaPricing::class)->quote($mode['provider'], $mode['model'], 1)['micro_usd'];
    }

    public static function musicFile(string $id): string
    {
        return "admin/music-lab/{$id}.music.mp3";
    }

    public static function available(string $admin)
    {
        $disk = Storage::disk(config('media.private_disk'));

        return MusicLabSong::where('admin_id', $admin)->whereNull('legacy_clip_id')->where('status', 'ready')
            ->select('id', 'title', 'created_at')->latest()->get()
            ->filter(fn ($item) => $disk->exists(self::musicFile($item->id)))->keyBy('id');
    }

    public function create(MusicLabSong $song, string $description): void
    {
        $prompt = app(PromptService::class)->buildBedPrompt([
            'language' => $song->language, 'lyrics' => $description,
            'mood' => 'Calm and emotional, instrumental only, no drums or steady beat',
            'purpose' => 'Soft background music under a spoken poem',
        ]);
        // Use the background provider and exposure ledger, without creating a member job.
        $start = hrtime(true);
        $result = app(LyriaProvider::class)->generateBed([
            'prompt' => $prompt, 'generation_job_id' => 'lab-'.$song->id,
        ]);
        if (isset($result['provider_exposure_key'])) {
            app(AIUsageTracker::class)->track([
                'user_id' => $song->admin_id, 'capability' => 'bed', 'provider' => 'lyria',
                'provider_exposure_key' => $result['provider_exposure_key'],
                'duration_seconds' => $result['duration_seconds'] ?? null,
                'latency_ms' => (int) ((hrtime(true) - $start) / 1e6),
                'status' => $result['status'] === 'done' ? 'success' : 'error',
            ]);
        }
        $audio = app(AudioValidationService::class);
        $bytes = $result['status'] === 'done' ? $audio->decode($result['audio_data'] ?? '') : null;
        $disk = Storage::disk(config('media.private_disk'));
        $file = self::musicFile($song->id);
        if (!$bytes || !$disk->put($file, $bytes, 'private') || !$audio->probeMp3($disk->path($file))) {
            $disk->delete($file);
            throw new RuntimeException('No playable background music.');
        }
    }

    public function mix(MusicLabSong $song, string $voice, string $musicId, string $level): array
    {
        $disk = Storage::disk(config('media.private_disk'));
        $music = $disk->path(self::musicFile($musicId));
        $speech = $disk->path($voice);
        [$duration, $end] = ReelEnding::probe($speech);
        [$length] = ReelEnding::probe($music);
        $end = $song->exists && $end > 0 ? min($duration, $end + 0.1) : $duration;
        $total = 3 + $end + 4;
        $gain = self::LEVELS[$level];
        $fade = $total - 4;
        $samples = (int) round(48000 * $total);
        $filters = [
            "[0:a]atrim=end=$end,asetpts=PTS-STARTPTS,loudnorm=I=-16:TP=-2:LRA=9,aresample=48000,asetpts=N/SR/TB,"
                ."adelay=3000:all=1,apad,atrim=end_sample=$samples,asplit=2[voice][key]",
            '[1:a]loudnorm=I=-22:TP=-3:LRA=8,aresample=48000,asetpts=N/SR/TB[bed]',
        ];
        $bed = 'bed';
        if ($length < $total + 0.2) {
            // Join the end to the opening once. The loop boundary is then a continuous
            // point in the original track, just after the overlapped opening.
            $overlap = min(2, $length / 4);
            $filters[] = '[bed]asplit=2[whole][start]';
            $filters[] = "[start]atrim=duration={$overlap}[head]";
            $filters[] = "[whole][head]acrossfade=d=$overlap:c1=qsin:c2=qsin,atrim=start=$overlap,"
                .'asetpts=PTS-STARTPTS,aloop=loop=-1:size='.(int) ceil(48000 * ($length + 1)).',asetpts=N/SR/TB[loop]';
            $bed = 'loop';
        }
        $filters[] = "[$bed]atrim=end_sample=$samples,volume={$gain}dB,afade=t=in:d=0.5,afade=t=out:st=$fade:d=4[music]";
        $filters[] = '[music][key]sidechaincompress=threshold=0.04:ratio=2:attack=15:release=850:detection=rms[ducked]';
        $filters[] = '[voice][ducked]amix=inputs=2:duration=first:normalize=0,'
            ."loudnorm=I=-16:TP=-1.5:LRA=10,aresample=48000,asetpts=N/SR/TB,atrim=duration={$total}[out]";
        $workspace = app(GenerationTemporaryStorage::class)->begin($song->id);
        $target = "admin/music-lab/{$song->id}.mix.wav";
        try {
            $path = $workspace->directory.'/mix.wav';
            // Measure before normalizing so the quiet intro does not get boosted on its own.
            $raw = $workspace->directory.'/raw.wav';
            $command = ['/usr/bin/ffmpeg', '-hide_banner', '-nostdin', '-nostats'];
            $targetLevel = 'loudnorm=I=-16:TP=-1.5:LRA=12';
            $filters[] = '[out]asplit=2[save][measure]';
            $filters[] = "[measure]{$targetLevel}:print_format=json[stats]";
            $measure = new Process([...$command, '-i', $speech, '-i', $music,
                '-filter_complex', implode(';', $filters), '-map', '[save]', '-c:a', 'pcm_f32le', '-t', (string) $total, $raw,
                '-map', '[stats]', '-f', 'null', '-']);
            $measure->setTimeout(120)->mustRun();
            $log = $measure->getErrorOutput();
            $start = strrpos($log, '{');
            $stats = json_decode(substr($log, $start, strrpos($log, '}') - $start + 1), true, flags: JSON_THROW_ON_ERROR);
            if (!is_numeric($stats['input_i']) || !is_numeric($stats['input_tp'])) {
                throw new RuntimeException('Cannot normalize silent audio.');
            }
            $gainDb = min(-16 - $stats['input_i'], -1.5 - $stats['input_tp']);
            $normalize = sprintf('volume=%FdB', $gainDb);
            (new Process([...$command, '-loglevel', 'error', '-i', $raw, '-af', $normalize, '-ar', '48000',
                '-c:a', 'pcm_s16le', $path]))->setTimeout(90)->mustRun();
            [$measured] = ReelEnding::probe($path);
            if (abs($measured - $total) > 0.15 || !$disk->put($target, fopen($path, 'rb'), 'private')) {
                throw new RuntimeException("Incomplete mix $measured $total");
            }

            return ['storage_key' => $target, 'checksum' => hash_file('sha256', $path),
                'measured_seconds' => (int) round($measured)];
        } finally {
            $workspace->close();
        }
    }
}
