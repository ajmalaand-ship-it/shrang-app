<?php

namespace App\Services\AI;

use App\Models\User;
use App\Services\PromptService;
use App\Services\SongVoices;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Throwable;

final class ElevenLabsProvider implements AIProviderInterface
{
    public const MODEL = 'music_v2_5';
    public const SECONDS = [30, 30, 30, 30, 30, 30, 30, 300, 300, 30];

    public function generateMusic(array $params): array
    {
        $failure = ['status' => 'failed', 'provider' => 'elevenlabs'];
        $slot = $params['trial_slot'] ?? null;
        $key = config('ai.elevenlabs.api_key');
        if (!app()->runningInConsole() || !is_int($slot) || !isset(self::SECONDS[$slot])
            || !is_string($key) || trim($key) === ''
            || !User::whereKey($params['user_id'] ?? '')->where('role', 'admin')
                ->where('is_active', true)->whereNull('deletion_started_at')->exists()) {
            return $failure + ['error' => 'trial_blocked', 'provider_request_blocked' => true];
        }

        $seconds = self::SECONDS[$slot];
        // A slot, including a timeout or refusal, may dispatch only once across all runs.
        $identity = hash('sha256', 'elevenlabs:step6:'.$slot);
        $started = hrtime(true);
        $sent = false;
        try {
            $payload = $this->composition($params, $seconds);
            $response = app(ProviderExposure::class)->invoke($identity, 'elevenlabs', self::MODEL, $seconds,
                function () use ($key, $payload, &$sent) {
                    return function () use ($key, $payload, &$sent) {
                        $sent = true;
                        return Http::withoutRedirecting()->connectTimeout(15)->timeout(600)
                            ->withHeaders(['xi-api-key' => $key])->accept('audio/mpeg')
                            ->post('https://api.elevenlabs.io/v1/music?output_format=mp3_44100_128', $payload);
                    };
                });
        } catch (Throwable) {
            if (!$sent) {
                return $failure + ['error' => 'trial_blocked', 'provider_request_blocked' => true];
            }
            $response = null;
        }
        $credits = $response?->header('character-cost');
        $meta = [
            'model' => self::MODEL, 'provider_exposure_key' => $identity,
            'duration_seconds' => $seconds, 'latency_ms' => (int) ((hrtime(true) - $started) / 1e6),
            'credits' => is_numeric($credits) ? (float) $credits : null,
            'http_status' => $response?->status(),
        ];
        if (!$response?->successful() || !str_starts_with((string) $response->header('Content-Type'), 'audio/')) {
            $reason = $response?->json('detail.status') ?? $response?->json('detail.code');
            $code = match (true) {
                !$response => 'transport_error',
                is_string($reason) && preg_match('/copyright|moderation|prohibited|blocked|restricted|policy/i', $reason) === 1 => 'refused',
                default => 'provider_error',
            };
            return $failure + $meta + ['error' => $code];
        }

        return $meta + ['status' => 'done', 'provider' => 'elevenlabs', 'audio_data' => base64_encode($response->body())];
    }

    private function composition(array $params, int $seconds): array
    {
        $language = $params['language'];
        $lines = preg_split('/\R/u', trim($params['lyrics']));
        if (!$lines || trim($params['lyrics']) === '' || max(array_map('mb_strlen', $lines)) > 200) {
            throw new InvalidArgumentException();
        }
        $languageName = match ($language) {
            'ps' => 'Pashto', 'fa_af' => 'Kabuli Dari', 'ur' => 'Urdu', 'ar' => 'Arabic', 'en' => 'English',
        };
        $voice = SongVoices::normalize($params['voice'] ?? null);
        $styles = app(PromptService::class)->getStylesForLanguage($language);
        $style = $params['style'] ?? '';
        $directions = array_values(array_filter([
            $languageName.' vocals', $styles[$style] ?? $style,
            SongVoices::PROMPTS[$voice] ?? (in_array($voice, ['male','female'], true) ? "$voice vocal, $voice singer, $voice voice" : null),
            'natural native pronunciation', 'clear diction', 'expressive singing', 'balanced accompaniment', 'studio production',
        ]));
        $length = $seconds * 1000;
        $count = (int) max(ceil($length / 120000), ceil(count($lines) / 30));
        if ($count * 3000 > $length || $count > count($lines)) {
            throw new InvalidArgumentException();
        }
        $chunks = [];
        for ($i = 0; $i < $count; $i++) {
            $start = intdiv($i * count($lines), $count);
            $end = intdiv(($i + 1) * count($lines), $count);
            $chunks[] = [
                'text' => implode("\n", array_slice($lines, $start, $end - $start)),
                'duration_ms' => intdiv(($i + 1) * $length, $count) - intdiv($i * $length, $count),
                'positive_styles' => $directions,
            ];
        }

        return ['model_id' => self::MODEL, 'composition_plan' => ['chunks' => $chunks]];
    }

    public function generateBed(array $params): array
    {
        return ["status" => "skipped", "provider" => $this->providerName()];
    }

    public function processLyrics(array $params): array
    {
        return ["status" => "skipped", "provider" => $this->providerName()];
    }

    public function generateCover(array $params): array
    {
        return ["status" => "skipped", "provider" => $this->providerName()];
    }

    public function providerName(): string
    {
        return "elevenlabs";
    }
}
