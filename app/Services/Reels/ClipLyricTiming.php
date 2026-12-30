<?php

namespace App\Services\Reels;

use App\Models\Clip;
use App\Services\StudioAccess;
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

    // Unconfirmed source lines are candidates for listening, never a guessed playback order.
    public static function reelLines(Clip $clip, ?array $known = null): array
    {
        return ($known ?? LyricTiming::lines(self::lyrics($clip)))
            ?: LyricTiming::lines((string) ($clip->ai_metadata['shortened_song']['lyrics'] ?? ''))
            ?: LyricTiming::lines((string) $clip->lyrics_input);
    }

    public function resolve(Clip $clip, string $assetId, string $jobId, string $audio, string $directory, float $duration, bool $allowProvider = true, ?array $editLines = null): array
    {
        $known = LyricTiming::lines(self::lyrics($clip));
        $listen = $editLines !== null || !$known;
        $lines = $editLines ?? self::reelLines($clip, $known);
        if (! $lines) {
            throw new \RuntimeException('No known lyrics for Lyric Wave.');
        }
        if ($editLines===null && $clip->user?->isAdmin()) {
            $asset=$clip->mediaAssets()->whereKey($assetId)->where('is_primary',true)->first();
            $job=$asset ? $clip->generationJobs()->find($asset->generation_job_id) : null;
            if ($job && isset($job->request_metadata['studio_audit'])) {
                $take=\App\Services\SongTakes::snapshot($clip,$asset,$job);
                $cues=$take['timeline']??[];
                $digest=$take['local_sha256']??$take['native_sha256']??null;
                if ($digest && $cues && \App\Services\SingingTiming::complete($lines,$cues)
                    && end($cues)['end']<=$duration && hash_equals($digest,hash_file('sha256',$audio))) return $cues;
            }
        }
        $signature = hash('sha256', json_encode([$assetId, $clip->language, $lines, round($duration, 3)], JSON_THROW_ON_ERROR));
        $lock = Cache::lock('reel-lyric-timing:'.$clip->getKey(), 310);
        if (! $lock->get()) {
            throw new \RuntimeException('Lyric alignment is already running.');
        }

        try {
            $cache = $clip->refresh()->ai_metadata[self::KEY] ?? [];
            $cache = ($cache['signature'] ?? null) === $signature ? $cache : ['signature' => $signature];
            if ($listen) {
                if ($editLines === null) {
                    if (!empty($cache['reel_checked_v2'])) {
                        return $this->merge($lines,['mms'=>$cache['reel_checked_v2']],$duration);
                    }
                    if (!empty($cache['heard']) && !empty($cache['gemini'])) {
                        // Earlier listeners supplied a candidate order only. Discard every timestamp.
                        $wave = $this->wave($audio,$directory);
                        return $this->checkReel($clip,$jobId,$cache,$lines,$duration,$wave,$directory,
                            array_column($cache['gemini'],'line_id'),[]);
                    }
                } elseif (!empty($cache['edit_confirmed']) && !empty($cache['heard'])
                    && ($cues = $this->merge($lines,$cache,$duration))
                    && count($cues) === count($cache['gemini'] ?? [])) {
                    return $cues;
                }
                $cache = array_intersect_key($cache,array_flip(['signature','reel_checked_v2']));
                $allowProvider = true;
            } elseif (!$this->merge($lines,$cache,$duration) && StudioAccess::enabled($clip->user)) {
                $asset = $clip->mediaAssets()->where('type','song_audio')->find($assetId);
                $song = $asset ? $clip->generationJobs()->find($asset->generation_job_id) : null;
                if ($song && ($song->request_metadata['effective_model'] ?? '') === 'lyria-4') {
                    try {
                        $take = \App\Services\SongTakes::snapshot($clip,$asset,$song);
                        $plan = decrypt($take['edit'])['plan'] ?? '';
                        $cues = self::sungLines($lines,$plan,$duration,
                            ($song->request_metadata['style'] ?? '') === \App\Services\Pashto\OpenMusic::MANGAY);
                        if ($cues) return $cues;
                    } catch (\Throwable) {
                        // Older recordings may not have an editing plan. Use normal alignment.
                    }
                }
            }
            if (! $allowProvider) {
                $cues = $this->merge($lines, $cache, $duration);
                if ($cues) {
                    return $cues;
                }
            }
            if (($allowProvider && ! isset($cache['gemini'])) || ! isset($cache['mms'])) {
                $wave = $this->wave($audio,$directory);
            }

            $geminiFailure = null;
            if ($allowProvider && ! isset($cache['gemini'])) {
                $model = (string) app(AdminSettingsService::class)->get('lyrics_model', 'gemini-flash-latest');
                $started = hrtime(true);
                $result = app(GeminiLyricsProvider::class)->alignKnownLyrics($wave, $lines, $model, $duration, 65, $listen, $editLines !== null);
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
                if ($listen) {
                    $segments = $result['segments'] ?? [];
                    if ($result['status'] !== 'success' || !$segments) {
                        if ($editLines === null && str_starts_with($result['error_code'] ?? '', 'alignment_invalid')) {
                            return $this->checkReel($clip,$jobId,$cache,$lines,$duration,$wave,$directory,[],[]);
                        }
                        throw new \RuntimeException('alignment_failed');
                    }
                    if ($editLines === null) {
                        return $this->checkReel($clip,$jobId,$cache,$lines,$duration,$wave,$directory,
                            array_column($segments,'line_id'),array_column($segments,'start'));
                    }
                    $cache['gemini'] = $segments;
                    $cache['heard'] = true;
                    $cache['edit_confirmed'] = true;
                    $cues = $this->merge($lines, $cache, $duration);
                    if (count($cues) !== count($segments)) throw new \RuntimeException('alignment_failed');
                    if (!$known) $this->save($clip, $jobId, $cache);
                    return $cues;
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

    public static function sungLines(array $lines, string $plan, float $duration, bool $mangay = false): array
    {
        $segments = [];
        foreach (preg_split('/\R/u',$plan) as $row) {
            if (!preg_match('/^\s*\[?(\d+):([0-5]\d(?:\.\d+)?)\s*(?:-|–|-->)\s*(\d+):([0-5]\d(?:\.\d+)?)\]?\s+(.+)$/u',$row,$m)) continue;
            $line = $lines[count($segments)] ?? null;
            if (!$line) continue;
            if ($mangay) {
                $key = static fn ($s) => trim(preg_replace('/[\p{M}\p{P}ـ]/u', '', $s));
                if ($key($m[5]) !== $key($line['text'])) continue;
            } elseif (trim($m[5]) !== $line['text']) continue;
            $start = 60*$m[1]+$m[2];
            $end = 60*$m[3]+$m[4];
            if ($start < ($last ?? 0) || $end <= $start || $end > $duration) return [];
            $segments[] = ['line_id'=>$line['id'],'start'=>$start,'end'=>$end];
            $last = $end;
        }
        if (!$segments || count($lines) !== count($segments)) return [];
        return array_map(fn ($cue)=>[...$cue,'source'=>'song'],LyricTiming::merge($lines,$segments,[],$duration));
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
        $cues = $this->lineTimes($audio,$directory,$lines,$language);
        return self::span($cues, count($lines), $index, $through ?? $index, $duration);
    }

    public function lineTimes(string $audio, string $directory, array $lines, string $language): array
    {
        $wave = $directory.'/align.wav';
        $this->run(['/usr/bin/ffmpeg', '-v', 'error', '-nostdin', '-y', '-i', $audio, '-vn',
            '-ac', '1', '-ar', '16000', '-c:a', 'pcm_s16le', $wave], 20);
        return array_column($this->mms($wave, $directory, $lines, $language) ?? [], null, 'line_id');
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

    private function wave(string $audio, string $directory): string
    {
        $wave = $directory.'/align.wav';
        $this->run(['/usr/bin/ffmpeg', '-v', 'error', '-nostdin', '-y', '-i', $audio, '-vn',
            '-ac', '1', '-ar', '16000', '-c:a', 'pcm_s16le', $wave], 12);
        return $wave;
    }

    private function checkReel(Clip $clip, string $jobId, array $cache, array $lines, float $duration,
        string $wave, string $directory, array $occurrences, array $onsets): array
    {
        $checked = $this->mms($wave,$directory,$lines,$clip->language,compact('occurrences','onsets'));
        $cues = $this->merge($lines,['mms'=>$checked ?? []],$duration);
        if (!$cues || count($cues) !== count($checked)) {
            throw new \RuntimeException('alignment_failed');
        }
        $cache['reel_checked_v2'] = $checked;
        $this->save($clip,$jobId,$cache);
        return $cues;
    }

    private function mms(string $wave, string $directory, array $lines, string $language, array $performance = []): ?array
    {
        $runtime = rtrim((string) config('reels.mms_runtime'), '/');
        $input = $directory.'/mms-input.json';
        $output = $directory.'/mms-output.json';
        file_put_contents($input, json_encode(['lines' => $lines, 'language' => $language, ...$performance], JSON_THROW_ON_ERROR));
        try {
            $process = LocalProcess::env(['PYTHONDONTWRITEBYTECODE' => '1', 'TMPDIR' => $directory])
                ->quietly()->timeout($performance ? 125 : 85)->run([$runtime.'/venv/bin/python', resource_path('reels/mms-align.py'),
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
