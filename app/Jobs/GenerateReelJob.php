<?php

namespace App\Jobs;

use App\Models\Clip;
use App\Models\MediaAsset;
use App\Services\AccountWriteGuard;
use App\Services\GenerationBillingService;
use App\Services\GenerationFailureDiagnostics;
use App\Services\GenerationTerminalService;
use App\Services\MediaStorageService;
use App\Services\Reels\ClipLyricTiming;
use App\Services\Reels\LyricTiming;
use App\Services\Reels\LyricWaveRenderer;
use App\Services\Reels\ReelHeader;
use App\Services\Reels\ReelTemplates;
use App\Services\Reels\ReelWatermark;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class GenerateReelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    use \App\Jobs\Concerns\UsesGenerationTemporaryStorage;

    public int $timeout = 300;

    public int $tries = 3;

    public bool $failOnTimeout = false;

    private const TEMPLATES = ['cover_glow', 'minimal_dark', 'poetry_poster', 'uploaded_video_basic'];

    public function __construct(
        private readonly string $clipId,
        private readonly string $generationJobId,
        private readonly array $params
    ) {}

    public function handle(GenerationBillingService $billing, ?MediaStorageService $mediaStorage = null): void
    {
        $this->withTemporaryStorage($this->generationJobId, fn () => $this->generateWithTemporaryStorage($billing, $mediaStorage));
    }

    private function generateWithTemporaryStorage(GenerationBillingService $billing, ?MediaStorageService $mediaStorage = null): void
    {
        $started = hrtime(true);
        $genJob = AccountWriteGuard::startGeneration($this->generationJobId);
        if (! $genJob) {
            return;
        }

        $template = $this->params['template'] ?? 'cover_glow';
        if (! in_array($template, self::TEMPLATES, true) && ! isset(ReelTemplates::LYRICS[$template])) {
            $template = 'cover_glow';
        }
        Log::info('GenerateReelJob: template', ['clip_id' => $this->clipId, 'template' => $template]);

        $titleTempPaths = [];

        $genJob->update(['request_metadata' => [...($genJob->request_metadata ?? []), 'progress_mode' => (string) ($this->params['template'] ?? 'cover_glow')]]);
        try {
            $clip = Clip::findOrFail($this->clipId);
            $mediaStorage ??= app(MediaStorageService::class);
            $audioPath = $this->params['audio_path'] ?? null;
            $coverPath = $this->params['cover_path'] ?? null;
            $videoPath = $this->params['video_path'] ?? null;
            $defaultBg = base_path('public/images/default-reel-bg.png');
            // Audio is required
            if (! $audioPath || ! file_exists($audioPath)) {
                throw new \RuntimeException('Audio file not found: '.($audioPath ?? 'null'));
            }
            // Use cover if exists, otherwise use default background
            $imagePath = ($coverPath && file_exists($coverPath)) ? $coverPath : $defaultBg;
            if (! file_exists($imagePath)) {
                throw new \RuntimeException("Neither cover nor default background found at: {$imagePath}");
            }
            // Output path
            $outputFilename = 'reels/'.$this->clipId.'-'.$this->generationJobId.'.mp4';
            $storageDisk = config('media.temp_disk'); // In-flight render stays private until guarded publication.
            Storage::disk($storageDisk)->makeDirectory('reels');
            $outputPath = Storage::disk($storageDisk)->path($outputFilename);
            // Build FFmpeg command
            $ffmpeg = '/usr/bin/ffmpeg';

            $overlayDir = getenv('TMPDIR').'/overlays';
            \Illuminate\Support\Facades\File::makeDirectory($overlayDir, 0700, true);

            $titleOverlayPath = null;
            $lyricTemplate = isset(ReelTemplates::LYRICS[$template]);
            $watermark = app(ReelWatermark::class)->forJob($genJob);

            // ---- Rounded cover with soft orange glow (cover_glow template only) ----
            $coverArtPath = null;
            $hasCover = ($coverPath && file_exists($coverPath));
            if ($hasCover && $template === 'cover_glow') {
                $coverRoundPath = $overlayDir."/{$clip->id}-{$this->generationJobId}-cover-round.png";
                $coverArtPath = $overlayDir."/{$clip->id}-{$this->generationJobId}-cover-glow.png";
                $titleTempPaths[] = $coverRoundPath;
                $titleTempPaths[] = $coverArtPath;

                $roundCmd = sprintf(
                    '/usr/bin/convert %s -resize 820x820^ -gravity center -extent 820x820 '.
                    "\\( +clone -alpha extract -draw 'fill black polygon 0,0 0,40 40,0 fill white circle 40,40 40,0' ".
                    '\\( +clone -flip \\) -compose Multiply -composite '.
                    '\\( +clone -flop \\) -compose Multiply -composite \\) '.
                    '-alpha off -compose CopyOpacity -composite PNG32:%s 2>&1',
                    escapeshellarg($coverPath),
                    escapeshellarg($coverRoundPath)
                );
                exec($roundCmd, $roundOut, $roundCode);

                $glowCmd = sprintf(
                    '/usr/bin/convert -size 920x920 xc:none '.
                    "\\( -size 820x820 xc:'#FF9A4A' -gravity center -background none -extent 920x920 -blur 0x22 \\) -composite ".
                    '%s -gravity center -composite PNG32:%s 2>&1',
                    escapeshellarg($coverRoundPath),
                    escapeshellarg($coverArtPath)
                );
                exec($glowCmd, $glowOut, $glowCode);

                if (($roundCode ?? 1) !== 0 || ($glowCode ?? 1) !== 0 || ! file_exists($coverArtPath)) {
                    Log::warning('GenerateReelJob: cover art creation failed', [
                        'clip_id' => $this->clipId,
                        'failure_code' => 'cover_art_processing_failure',
                        'round_exit_code' => $roundCode ?? null,
                        'glow_exit_code' => $glowCode ?? null,
                    ]);
                    $coverArtPath = null;
                }
            }

            // ---- Probe audio duration for duration-aware motion ----
            $durCmd = sprintf(
                '/usr/bin/ffprobe -v error -show_entries format=duration -of default=noprint_wrappers=1:nokey=1 %s 2>&1',
                escapeshellarg($audioPath)
            );
            $durRaw = trim((string) shell_exec($durCmd));
            $dur = is_numeric($durRaw) ? (float) $durRaw : 60.0;
            if ($dur < 1) {
                $dur = 60.0;
            }

            // ---- Smooth duration-aware Ken Burns zoom (no zoompan, no wobble) ----
            $bgZoom = "scale=w='2160*(1+min(0.0015*t,0.20))':h=-1:eval=frame,crop=1080:1920";
            $fgZoom = "scale=w='920*(1+min(0.0012*t,0.09))':h=-1:eval=frame";

            $renderer = app(LyricWaveRenderer::class);
            if ($lyricTemplate) {
                $audioAsset = $clip->mediaAssets()->whereKey($this->params['audio_asset_id'] ?? '')
                    ->whereIn('type', ['song_audio', 'bed_audio', 'uploaded_audio'])->where('is_primary', true)->where('lifecycle_status', 'ready')->first();
                if (! $audioAsset || $mediaStorage->path($audioAsset) !== $audioPath) {
                    throw new \RuntimeException('A reel needs ready audio.');
                }
                $hasLyrics = ReelTemplates::hasLyrics($clip, $audioAsset);
                if (! $hasLyrics && ! ReelTemplates::supportsWithoutLyrics($template)) {
                    throw new \RuntimeException('This template needs lyrics.');
                }
                $cues = $hasLyrics
                    ? app(ClipLyricTiming::class)->resolve($clip, (string) $audioAsset->getKey(),
                        $genJob->id, $audioPath, $overlayDir, $dur)
                    : [];
                $renderer->render($overlayDir, $imagePath, $audioPath, $outputPath, [
                    ...ReelHeader::intro($clip, $hasLyrics),
                    'template' => $template,
                    'direction' => LyricTiming::direction((string) $clip->language),
                    'duration' => $dur,
                    'cues' => $cues,
                    'watermark' => $watermark,
                ], 270 - (hrtime(true) - $started) / 1e9);
            } elseif (($title = ReelHeader::title($clip)) !== '') {
                try {
                    $titleOverlayPath = $renderer->legacyTitle($overlayDir, $title);
                    $titleTempPaths[] = $titleOverlayPath;
                } catch (\RuntimeException) {
                    Log::warning('GenerateReelJob: title overlay creation failed', [
                        'clip_id' => $this->clipId, 'failure_code' => 'title_overlay_failure',
                    ]);
                }
            }

            if (! $lyricTemplate && $watermark['mode'] !== 'clean') {
                $renderer->legacyWatermark($overlayDir, $imagePath, $watermark);
            }

            if ($lyricTemplate) {
                $cmd = null;
            } elseif ($template === 'uploaded_video_basic' && $videoPath && file_exists($videoPath)) {
                $cmd = $this->buildUploadedVideoBasic($overlayDir, $videoPath, $audioPath, $outputPath, $titleOverlayPath, $titleTempPaths);
            } elseif ($hasCover && $template === 'minimal_dark') {
                $cmd = $this->buildMinimalDark($overlayDir, $clip, $coverPath, $audioPath, $outputPath, $titleOverlayPath, $titleTempPaths);
            } elseif ($hasCover && $template === 'poetry_poster') {
                $cmd = $this->buildPoetryPoster($overlayDir, $clip, $coverPath, $audioPath, $outputPath, $titleOverlayPath, $titleTempPaths);
            } elseif ($coverArtPath && file_exists($coverArtPath)) {
                // cover_glow (unchanged). Inputs: 0 = cover (blurred bg), 1 = audio, 2 = glow cover, 3 = title (optional)
                $filter = '[0:v]scale=2160:3840:force_original_aspect_ratio=increase,crop=2160:3840,'.
                    "{$bgZoom},gblur=sigma=24,eq=brightness=-0.05:saturation=1.06,vignette=angle=PI/8[bgz];".
                    "color=black:s=1080x720:d={$dur},format=rgba,geq=r=0:g=0:b=0:a='245*(Y/720)'[fade];".
                    '[bgz][fade]overlay=0:1200[bg];'.
                    '[2:v]format=rgba[cov];'.
                    "[bg][cov]overlay=(W-w)/2:'380+20*sin(t*0.9)'[base]";

                if ($titleOverlayPath && file_exists($titleOverlayPath)) {
                    $filter .= ';[base][3:v]overlay=(W-w)/2:1380,format=yuv420p[v]';
                    $cmd = sprintf(
                        '%s -y -loop 1 -framerate 30 -i %s -i %s -loop 1 -i %s -loop 1 -i %s '.
                        '-filter_complex %s -map %s -map 1:a:0 '.
                        '-c:v libx264 -preset fast -crf 22 -r 30 -pix_fmt yuv420p '.
                        '-c:a aac -b:a 192k -shortest -movflags +faststart %s 2>&1',
                        $ffmpeg, escapeshellarg($imagePath), escapeshellarg($audioPath),
                        escapeshellarg($coverArtPath), escapeshellarg($titleOverlayPath),
                        escapeshellarg($this->watermarkedFilter($filter, $overlayDir)), escapeshellarg('[v]'), escapeshellarg($outputPath)
                    );
                } else {
                    $filter .= ',format=yuv420p[v]';
                    $cmd = sprintf(
                        '%s -y -loop 1 -framerate 30 -i %s -i %s -loop 1 -i %s '.
                        '-filter_complex %s -map %s -map 1:a:0 '.
                        '-c:v libx264 -preset fast -crf 22 -r 30 -pix_fmt yuv420p '.
                        '-c:a aac -b:a 192k -shortest -movflags +faststart %s 2>&1',
                        $ffmpeg, escapeshellarg($imagePath), escapeshellarg($audioPath),
                        escapeshellarg($coverArtPath),
                        escapeshellarg($this->watermarkedFilter($filter, $overlayDir)), escapeshellarg('[v]'), escapeshellarg($outputPath)
                    );
                }
            } else {
                // ---- No-cover fallback: Shrang brand background + center icon + rings ----
                $ncStill = base_path('public/images/nc-still.png');
                $ncRings = base_path('public/images/nc-rings.png');
                $ncIglow = base_path('public/images/nc-iglow.png');
                $ncIcon = base_path('public/images/shrang-icon.png');

                if (file_exists($ncStill) && file_exists($ncRings) && file_exists($ncIglow) && file_exists($ncIcon)) {
                    $ncFilter =
                        '[0:v]scale=2160:3840:force_original_aspect_ratio=increase,crop=2160:3840,'.
                        "scale=w='2160*(1+min(0.0010*t,0.06))':h=-1:eval=frame,crop=1080:1920,vignette=angle=PI/6[bg];".
                        "[2:v]scale=w='1100*(1+0.03*sin(t*0.55))':h=-1:eval=frame[rings];".
                        "[bg][rings]overlay=x='(W-w)/2':y='720-h/2'[a];".
                        "[a][3:v]overlay=x='(W-w)/2':y=370[b];".
                        '[4:v]scale=460:-1[ic];'.
                        "[b][ic]overlay=x='(W-w)/2':y=490";

                    if ($titleOverlayPath && file_exists($titleOverlayPath)) {
                        $ncFilter .= '[c];[c][5:v]overlay=(W-w)/2:1180,format=yuv420p[v]';
                        $cmd = sprintf(
                            '%s -y -loop 1 -framerate 30 -i %s -i %s -loop 1 -i %s -loop 1 -i %s -loop 1 -i %s -loop 1 -i %s '.
                            '-filter_complex %s -map %s -map 1:a:0 '.
                            '-c:v libx264 -preset fast -crf 22 -r 30 -pix_fmt yuv420p '.
                            '-c:a aac -b:a 192k -shortest -movflags +faststart %s 2>&1',
                            $ffmpeg, escapeshellarg($ncStill), escapeshellarg($audioPath),
                            escapeshellarg($ncRings), escapeshellarg($ncIglow), escapeshellarg($ncIcon),
                            escapeshellarg($titleOverlayPath),
                            escapeshellarg($this->watermarkedFilter($ncFilter, $overlayDir)), escapeshellarg('[v]'), escapeshellarg($outputPath)
                        );
                    } else {
                        $ncFilter .= ',format=yuv420p[v]';
                        $cmd = sprintf(
                            '%s -y -loop 1 -framerate 30 -i %s -i %s -loop 1 -i %s -loop 1 -i %s -loop 1 -i %s '.
                            '-filter_complex %s -map %s -map 1:a:0 '.
                            '-c:v libx264 -preset fast -crf 22 -r 30 -pix_fmt yuv420p '.
                            '-c:a aac -b:a 192k -shortest -movflags +faststart %s 2>&1',
                            $ffmpeg, escapeshellarg($ncStill), escapeshellarg($audioPath),
                            escapeshellarg($ncRings), escapeshellarg($ncIglow), escapeshellarg($ncIcon),
                            escapeshellarg($this->watermarkedFilter($ncFilter, $overlayDir)), escapeshellarg('[v]'), escapeshellarg($outputPath)
                        );
                    }
                } else {
                    // Safety fallback: simple background if brand assets are missing
                    $filter = '[0:v]scale=2160:3840:force_original_aspect_ratio=increase,crop=2160:3840,'.
                        "{$bgZoom},gblur=sigma=10,eq=brightness=-0.03:saturation=1.04,vignette=angle=PI/8[bg]";
                    if ($titleOverlayPath && file_exists($titleOverlayPath)) {
                        $filter .= ';[bg][2:v]overlay=(W-w)/2:1380,format=yuv420p[v]';
                        $cmd = sprintf(
                            '%s -y -loop 1 -framerate 30 -i %s -i %s -loop 1 -i %s '.
                            '-filter_complex %s -map %s -map 1:a:0 '.
                            '-c:v libx264 -preset fast -crf 22 -r 30 -pix_fmt yuv420p '.
                            '-c:a aac -b:a 192k -shortest -movflags +faststart %s 2>&1',
                            $ffmpeg, escapeshellarg($imagePath), escapeshellarg($audioPath),
                            escapeshellarg($titleOverlayPath),
                            escapeshellarg($this->watermarkedFilter($filter, $overlayDir)), escapeshellarg('[v]'), escapeshellarg($outputPath)
                        );
                    } else {
                        $filter .= ',format=yuv420p[v]';
                        $cmd = sprintf(
                            '%s -y -loop 1 -framerate 30 -i %s -i %s '.
                            '-filter_complex %s -map %s -map 1:a:0 '.
                            '-c:v libx264 -preset fast -crf 22 -r 30 -pix_fmt yuv420p '.
                            '-c:a aac -b:a 192k -shortest -movflags +faststart %s 2>&1',
                            $ffmpeg, escapeshellarg($imagePath), escapeshellarg($audioPath),
                            escapeshellarg($this->watermarkedFilter($filter, $overlayDir)), escapeshellarg('[v]'), escapeshellarg($outputPath)
                        );
                    }
                }
            }

            Log::info('GenerateReelJob: running FFmpeg', [
                'clip_id' => $this->clipId,
                'duration' => $dur,
                'template' => $template,
            ]);
            if ($cmd !== null) {
                $render = Process::fromShellCommandline($cmd);
                $render->setTimeout(270);
                $render->run();
                if (! $render->isSuccessful()) {
                    throw new \RuntimeException('Reel rendering did not finish.');
                }
            }

            // Verify output file
            if (! file_exists($outputPath)) {
                Log::error('GenerateReelJob: FFmpeg did not create output file', [
                    'clip_id' => $this->clipId,
                    'failure_code' => 'reel_render_failure',
                ]);
                throw new \RuntimeException('FFmpeg did not create output file.');
            }
            $fileSize = filesize($outputPath);
            if ($fileSize < 10000) {
                unlink($outputPath);
                throw new \RuntimeException("Reel output file too small ({$fileSize} bytes). FFmpeg may have failed.");
            }
            $probe = new Process(['/usr/bin/ffprobe', '-v', 'error', '-show_entries', 'format=duration', '-of', 'json', $outputPath]);
            $probe->setTimeout(15);
            $probe->run();
            $probeResult = $probe->isSuccessful() ? json_decode($probe->getOutput(), true) : null;
            if (! is_array($probeResult) || (float) ($probeResult['format']['duration'] ?? 0) <= 0) {
                Storage::disk($storageDisk)->delete($outputFilename);
                throw new \RuntimeException('Reel output failed media validation.');
            }
            AccountWriteGuard::progress($genJob->id, 'saving');
            AccountWriteGuard::generationOutput($genJob->id, function () use ($genJob, $clip, $outputPath, $outputFilename, $probeResult, $fileSize, $billing, $mediaStorage, $template) {
                $clip->refresh();
                $destination = $mediaStorage->diskForClip($clip->fresh());
                $stream = fopen($outputPath, 'rb');
                try {
                    if (! $stream || ! Storage::disk($destination)->put($outputFilename, $stream)) {
                        throw new \RuntimeException('Reel publication failed.');
                    }
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
                if (Storage::disk($destination)->size($outputFilename) !== $fileSize) {
                    throw new \RuntimeException('Reel publication verification failed.');
                }
                // Mark old reels not primary
                $mediaStorage->retireClipAssets((string) $clip->id, ['reel_video'], $outputFilename);
                // Create new reel media asset
                MediaAsset::updateOrCreate([
                    'generation_job_id' => $this->generationJobId,
                    'type' => 'reel_video',
                ], [
                    'clip_id' => $clip->id,
                    'user_id' => $this->params['user_id'],
                    ...$mediaStorage->canonicalAssetAttributes($clip, $outputFilename),
                    'mime_type' => 'video/mp4',
                    'duration_seconds' => (int) round((float) $probeResult['format']['duration']),
                    'is_primary' => true,
                    'is_temp' => false,
                    'metadata' => ['template' => $template],
                ]);
                if ($genJob) {
                    $billing->completeAfterDurableOutput($genJob->id, 'reel_video');
                }
                Log::info('Reel generated', [
                    'clip_id' => $this->clipId,
                    'storage_key' => $outputFilename,
                    'file_size_bytes' => $fileSize,
                ]);
            });
        } catch (\Exception $e) {
            if (! AccountWriteGuard::generationOutput($genJob->id, static function () {})) {
                return;
            }
            Log::warning('GenerateReelJob attempt failed', [
                'clip_id' => $this->clipId,
                'exception' => class_basename($e),
            ]);
            AccountWriteGuard::progress($genJob->id, 'queued');
            throw $e;
        } finally {
            if (isset($outputPath) && is_file($outputPath)) {
                @unlink($outputPath);
            }
            foreach ($titleTempPaths as $tempPath) {
                if ($tempPath && file_exists($tempPath)) {
                    @unlink($tempPath);
                }
            }
        }
    }

    public function failed(?\Throwable $exception): void
    {
        $diagnostics = GenerationFailureDiagnostics::fromResult([], 'Queue execution failed before durable output.', $this->attempts(), $exception);
        app(GenerationTerminalService::class)->failOrDefer($this->generationJobId, 'queue_attempts_exhausted', null, null, $diagnostics);
    }

    private function watermarkedFilter(string $graph, string $directory): string
    {
        $image = $directory.'/reel-watermark.png';
        if (! is_file($image)) {
            return $graph;
        }
        $image = str_replace(['\\', ':', "'", '[', ']', ',', ';'], ['\\\\', '\\:', "\\'", '\\[', '\\]', '\\,', '\\;'], $image);

        return substr($graph, 0, -3).'[reel];movie='.$image.'[mark];'
            .'[reel][mark]overlay=206:1552,format=yuv420p[v]';
    }

    /** Build the FFmpeg command for the MINIMAL DARK template (cover hero on warm charcoal). */
    /**
     * Phase 9: uploaded_video_basic — blurred-fill background + fitted video,
     * muted video, clip audio, length follows audio (loop short / trim long),
     * subtle bottom fade + RTL-safe title PNG.
     */
    private function buildUploadedVideoBasic(string $overlayDir, string $videoPath, string $audioPath, string $outputPath, ?string $titleOverlayPath, array &$titleTempPaths): string
    {
        $ffmpeg = '/usr/bin/ffmpeg';

        // Bottom fade strip for title readability.
        $fadePath = $overlayDir.'/'.uniqid('uvfade_', true).'.png';
        $titleTempPaths[] = $fadePath;
        exec(sprintf(
            "/usr/bin/convert -size 1080x600 gradient:none-'#000000' -channel A -evaluate multiply 0.85 +channel PNG32:%s 2>&1",
            escapeshellarg($fadePath)
        ));

        // Inputs: 0 = video (looped), 1 = audio, 2 = fade, [3 = title]
        if ($titleOverlayPath && file_exists($titleOverlayPath)) {
            $filter =
                '[0:v]scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920,gblur=sigma=28,eq=brightness=-0.06:saturation=1.05[bg];'.
                '[0:v]scale=1080:1920:force_original_aspect_ratio=decrease[fg];'.
                '[bg][fg]overlay=(W-w)/2:(H-h)/2[base];'.
                '[base][2:v]overlay=0:H-h[bf];'.
                '[bf][3:v]overlay=(W-w)/2:1420,format=yuv420p[v]';

            return sprintf(
                '%s -y -stream_loop -1 -i %s -i %s -loop 1 -i %s -loop 1 -i %s '.
                '-filter_complex %s -map %s -map 1:a:0 '.
                '-c:v libx264 -preset fast -crf 22 -r 30 -pix_fmt yuv420p '.
                '-c:a aac -b:a 192k -shortest -movflags +faststart %s 2>&1',
                $ffmpeg, escapeshellarg($videoPath), escapeshellarg($audioPath),
                escapeshellarg($fadePath), escapeshellarg($titleOverlayPath),
                escapeshellarg($this->watermarkedFilter($filter, $overlayDir)), escapeshellarg('[v]'), escapeshellarg($outputPath)
            );
        }

        $filter =
            '[0:v]scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920,gblur=sigma=28,eq=brightness=-0.06:saturation=1.05[bg];'.
            '[0:v]scale=1080:1920:force_original_aspect_ratio=decrease[fg];'.
            '[bg][fg]overlay=(W-w)/2:(H-h)/2[base];'.
            '[base][2:v]overlay=0:H-h,format=yuv420p[v]';

        return sprintf(
            '%s -y -stream_loop -1 -i %s -i %s -loop 1 -i %s '.
            '-filter_complex %s -map %s -map 1:a:0 '.
            '-c:v libx264 -preset fast -crf 22 -r 30 -pix_fmt yuv420p '.
            '-c:a aac -b:a 192k -shortest -movflags +faststart %s 2>&1',
            $ffmpeg, escapeshellarg($videoPath), escapeshellarg($audioPath),
            escapeshellarg($fadePath),
            escapeshellarg($this->watermarkedFilter($filter, $overlayDir)), escapeshellarg('[v]'), escapeshellarg($outputPath)
        );
    }

    private function buildMinimalDark(string $overlayDir, $clip, string $coverPath, string $audioPath, string $outputPath, ?string $titleOverlayPath, array &$titleTempPaths): string
    {
        $C = '/usr/bin/convert';
        $base = "{$overlayDir}/{$clip->id}-{$this->generationJobId}-md";
        $still = "{$base}-still.png";
        $cov = "{$base}-cover.png";
        $gA = "{$base}-base.png";
        $gW = "{$base}-warm.png";
        $fd = "{$base}-fade.png";
        $cr = "{$base}-cr.png";
        foreach ([$still, $cov, $gA, $gW, $fd, $cr] as $p) {
            $titleTempPaths[] = $p;
        }

        exec(sprintf("%s -size 1080x1920 radial-gradient:'#241C16'-'#120D0A' %s 2>&1", $C, escapeshellarg($gA)));
        exec(sprintf("%s -size 1000x1000 radial-gradient:'#E8732A'-'#E8732A00' -blur 0x95 %s 2>&1", $C, escapeshellarg($gW)));
        exec(sprintf("%s -size 1080x600 gradient:none-'#0C0805' %s 2>&1", $C, escapeshellarg($fd)));
        exec(sprintf('%s %s \\( %s -channel A -evaluate multiply 0.20 +channel \\) -geometry +40+220 -compose screen -composite %s -geometry +0+1320 -compose over -composite %s 2>&1',
            $C, escapeshellarg($gA), escapeshellarg($gW), escapeshellarg($fd), escapeshellarg($still)));
        exec(sprintf("%s %s -resize 760x760^ -gravity center -extent 760x760 \\( +clone -alpha extract -draw 'fill black polygon 0,0 0,44 44,0 fill white circle 44,44 44,0' \\( +clone -flip \\) -compose Multiply -composite \\( +clone -flop \\) -compose Multiply -composite \\) -alpha off -compose CopyOpacity -composite PNG32:%s 2>&1",
            $C, escapeshellarg($coverPath), escapeshellarg($cr)));
        exec(sprintf('%s %s \\( +clone -background black -shadow 55x20+0+12 \\) +swap -background none -layers merge +repage PNG32:%s 2>&1',
            $C, escapeshellarg($cr), escapeshellarg($cov)));

        $bg = "[0:v]scale=2160:3840:force_original_aspect_ratio=increase,crop=2160:3840,scale=w='2160*(1+min(0.0008*t,0.05))':h=-1:eval=frame,crop=1080:1920,vignette=angle=PI/4.5[bg];[2:v]format=rgba[cov];[bg][cov]overlay=(W-w)/2:'350+16*sin(t*0.8)'[b]";
        if ($titleOverlayPath && file_exists($titleOverlayPath)) {
            $bg .= ';[b][3:v]overlay=(W-w)/2:1330,format=yuv420p[v]';

            return sprintf('/usr/bin/ffmpeg -y -loop 1 -framerate 30 -i %s -i %s -loop 1 -i %s -loop 1 -i %s -filter_complex %s -map %s -map 1:a:0 -c:v libx264 -preset fast -crf 22 -r 30 -pix_fmt yuv420p -c:a aac -b:a 192k -shortest -movflags +faststart %s 2>&1',
                escapeshellarg($still), escapeshellarg($audioPath), escapeshellarg($cov), escapeshellarg($titleOverlayPath),
                escapeshellarg($this->watermarkedFilter($bg, $overlayDir)), escapeshellarg('[v]'), escapeshellarg($outputPath));
        }
        $bg .= ',format=yuv420p[v]';

        return sprintf('/usr/bin/ffmpeg -y -loop 1 -framerate 30 -i %s -i %s -loop 1 -i %s -filter_complex %s -map %s -map 1:a:0 -c:v libx264 -preset fast -crf 22 -r 30 -pix_fmt yuv420p -c:a aac -b:a 192k -shortest -movflags +faststart %s 2>&1',
            escapeshellarg($still), escapeshellarg($audioPath), escapeshellarg($cov),
            escapeshellarg($this->watermarkedFilter($bg, $overlayDir)), escapeshellarg('[v]'), escapeshellarg($outputPath));
    }

    /** Build the FFmpeg command for the POETRY POSTER template (cover-colored ambient wash). */
    private function buildPoetryPoster(string $overlayDir, $clip, string $coverPath, string $audioPath, string $outputPath, ?string $titleOverlayPath, array &$titleTempPaths): string
    {
        $C = '/usr/bin/convert';
        $base = "{$overlayDir}/{$clip->id}-{$this->generationJobId}-pp";
        $bgfull = "{$base}-bg.png";
        $cov = "{$base}-cover.png";
        $line = "{$base}-line.png";
        $bgt = "{$base}-bgt.png";
        $fb = "{$base}-fb.png";
        $ft = "{$base}-ft.png";
        $cr = "{$base}-cr.png";
        foreach ([$bgfull, $cov, $line, $bgt, $fb, $ft, $cr] as $p) {
            $titleTempPaths[] = $p;
        }

        exec(sprintf('%s %s -resize 1080x1920^ -gravity center -extent 1080x1920 -blur 0x45 -modulate 70,115 -fill black -colorize 18%% %s 2>&1',
            $C, escapeshellarg($coverPath), escapeshellarg($bgt)));
        exec(sprintf("%s -size 1080x820 gradient:none-'#08060A' %s 2>&1", $C, escapeshellarg($fb)));
        exec(sprintf("%s -size 1080x460 gradient:'#08060A'-none %s 2>&1", $C, escapeshellarg($ft)));
        exec(sprintf('%s %s %s -gravity south -geometry +0+0 -compose over -composite %s -gravity north -geometry +0+0 -compose over -composite %s 2>&1',
            $C, escapeshellarg($bgt), escapeshellarg($fb), escapeshellarg($ft), escapeshellarg($bgfull)));
        exec(sprintf("%s %s -resize 720x720^ -gravity center -extent 720x720 \\( +clone -alpha extract -draw 'fill black polygon 0,0 0,36 36,0 fill white circle 36,36 36,0' \\( +clone -flip \\) -compose Multiply -composite \\( +clone -flop \\) -compose Multiply -composite \\) -alpha off -compose CopyOpacity -composite PNG32:%s 2>&1",
            $C, escapeshellarg($coverPath), escapeshellarg($cr)));
        exec(sprintf('%s %s \\( +clone -background black -shadow 60x24+0+14 \\) +swap -background none -layers merge +repage PNG32:%s 2>&1',
            $C, escapeshellarg($cr), escapeshellarg($cov)));
        exec(sprintf("%s -size 130x4 xc:'#FFD3A8' -alpha set -channel A -evaluate multiply 0.85 +channel PNG32:%s 2>&1",
            $C, escapeshellarg($line)));

        $bg = "[0:v]scale=2160:3840:force_original_aspect_ratio=increase,crop=2160:3840,scale=w='2160*(1+min(0.0007*t,0.045))':h=-1:eval=frame,crop=1080:1920[bg];[2:v]format=rgba[cov];[bg][cov]overlay=(W-w)/2:'330+10*sin(t*0.7)'[b];[b][3:v]overlay=(W-w)/2:1300[c]";
        if ($titleOverlayPath && file_exists($titleOverlayPath)) {
            $bg .= ';[c][4:v]overlay=(W-w)/2:1345,format=yuv420p[v]';

            return sprintf('/usr/bin/ffmpeg -y -loop 1 -framerate 30 -i %s -i %s -loop 1 -i %s -loop 1 -i %s -loop 1 -i %s -filter_complex %s -map %s -map 1:a:0 -c:v libx264 -preset fast -crf 22 -r 30 -pix_fmt yuv420p -c:a aac -b:a 192k -shortest -movflags +faststart %s 2>&1',
                escapeshellarg($bgfull), escapeshellarg($audioPath), escapeshellarg($cov), escapeshellarg($line), escapeshellarg($titleOverlayPath),
                escapeshellarg($this->watermarkedFilter($bg, $overlayDir)), escapeshellarg('[v]'), escapeshellarg($outputPath));
        }
        $bg .= ',format=yuv420p[v]';

        return sprintf('/usr/bin/ffmpeg -y -loop 1 -framerate 30 -i %s -i %s -loop 1 -i %s -loop 1 -i %s -filter_complex %s -map %s -map 1:a:0 -c:v libx264 -preset fast -crf 22 -r 30 -pix_fmt yuv420p -c:a aac -b:a 192k -shortest -movflags +faststart %s 2>&1',
            escapeshellarg($bgfull), escapeshellarg($audioPath), escapeshellarg($cov), escapeshellarg($line),
            escapeshellarg($this->watermarkedFilter($bg, $overlayDir)), escapeshellarg('[v]'), escapeshellarg($outputPath));
    }
}
