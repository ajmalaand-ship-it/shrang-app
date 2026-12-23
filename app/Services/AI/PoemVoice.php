<?php

namespace App\Services\AI;

use App\Models\MusicLabSong;
use App\Services\AudioValidationService;
use App\Services\Pashto\SingingPipeline;
use App\Services\Pashto\SongShape;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

final class PoemVoice
{
    public const MODEL = 'gemini-3.8-flash-tts';
    public const LANGUAGES = ['ps' => 'Pashto', 'fa_af' => 'Dari (Afghanistan)', 'fa_ir' => 'Farsi (Iran)'];
    public const VOICES = ['Algenib' => 'deep', 'Achernar' => 'soft'];

    // Standard pricing. One audio token costs as much as 18 text tokens.
    public static function quote(int $units): array
    {
        $promo = now('UTC')->year < 2027;

        return [
            'micro_usd' => $promo ? (int) ceil($units / 2) : $units,
            'reference' => 'https://aistudio.google.com/docs/models/gemini-3.8-flash-tts#pricing;unit=text-equivalent-token;micro_usd='.($promo ? '0.5' : '1'),
        ];
    }

    public static function units(array $input): int
    {
        $text = (int) ceil(mb_strlen($input['lyrics'].$input['direction']) / 2);

        return $text + $input['seconds'] * 25 * 18;
    }

    public static function price(int $units): string
    {
        return '$'.number_format(self::quote($units)['micro_usd'] / 1_000_000, 6);
    }

    public static function details(MusicLabSong $song): ?array
    {
        if ($song->legacy_clip_id || str_ends_with((string) $song->storage_key, '.mp3')) {
            return null;
        }
        $disk = Storage::disk(config('media.private_disk'));
        $path = "admin/music-lab/{$song->id}.voice";
        try {
            return $disk->exists($path) ? Crypt::decrypt($disk->get($path)) : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function archive(MusicLabSong $song, array $details): void
    {
        $disk = Storage::disk(config('media.private_disk'));
        if (!$disk->put("admin/music-lab/{$song->id}.voice", Crypt::encrypt($details), 'private')) {
            throw new RuntimeException('Voice archive unavailable.');
        }
    }

    private function prepareText(MusicLabSong $song): string
    {
        // The 60-second preparation enables the full spoken letter rules without shortening.
        $prepared = app(SingingPipeline::class)->prepare($song->source, 60, '', null,
            ['user_id' => $song->admin_id], language: $song->language, enforceMinimum: true);
        $text = $prepared['lyrics'];
        if ($song->language === 'ps') {
            // Undo only the two labels inserted by SongShape::apply, never an authored line.
            $text = preg_replace('/\A\[Verse\]\n/', '', $text);
            $text = preg_replace('/^\[Chorus\]\n/m', '', $text, 1);
            if (SongShape::apply($text, 60) !== $prepared['lyrics']) {
                throw new RuntimeException('Unexpected section format.');
            }
        }
        if (!preg_match('/[\x{064B}-\x{0652}]/u', $text)) {
            throw new RuntimeException('Missing pronunciation marks.');
        }

        return $text;
    }

    public function generate(MusicLabSong $song, array $input): MusicLabSong
    {
        // Narration uses a transient recording and never creates a member entry in Admin history.
        $file = "admin/music-lab/{$song->id}.wav";
        $details = ['estimate' => self::price(self::units($input)), 'marked' => $input['text_mode'] === 'marked'];
        $reason = 'voice_config';
        $started = null;
        $tokens = $output = $seconds = null;
        try {
            $key = config('ai.gemini.api_key');
            if (blank($key)) {
                throw new RuntimeException();
            }
            $text = $song->source;
            if ($details['marked']) {
                $reason = 'voice_marks';
                $text = $this->prepareText($song);
            }
            $payload = [
                'model' => self::MODEL, 'store' => false,
                'input' => [['type' => 'user_input', 'content' => [[
                    'type' => 'text', 'text' => $text,
                    'annotations' => [['type' => 'speech_metadata', 'style' => $input['direction']]],
                ]]]],
                'response_format' => ['type' => 'audio'],
                'generation_config' => ['speech_config' => [['voice' => $input['voice']]]],
            ];
            $reason = 'voice_request';
            $response = app(ProviderExposure::class)->invoke($song->exposure_key, 'gemini_tts', self::MODEL,
                self::units($input), function () use ($song, $payload, $key, &$details, &$started) {
                    $details['request'] = $payload;
                    $this->archive($song, $details);
                    if (self::details($song) !== $details) {
                        throw new RuntimeException('Voice archive verification failed.');
                    }

                    return function () use ($payload, $key, &$started) {
                        $started = hrtime(true);

                        return Http::withHeaders(['x-goog-api-key' => $key])->withoutRedirecting()
                            ->connectTimeout(8)->timeout(240)
                            ->post('https://generativelanguage.googleapis.com/v1beta/interactions', $payload);
                    };
                });
            if (!$response->successful() || $response->json('status') !== 'completed') {
                $details['http'] = $response->status();
                throw new RuntimeException();
            }
            $tokens = $response->json('usage.total_input_tokens');
            $output = $response->json('usage.total_output_tokens');
            $audio = collect($response->json('steps'))->where('type', 'model_output')->pluck('content')
                ->collapse()->last(fn ($part) => ($part['type'] ?? '') === 'audio');
            $reason = 'audio';
            $bytes = app(AudioValidationService::class)->decode($audio['data'] ?? '');
            $disk = Storage::disk(config('media.private_disk'));
            if (!$bytes || !str_starts_with($bytes, 'RIFF') || substr($bytes, 8, 4) !== 'WAVE'
                || !$disk->put($file, $bytes, 'private')) {
                throw new RuntimeException();
            }
            $probe = new Process(['/usr/bin/ffprobe', '-v', 'error', '-f', 'wav', '-show_entries',
                'format=duration', '-of', 'csv=p=0', $disk->path($file)]);
            $probe->setTimeout(15)->mustRun();
            $seconds = (float) trim($probe->getOutput());
            if ($seconds <= 0) {
                throw new RuntimeException();
            }
            $details['estimated'] = !is_int($tokens) || !is_int($output);
            $units = (is_int($tokens) ? $tokens : (int) ceil(mb_strlen($text.$input['direction']) / 2))
                + 18 * (is_int($output) ? $output : (int) ceil($seconds * 25));
            $details['cost'] = self::price($units);
            $this->archive($song, $details);
            $song->fill(['storage_key' => $file, 'checksum' => hash('sha256', $bytes),
                'measured_seconds' => max(1, (int) round($seconds)), 'status' => ($input['music'] ?? 'none') === 'none' ? 'ready' : 'pending']);
            if ($song->exists) {
                $song->save();
            }
        } catch (Throwable) {
            if ($started === null) {
                unset($details['request']);
            }
            $details['error'] = $reason;
            $song->fill(['status' => 'failed', 'storage_key' => null]);
            if ($song->exists) {
                $song->save();
            }
            try {
                Storage::disk(config('media.private_disk'))->delete($file);
                $this->archive($song, $details);
            } catch (Throwable) {
                // Keep the failure state even when private storage itself is unavailable.
            }
        } finally {
            if ($started !== null) {
                app(AIUsageTracker::class)->track([
                    'user_id' => $song->admin_id, 'provider' => 'gemini_tts', 'model' => self::MODEL,
                    'provider_exposure_key' => $song->exposure_key, 'capability' => 'voice',
                    'status' => $song->storage_key ? 'success' : 'error',
                    'latency_ms' => (int) ((hrtime(true) - $started) / 1e6),
                    'prompt_tokens' => $tokens, 'output_tokens' => $output,
                    'duration_seconds' => $seconds ? (int) round($seconds) : null,
                ]);
            }
        }

        return $song;
    }
}
