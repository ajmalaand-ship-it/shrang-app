<?php

namespace App\Jobs;

use App\Models\Clip;
use App\Services\Reels\ReelScenes;
use App\Models\MediaAsset;
use App\Services\AccountWriteGuard;
use App\Services\CoverSelectionService;
use App\Services\GenerationBillingService;
use App\Services\GenerationFailureDiagnostics;
use App\Services\GenerationTerminalService;
use App\Services\MediaStorageService;
use App\Services\Reels\ClipLyricTiming;
use App\Services\Reels\LyricTiming;
use App\Services\Reels\LyricWaveRenderer;
use App\Services\Reels\ReelEnding;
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

    public int $maxExceptions = 3;

    private ?string $arrivedCover = null;

    public bool $failOnTimeout = false;

    public const LEGACY_TEMPLATES = ['cover_glow', 'minimal_dark', 'poetry_poster', 'uploaded_video_basic'];

    public function __construct(
        private readonly string $clipId,
        private readonly string $generationJobId,
        private readonly array $params
    ) {
        if (!empty($params['cover_deadline'])) {
            // Twelve five-second releases leave the normal three execution attempts.
            $this->tries += 12;
        }
        if (isset(ReelScenes::PRICES[$params['template'] ?? ''])) {
            $this->tries = 1;
            $this->failOnTimeout = true;
            $this->timeout = $params['template'] === ReelScenes::WIDE ? ReelScenes::WIDE_TIMEOUT : 540;
        }
        if (($params['template'] ?? null) === 'uploaded_video_basic') {
            $this->timeout = 540;
        }
    }

    public function handle(GenerationBillingService $billing, ?MediaStorageService $mediaStorage = null): void
    {
        if (!empty($this->params['cover_deadline']) && !$this->resolveCover()) {
            // Yield the worker before claiming the reel, including on the shared cover queue.
            $this->release(5);
            return;
        }
        $this->withTemporaryStorage($this->generationJobId, fn () => $this->generateWithTemporaryStorage($billing, $mediaStorage));
    }

    private function resolveCover(): bool
    {
        $clip = Clip::find($this->clipId);
        if (!$clip || !$clip->mediaAssets()->whereKey($this->params['audio_asset_id'])
            ->where('is_primary', true)->where('lifecycle_status', 'ready')->exists()) {
            return true;
        }

        $state = app(CoverSelectionService::class)->state($clip);
        if ($state['current']) {
            $asset = $clip->mediaAssets()->whereKey($state['current']['id'])
                ->where('is_primary', true)->where('lifecycle_status', 'ready')->first();
            if ($asset) {
                $this->arrivedCover = app(MediaStorageService::class)->path($asset);
            }
            return true;
        }

        return !$state['automatic_pending'] || now()->timestamp >= $this->params['cover_deadline']
            || $this->attempts() > 12;
    }

    private function generateWithTemporaryStorage(GenerationBillingService $billing, ?MediaStorageService $mediaStorage = null): void
    {
        $started = hrtime(true);
        $genJob = AccountWriteGuard::startGeneration($this->generationJobId);
        if (! $genJob) {
            return;
        }

        $template = $this->params['template'] ?? 'cover_glow';
        $wide = $template === ReelScenes::WIDE;
        $scene = isset(ReelScenes::PRICES[$template]);
        $picture = $scene || isset(ReelTemplates::PICTURE[$template]);
        if (! $picture && ! in_array($template, self::LEGACY_TEMPLATES, true) && ! isset(ReelTemplates::LYRICS[$template]) && ! isset(ReelTemplates::PHOTO[$template])) {
            $template = 'cover_glow';
        }
        Log::info('GenerateReelJob: template', ['clip_id' => $this->clipId, 'template' => $template]);

        $titleTempPaths = [];
        $replacementOf = $this->params['showcase_replacement_of'] ?? null;

        $genJob->update(['request_metadata' => [...($genJob->request_metadata ?? []), 'progress_mode' => (string) ($this->params['template'] ?? 'cover_glow')]]);
        try {
            $clip = Clip::findOrFail($this->clipId);
            $mediaStorage ??= app(MediaStorageService::class);
            $audioPath = $this->params['audio_path'] ?? null;
            $coverPath = $this->params['cover_path'] ?? $this->arrivedCover;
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

            $photoTemplate = isset(ReelTemplates::PHOTO[$template]);
            $uploaded = $template === 'uploaded_video_basic';
            if ($uploaded && (! $videoPath || ! is_file($videoPath))) {
                throw new \RuntimeException('Uploaded video unavailable.');
            }
            $lyricTemplate = $picture || $uploaded || $photoTemplate || isset(ReelTemplates::LYRICS[$template]);
            $input = $genJob->retry_request['input'] ?? [];
            $branding = app(ReelWatermark::class);
            $watermark = $branding->forJob($genJob);
            if ($watermark['mode'] === 'logo') {
                $png = \App\Services\Reels\ReelLogo::read($genJob->user_id);
                if (! $png || hash('sha256', $png) !== $watermark['digest']
                    || file_put_contents($overlayDir.'/owner-logo.png', $png) === false) {
                    throw new \RuntimeException('Selected logo unavailable.');
                }
                unset($watermark['digest']);
            } elseif ($watermark['mode'] !== 'clean') {
                $locale = $input['interface_locale'] ?? 'en';
                $locale = is_string($locale) && isset(config('interface.locales')[$locale]) ? $locale : 'en';
                $watermark += ['locale' => $locale, 'label' => $watermark['mode'] === 'brand'
                    ? __('reel_photo.made', [], $locale)
                    : __('reel_photo.by', ['name' => "\u{2068}".$watermark['name']."\u{2069}"], $locale)];
            }
            $endCard = $watermark['mode'] === 'brand' && ! $genJob->user?->hasPaidAccess()
                ? ReelHeader::endCard((string) ($input['interface_locale'] ?? 'en'))
                : null;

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

            [$sourceDuration, $audibleEnd] = ReelEnding::probe($audioPath);

            // ---- Smooth duration-aware Ken Burns zoom (no zoompan, no wobble) ----
            $bgZoom = "scale=w='2160*(1+min(0.0015*t,0.20))':h=-1:eval=frame,crop=1080:1920";
            $fgZoom = "scale=w='920*(1+min(0.0012*t,0.09))':h=-1:eval=frame";

            $renderer = app(LyricWaveRenderer::class);
            $hasLyrics = false;
            $cues = [];
            if ($lyricTemplate || $endCard) {
                $audioAsset = $clip->mediaAssets()->whereKey($this->params['audio_asset_id'] ?? '')
                    ->whereIn('type', ['song_audio', 'bed_audio', 'uploaded_audio'])->where('is_primary', true)->where('lifecycle_status', 'ready')->first();
                if ($audioAsset && $mediaStorage->path($audioAsset) !== $audioPath) {
                    $audioAsset = null;
                }
                if ($lyricTemplate && ! $audioAsset) {
                    throw new \RuntimeException('A reel needs ready audio.');
                }
                $hasLyrics = $audioAsset ? ReelTemplates::hasLyrics($clip, $audioAsset)
                    : LyricTiming::lines(ClipLyricTiming::lyrics($clip)) !== [];
                if ($lyricTemplate && !$photoTemplate && !$uploaded && !$hasLyrics && !$wide && $template !== 'living_cover' && !ReelTemplates::supportsWithoutLyrics($template)) {
                    app(GenerationTerminalService::class)->failOrDefer($genJob->id, 'alignment_failed');
                    return;
                }
                if ($hasLyrics && $audioAsset) {
                    try {
                        $cues = app(ClipLyricTiming::class)->resolve($clip, (string) $audioAsset->getKey(),
                            $genJob->id, $audioPath, $overlayDir, $sourceDuration, allowProvider: ! $picture && ! $replacementOf && $lyricTemplate && ! $photoTemplate);
                    } catch (\Throwable) {
                        if ($lyricTemplate && !$wide) {
                            app(GenerationTerminalService::class)->failOrDefer($genJob->id, 'alignment_failed');
                            return;
                        }
                    }
                }
            }

            $ending = ReelEnding::plan($wide ? $sourceDuration : $audibleEnd, $cues, (bool) $endCard, $hasLyrics && ! $cues);
            $dur = $ending['duration'];
            if ($endCard) {
                $renderer->endCard($overlayDir, $endCard);
            }

            $visuals = $scene ? ReelScenes::prepare($genJob, $clip, $template, $coverPath, $input, $cues, $overlayDir, $dur) : null;
            if ($lyricTemplate) {
                $renderer->render($overlayDir, $uploaded ? $videoPath : ($visuals['cover'] ?? $imagePath), $audioPath, $outputPath, [
                    ...ReelHeader::intro($clip, $hasLyrics, $input),
                    'template' => $scene ? 'moving_camera' : $template,
                    ...($wide ? ['wide'=>true] : []),
                    'visuals' => $visuals,
                    'direction' => LyricTiming::direction((string) $clip->language),
                    'duration' => $dur,
                    'ending' => $ending,
                    'cues' => $cues,
                    'watermark' => $watermark,
                ], $this->timeout - 35 - (hrtime(true) - $started) / 1e9);
            } else {
                $renderer->opening($overlayDir, [
                    ...ReelHeader::intro($clip, true, $input),
                    'template' => $template,
                    'direction' => LyricTiming::direction((string) $clip->language),
                ]);
            }

            if (! $lyricTemplate && $watermark['mode'] !== 'clean') {
                $renderer->legacyWatermark($overlayDir, $imagePath, $watermark);
            }

            $outputOptions = sprintf('-af %s -t %.6F -movflags +faststart %s',
                escapeshellarg($ending['audio']), $dur, escapeshellarg($outputPath));
            if ($lyricTemplate) {
                $cmd = null;
            } elseif ($hasCover && $template === 'minimal_dark') {
                $cmd = $this->buildMinimalDark($overlayDir, $clip, $coverPath, $audioPath, $outputOptions, $titleTempPaths, $ending['video']);
            } elseif ($hasCover && $template === 'poetry_poster') {
                $cmd = $this->buildPoetryPoster($overlayDir, $clip, $coverPath, $audioPath, $outputOptions, $titleTempPaths, $ending['video']);
            } elseif ($coverArtPath && file_exists($coverArtPath)) {
                // cover_glow (unchanged). Inputs: 0 = cover (blurred bg), 1 = audio, 2 = glow cover
                $filter = '[0:v]scale=2160:3840:force_original_aspect_ratio=increase,crop=2160:3840,'.
                    "{$bgZoom},gblur=sigma=24,eq=brightness=-0.05:saturation=1.06[bg];".
                    '[2:v]format=rgba[cov];'.
                    "[bg][cov]overlay=(W-w)/2:'380+20*sin(t*0.9)'[base]";

                $filter .= ';[base]format=yuv420p[v]';
                $cmd = sprintf(
                    '%s -y -loop 1 -framerate 30 -i %s -i %s -loop 1 -i %s '.
                    '-filter_complex_threads 2 -filter_complex %s -map %s -map 1:a:0 '.
                    '-c:v libx264 -threads 4 -preset fast -crf 22 -r 30 -pix_fmt yuv420p '.
                    '-c:a aac -b:a 192k %s 2>&1',
                    $ffmpeg, escapeshellarg($imagePath), escapeshellarg($audioPath),
                    escapeshellarg($coverArtPath),
                    escapeshellarg($this->watermarkedFilter($filter, $overlayDir, $ending['video'])), escapeshellarg('[v]'), $outputOptions
                );
            } else {
                // ---- No-cover fallback: warm background and rings ----
                $ncStill = base_path('public/images/nc-still.png');
                $ncRings = base_path('public/images/nc-rings.png');
                $ncIglow = base_path('public/images/nc-iglow.png');

                if (file_exists($ncStill) && file_exists($ncRings) && file_exists($ncIglow)) {
                    $ncFilter =
                        '[0:v]scale=2160:3840:force_original_aspect_ratio=increase,crop=2160:3840,'.
                        "scale=w='2160*(1+min(0.0010*t,0.06))':h=-1:eval=frame,crop=1080:1920,vignette=angle=PI/6[bg];".
                        "[2:v]scale=w='1100*(1+0.03*sin(t*0.55))':h=-1:eval=frame[rings];".
                        "[bg][rings]overlay=x='(W-w)/2':y='720-h/2'[a];".
                        "[a][3:v]overlay=x='(W-w)/2':y=370";

                    $ncFilter .= ',format=yuv420p[v]';
                    $cmd = sprintf(
                        '%s -y -loop 1 -framerate 30 -i %s -i %s -loop 1 -i %s -loop 1 -i %s '.
                        '-filter_complex_threads 2 -filter_complex %s -map %s -map 1:a:0 '.
                        '-c:v libx264 -threads 4 -preset fast -crf 22 -r 30 -pix_fmt yuv420p '.
                        '-c:a aac -b:a 192k %s 2>&1',
                        $ffmpeg, escapeshellarg($ncStill), escapeshellarg($audioPath),
                        escapeshellarg($ncRings), escapeshellarg($ncIglow),
                        escapeshellarg($this->watermarkedFilter($ncFilter, $overlayDir, $ending['video'])), escapeshellarg('[v]'), $outputOptions
                    );
                } else {
                    // Safety fallback: simple background if brand assets are missing
                    $filter = '[0:v]scale=2160:3840:force_original_aspect_ratio=increase,crop=2160:3840,'.
                        "{$bgZoom},gblur=sigma=10,eq=brightness=-0.03:saturation=1.04,vignette=angle=PI/8[bg]";
                    $filter .= ';[bg]format=yuv420p[v]';
                    $cmd = sprintf(
                        '%s -y -loop 1 -framerate 30 -i %s -i %s '.
                        '-filter_complex_threads 2 -filter_complex %s -map %s -map 1:a:0 '.
                        '-c:v libx264 -threads 4 -preset fast -crf 22 -r 30 -pix_fmt yuv420p '.
                        '-c:a aac -b:a 192k %s 2>&1',
                        $ffmpeg, escapeshellarg($imagePath), escapeshellarg($audioPath),
                        escapeshellarg($this->watermarkedFilter($filter, $overlayDir, $ending['video'])), escapeshellarg('[v]'), $outputOptions
                    );
                }
            }

            Log::info('GenerateReelJob: running FFmpeg', [
                'clip_id' => $this->clipId,
                'duration' => $dur,
                'template' => $template,
            ]);
            if ($cmd !== null) {
                $render = Process::fromShellCommandline($cmd, $overlayDir);
                $render->setTimeout(max(1, 265 - (hrtime(true) - $started) / 1e9));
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
            $probe = new Process(['/usr/bin/ffprobe', '-v', 'error', '-show_entries', 'format=duration:stream=codec_type,duration,width,height,r_frame_rate,sample_aspect_ratio,codec_name,profile,pix_fmt,sample_rate,channels', '-of', 'json', $outputPath]);
            $probe->setTimeout(15);
            $probe->run();
            $probeResult = $probe->isSuccessful() ? json_decode($probe->getOutput(), true) : null;
            $video = collect($probeResult['streams'] ?? [])->firstWhere('codec_type', 'video');
            if ($wide) {
                $sound = collect($probeResult['streams'] ?? [])->firstWhere('codec_type','audio');
                if (($video['codec_name'] ?? '') !== 'h264' || ($video['profile'] ?? '') !== 'High'
                    || ($video['pix_fmt'] ?? '') !== 'yuv420p' || ($sound['codec_name'] ?? '') !== 'aac'
                    || (int)($sound['sample_rate'] ?? 0) !== 48000 || ($sound['channels'] ?? 0) !== 2
                    || abs((float)($video['duration'] ?? 0)-$dur) > .15
                    || abs((float)($sound['duration'] ?? 0)-$dur) > .15
                    || abs((float)($probeResult['format']['duration'] ?? 0)-$dur) > .15) {
                    throw new \RuntimeException('invalid_video');
                }
            }
            if (($video['width'] ?? null) !== ($wide ? 1920 : 1080) || ($video['height'] ?? null) !== ($wide ? 1080 : 1920)
                || $video['r_frame_rate'] !== '30/1' || $video['sample_aspect_ratio'] !== '1:1') {
                throw new \RuntimeException('Invalid reel canvas.');
            }
            if (! is_array($probeResult) || (float) ($probeResult['format']['duration'] ?? 0) <= 0) {
                Storage::disk($storageDisk)->delete($outputFilename);
                throw new \RuntimeException('Reel output failed media validation.');
            }
            AccountWriteGuard::progress($genJob->id, 'saving');
            AccountWriteGuard::generationOutput($genJob->id, function () use ($genJob, $clip, $outputPath, $outputFilename, $probeResult, $fileSize, $billing, $mediaStorage, $template, $replacementOf, $visuals, $input) {
                $clip->refresh();
                $old = null;
                if ($replacementOf) {
                    $old = MediaAsset::whereKey($replacementOf)->where('clip_id', $clip->id)
                        ->where('type', 'reel_video')->where('is_primary', true)->where('is_temp', false)
                        ->where('lifecycle_status', 'ready')->lockForUpdate()->first();
                    $canReplace = $old && $clip->user?->isAdmin() && $clip->user->is_active
                        && app(\App\Services\Reels\ShowcaseReelRefresh::class)->clips()->whereKey($clip->id)->exists()
                        && (int) $genJob->credits_reserved === 0
                        && ! \App\Models\CreditReservation::where('generation_job_id', $genJob->id)->exists();
                    if (! $canReplace) {
                        throw new \RuntimeException('The selected Showcase reel changed before publication.');
                    }
                }
                $destination = $mediaStorage->writeDisk();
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
                $mediaStorage->keepPreviousReels($clip);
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
                    'metadata' => ['template' => $template,
                        ...(isset($clip->ai_metadata['kept_words']) ? ['audio_asset_id' => $this->params['audio_asset_id'] ?? null] : []),
                    ],
                ]);
                if ($genJob) {
                    if ($visuals) {
                        ReelScenes::publish($genJob, $clip, $input, $visuals['files'], $visuals['cover']);
                    }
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
            if ($scene) {
                $reason = preg_match('/^(?:http_\d{3}|[a-z_]{3,40})$/D', $e->getMessage()) ? $e->getMessage() : class_basename($e);
                $genJob->refresh()->update(['request_metadata' => [...$genJob->request_metadata, 'scene_failure' => $reason]]);
                if ($template === 'living_cover' && isset($clip, $visuals) && ! $input['scene_saved']) {
                    Storage::disk(config('media.private_disk'))->deleteDirectory(ReelScenes::directory($clip).'/'.$genJob->id);
                }
                if ($template !== 'living_cover') {
                    $code = match (true) {
                        $reason === 'storage_failed' => 'storage_error',
                        $reason === 'invalid_image' => 'no_image',
                        $reason === 'unknown_response', $reason === 'no_output', str_starts_with($reason,'http_') => 'provider_unavailable',
                        default => 'media_processing_failure',
                    };
                    app(GenerationTerminalService::class)->failOrDefer($genJob->id, $code);
                    return;
                }
                throw new \RuntimeException('Reel generation failed.');
            }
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

    private function watermarkedFilter(string $graph, string $directory, string $endingFilter): string
    {
        $endingFilter = substr($endingFilter, 0, -3).',scale=1080:1920,setsar=1,fps=30[v]';
        $opening = $directory.'/intro.png';
        $watermark = $directory.'/reel-watermark.png';
        // PHP's generation workspace supplies these paths, never user input.
        $movie = static fn (string $path): string => str_replace(
            ['\\', ':', "'", '[', ']', ',', ';'], ['\\\\', '\\:', "\\'", '\\[', '\\]', '\\,', '\\;'], $path
        );
        $base = substr($graph, 0, -3).'[reel-stage];movie='.$movie($opening)
            .",loop=-1:1:0,settb=1/30,setpts=N,format=rgba,fade=t=out:st=2.35:d=0.65:alpha=1,trim=duration=3[opening];"
            .'[reel-stage][opening]overlay=0:0:eof_action=pass:repeatlast=0';
        if (! is_file($watermark)) {
            return $base.',format=yuv420p[reel-main]'.$endingFilter;
        }

        return $base.'[reel];movie='.$movie($watermark).'[mark];'
            .'[reel][mark]overlay=72:192,format=yuv420p[reel-main]'.$endingFilter;
    }

    /** Build the FFmpeg command for the MINIMAL DARK template (cover hero on warm charcoal). */
    private function buildMinimalDark(string $overlayDir, $clip, string $coverPath, string $audioPath, string $outputOptions, array &$titleTempPaths, string $endingFilter): string
    {
        $C = '/usr/bin/convert';
        $base = "{$overlayDir}/{$clip->id}-{$this->generationJobId}-md";
        $still = "{$base}-still.png";
        $cov = "{$base}-cover.png";
        $gA = "{$base}-base.png";
        $gW = "{$base}-warm.png";
        $cr = "{$base}-cr.png";
        foreach ([$still, $cov, $gA, $gW, $cr] as $p) {
            $titleTempPaths[] = $p;
        }

        exec(sprintf("%s -size 1080x1920 radial-gradient:'#241C16'-'#120D0A' %s 2>&1", $C, escapeshellarg($gA)));
        exec(sprintf("%s -size 1000x1000 radial-gradient:'#E8732A'-'#E8732A00' -blur 0x95 %s 2>&1", $C, escapeshellarg($gW)));
        exec(sprintf('%s %s \\( %s -channel A -evaluate multiply 0.20 +channel \\) -geometry +40+220 -compose screen -composite %s 2>&1',
            $C, escapeshellarg($gA), escapeshellarg($gW), escapeshellarg($still)));
        exec(sprintf("%s %s -resize 760x760^ -gravity center -extent 760x760 \\( +clone -alpha extract -draw 'fill black polygon 0,0 0,44 44,0 fill white circle 44,44 44,0' \\( +clone -flip \\) -compose Multiply -composite \\( +clone -flop \\) -compose Multiply -composite \\) -alpha off -compose CopyOpacity -composite PNG32:%s 2>&1",
            $C, escapeshellarg($coverPath), escapeshellarg($cr)));
        exec(sprintf('%s %s \\( +clone -background black -shadow 55x20+0+12 \\) +swap -background none -layers merge +repage PNG32:%s 2>&1',
            $C, escapeshellarg($cr), escapeshellarg($cov)));

        $bg = "[0:v]scale=2160:3840:force_original_aspect_ratio=increase,crop=2160:3840,scale=w='2160*(1+min(0.0008*t,0.05))':h=-1:eval=frame,crop=1080:1920,vignette=angle=PI/4.5[bg];[2:v]format=rgba[cov];[bg][cov]overlay=(W-w)/2:'350+16*sin(t*0.8)'[b]";
        $bg .= ';[b]format=yuv420p[v]';

        return sprintf('/usr/bin/ffmpeg -y -loop 1 -framerate 30 -i %s -i %s -loop 1 -i %s -filter_complex_threads 2 -filter_complex %s -map %s -map 1:a:0 -c:v libx264 -threads 4 -preset fast -crf 22 -r 30 -pix_fmt yuv420p -c:a aac -b:a 192k %s 2>&1',
            escapeshellarg($still), escapeshellarg($audioPath), escapeshellarg($cov),
            escapeshellarg($this->watermarkedFilter($bg, $overlayDir, $endingFilter)), escapeshellarg('[v]'), $outputOptions);
    }

    /** Build the FFmpeg command for the POETRY POSTER template (cover-colored ambient wash). */
    private function buildPoetryPoster(string $overlayDir, $clip, string $coverPath, string $audioPath, string $outputOptions, array &$titleTempPaths, string $endingFilter): string
    {
        $C = '/usr/bin/convert';
        $base = "{$overlayDir}/{$clip->id}-{$this->generationJobId}-pp";
        $bgfull = "{$base}-bg.png";
        $cov = "{$base}-cover.png";
        $line = "{$base}-line.png";
        $cr = "{$base}-cr.png";
        foreach ([$bgfull, $cov, $line, $cr] as $p) {
            $titleTempPaths[] = $p;
        }

        exec(sprintf('%s %s -resize 1080x1920^ -gravity center -extent 1080x1920 -blur 0x45 -modulate 95,115 %s 2>&1',
            $C, escapeshellarg($coverPath), escapeshellarg($bgfull)));
        exec(sprintf("%s %s -resize 720x720^ -gravity center -extent 720x720 \\( +clone -alpha extract -draw 'fill black polygon 0,0 0,36 36,0 fill white circle 36,36 36,0' \\( +clone -flip \\) -compose Multiply -composite \\( +clone -flop \\) -compose Multiply -composite \\) -alpha off -compose CopyOpacity -composite PNG32:%s 2>&1",
            $C, escapeshellarg($coverPath), escapeshellarg($cr)));
        exec(sprintf('%s %s \\( +clone -background black -shadow 60x24+0+14 \\) +swap -background none -layers merge +repage PNG32:%s 2>&1',
            $C, escapeshellarg($cr), escapeshellarg($cov)));
        exec(sprintf("%s -size 130x4 xc:'#FFD3A8' -alpha set -channel A -evaluate multiply 0.85 +channel PNG32:%s 2>&1",
            $C, escapeshellarg($line)));

        $bg = "[0:v]scale=2160:3840:force_original_aspect_ratio=increase,crop=2160:3840,scale=w='2160*(1+min(0.0007*t,0.045))':h=-1:eval=frame,crop=1080:1920[bg];[2:v]format=rgba[cov];[bg][cov]overlay=(W-w)/2:'330+10*sin(t*0.7)'[b];[b][3:v]overlay=(W-w)/2:1220[c]";
        $bg .= ';[c]format=yuv420p[v]';

        return sprintf('/usr/bin/ffmpeg -y -loop 1 -framerate 30 -i %s -i %s -loop 1 -i %s -loop 1 -i %s -filter_complex_threads 2 -filter_complex %s -map %s -map 1:a:0 -c:v libx264 -threads 4 -preset fast -crf 22 -r 30 -pix_fmt yuv420p -c:a aac -b:a 192k %s 2>&1',
            escapeshellarg($bgfull), escapeshellarg($audioPath), escapeshellarg($cov), escapeshellarg($line),
            escapeshellarg($this->watermarkedFilter($bg, $overlayDir, $endingFilter)), escapeshellarg('[v]'), $outputOptions);
    }
}
