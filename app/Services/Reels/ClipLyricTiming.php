<?php

namespace App\Services\Reels;

use App\Models\Clip;
use App\Services\LyricsFormatting;
use App\Services\Pashto\SongShape;
use App\Services\AccountWriteGuard;
use App\Services\AdminSettingsService;
use App\Services\AI\AIUsageTracker;
use App\Services\AI\GeminiLyricsProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process as LocalProcess;
use Symfony\Component\Process\Process;

final class ClipLyricTiming
{
    private const KEY = 'reel_lyric_timing_v1';

    public static function lyrics(Clip $clip): string
    {
        if (isset($clip->ai_metadata['kept_words'])) {
            return $clip->ai_metadata['kept_words'];
        }
        if (($clip->ai_metadata['open_order_known'] ?? null) === false) {
            return '';
        }
        // Older clips and content retries may only have the order on the actual audio job.
        if ($clip->exists && $clip->language === 'ps' && $clip->lyrics_input) {
            $audio = $clip->mediaAssets()->where('type', 'song_audio')->where('is_primary', true)
                ->where('lifecycle_status', 'ready')->where('user_id', $clip->user_id)->value('generation_job_id');
            if ($audio) {
                $metadata = $clip->generationJobs()->whereKey($audio)->where('user_id', $clip->user_id)
                    ->where('status', 'done')->first()?->request_metadata ?? [];
                $last = collect($metadata['song_outbound_attempts'] ?? [])->last();
                $sections = $last['social_sections'] ?? [];
                if ($sections && (empty($metadata['style']) || isset(SongShape::CHORUS[$metadata['style']]))
                    && str_contains(implode("\n", $sections), '[Chorus] ')) {
                    $original = SongShape::withoutHeading(LyricsFormatting::forSinging($clip->lyrics_input));
                    $text = SongShape::captions($original, $sections);
                    if ($text !== null && count(LyricTiming::lines($text)) === count(LyricTiming::lines($last['lyrics'] ?? ''))) {
                        return $text;
                    }
                }
            }
        }

        return (string) ($clip->ai_metadata['shortened_song']['lyrics'] ?? $clip->lyrics_input);
    }

    public function resolve(Clip $clip, string $assetId, string $jobId, string $audio, string $directory, float $duration, bool $allowProvider = true): array
    {
        $lines = LyricTiming::lines(self::lyrics($clip));
        if (! $lines) {
            throw new \RuntimeException('No known lyrics for Lyric Wave.');
        }
        $signature = hash('sha256', json_encode([$assetId, $clip->language, $lines, round($duration, 3)], JSON_THROW_ON_ERROR));
        $lock = Cache::lock('reel-lyric-timing:'.$clip->getKey(), 310);
        if (! $lock->get()) {
            throw new \RuntimeException('Lyric alignment is already running.');
        }

        try {
            $cache = $clip->refresh()->ai_metadata[self::KEY] ?? [];
            $cache = ($cache['signature'] ?? null) === $signature ? $cache : ['signature' => $signature];
            if (! $allowProvider) {
                $cues = $this->merge($lines, $cache, $duration);
                if ($cues) {
                    return $cues;
                }
            }
            if (($allowProvider && ! isset($cache['gemini'])) || ! isset($cache['mms'])) {
                $wave = $directory.'/align.wav';
                $this->run(['/usr/bin/ffmpeg', '-v', 'error', '-nostdin', '-y', '-i', $audio, '-vn',
                    '-ac', '1', '-ar', '16000', '-c:a', 'pcm_s16le', $wave], 12);
            }

            $geminiFailure = null;
            if ($allowProvider && ! isset($cache['gemini'])) {
                $model = (string) app(AdminSettingsService::class)->get('lyrics_model', 'gemini-flash-latest');
                $started = hrtime(true);
                $result = app(GeminiLyricsProvider::class)->alignKnownLyrics($wave, $lines, $model, $duration, 65);
                if ($result['request_sent'] ?? true) {
                    app(AIUsageTracker::class)->track([
                        'user_id' => $clip->user_id,
                        'generation_job_id' => $jobId,
                        'capability' => 'lyrics',
                        'provider' => 'gemini',
                        'model' => $model,
                        'attempt_number' => 1,
                        'finish_reason' => $result['finish_reason'] ?? null,
                        'prompt_tokens' => self::tokens($result['prompt_tokens'] ?? null),
                        'output_tokens' => self::tokens($result['output_tokens'] ?? null),
                        'thinking_tokens' => self::tokens($result['thinking_tokens'] ?? null),
                        'provider_cost_usd' => self::estimatedProviderCost($result, $model),
                        'latency_ms' => (int) round((hrtime(true) - $started) / 1_000_000),
                        'status' => $result['status'],
                        'error_code' => $result['error_code'] ?? null,
                    ]);
                }
                $geminiFailure = $result['error_code'] ?? null;
                if ($geminiFailure === null || ! \App\Services\GenerationErrorCatalog::retryable($geminiFailure)) {
                    $cache['gemini'] = $result['segments'] ?? [];
                    $this->save($clip, $jobId, $cache);
                }
            }

            if (! isset($cache['mms'])) {
                $mms = $this->mms($wave, $directory, $lines, (string) $clip->language);
                if ($mms !== null) {
                    $cache['mms'] = $mms;
                    unset($cache['cues']);
                    $this->save($clip, $jobId, $cache);
                }
            }
            $cues = $this->merge($lines, $cache, $duration);
            if (! $cues) {
                throw new \RuntimeException($geminiFailure ?? 'alignment_failed');
            }

            return $cues;
        } finally {
            $lock->release();
        }
    }

    private function merge(array $lines, array $cache, float $duration): array
    {
        return LyricTiming::merge($lines, $cache['gemini'] ?? [], $cache['mms'] ?? [], $duration,
            (int) config('reels.word_lead_ms'));
    }

    private static function tokens(mixed $value): ?int
    {
        return is_int($value) && $value >= 0 && $value <= 2147483647 ? $value : null;
    }

    private static function estimatedProviderCost(array $result, string $requestedModel): ?float
    {
        // Standard paid rates per million tokens, from Google Gemini API pricing.
        // Model aliases need a reported version before a rate can be assigned.
        [$textRate, $audioRate, $outputRate] = match ($result['model_version'] ?? $requestedModel) {
            'gemini-2.5-flash' => [0.30, 1.00, 2.50],
            'gemini-2.5-flash-lite' => [0.10, 0.30, 0.40],
            'gemini-3-flash-preview' => [0.50, 1.00, 3.00],
            'gemini-3.5-flash-lite' => [0.30, 0.30, 2.50],
            default => [null, null, null],
        };
        $input = self::tokens($result['prompt_tokens'] ?? null);
        $output = self::tokens($result['output_tokens'] ?? null);
        if ($textRate === null || $input === null || $output === null || empty($result['prompt_modalities'])) {
            return null;
        }
        $audio = 0;
        $total = 0;
        foreach ($result['prompt_modalities'] as $part) {
            $count = self::tokens($part['token_count'] ?? null);
            if ($count === null) {
                return null;
            }
            $total += $count;
            if ($part['modality'] === 'AUDIO') {
                $audio += $count;
            }
        }

        return $total === $input
            ? round((($input - $audio) * $textRate + $audio * $audioRate
                + ($output + (self::tokens($result['thinking_tokens'] ?? null) ?? 0)) * $outputRate) / 1_000_000, 6)
            : null;
    }

    private function save(Clip $clip, string $jobId, array $cache): void
    {
        if (! AccountWriteGuard::generationOutput($jobId, static function () use ($clip, $cache) {
            $current = Clip::query()->whereKey($clip->getKey())->lockForUpdate()->firstOrFail();
            $current->update(['ai_metadata' => [...($current->ai_metadata ?? []), self::KEY => $cache]]);
        })) {
            throw new \RuntimeException('Lyric alignment no longer has an active job.');
        }
    }

    public function section(string $audio, string $directory, array $lines, string $language, int $index, float $duration, ?int $through = null): array
    {
        $wave = $directory.'/align.wav';
        $this->run(['/usr/bin/ffmpeg', '-v', 'error', '-nostdin', '-y', '-i', $audio, '-vn',
            '-ac', '1', '-ar', '16000', '-c:a', 'pcm_s16le', $wave], 20);
        $cues = array_column($this->mms($wave, $directory, $lines, $language) ?? [], null, 'line_id');
        return self::span($cues, count($lines), $index, $through ?? $index, $duration);
    }

    public static function span(array $cues, int $count, int $first, int $last, float $duration): array
    {
        for ($id = $first+1; $id <= $last+1; $id++) {
            if (!isset($cues[$id]) || $cues[$id]['end'] <= $cues[$id]['start']) {
                throw new \RuntimeException('Missing line timing');
            }
        }
        while ($cues[$last+1]['end'] - $cues[$first+1]['start'] < 10) {
            $left = $first>0 && isset($cues[$first]);
            $right = $last+1<$count && isset($cues[$last+2]);
            if (!$left && !$right) break;
            if ($right && (!$left || $cues[$last+2]['end'] - $cues[$last+1]['end']
                <= $cues[$first+1]['start'] - $cues[$first]['start'])) {
                $last++;
            } else {
                $first--;
            }
        }
        $start = max(0, $cues[$first+1]['start'] - 0.35, $cues[$first]['end'] ?? 0);
        $end = min($duration, $cues[$last+1]['end'] + 0.35, $cues[$last+2]['start'] ?? $duration);
        if ($end - $start < 0.5) {
            throw new \RuntimeException('Invalid section');
        }

        return compact('start','end','first','last');
    }

    private function mms(string $wave, string $directory, array $lines, string $language): ?array
    {
        $runtime = rtrim((string) config('reels.mms_runtime'), '/');
        $input = $directory.'/mms-input.json';
        $output = $directory.'/mms-output.json';
        file_put_contents($input, json_encode(['lines' => $lines, 'language' => $language], JSON_THROW_ON_ERROR));
        try {
            $process = LocalProcess::env(['PYTHONDONTWRITEBYTECODE' => '1', 'TMPDIR' => $directory])
                ->quietly()->timeout(85)->run([$runtime.'/venv/bin/python', resource_path('reels/mms-align.py'),
                    $runtime, $wave, $input, $output]);
        } catch (\Illuminate\Process\Exceptions\ProcessTimedOutException) {
            return null;
        }

        return $process->successful() && is_readable($output) ? json_decode(file_get_contents($output), true) : null;
    }

    private function run(array $command, int $timeout): void
    {
        $process = new Process($command, env: ['PYTHONDONTWRITEBYTECODE' => '1']);
        $process->setTimeout($timeout);
        $process->disableOutput();
        $process->run();
        if (! $process->isSuccessful()) {
            throw new \RuntimeException('Local lyric alignment preparation failed.');
        }
    }
}
