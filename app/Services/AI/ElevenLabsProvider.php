<?php

namespace App\Services\AI;

use App\Models\User;
use App\Models\MusicLabSong;
use App\Services\PromptService;
use App\Services\SongVoices;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use InvalidArgumentException;
use Throwable;

final class ElevenLabsProvider implements AIProviderInterface
{
    public const MODEL = 'music_v2_5';
    public const HELPER_TRIAL = 11;
    public const SECONDS = [30, 30, 30, 30, 30, 30, 30, 300, 300, 30];

    public function generateMusic(array $params): array
    {
        $failure = ['status' => 'failed', 'provider' => 'elevenlabs'];
        $slot = $params['trial_slot'] ?? null;
        $helper = $slot === self::HELPER_TRIAL && ($params['language'] ?? null) === 'ps';
        $key = config('ai.elevenlabs.api_key');
        if (!app()->runningInConsole() || !is_int($slot) || (!$helper && !isset(self::SECONDS[$slot]))
            || !is_string($key) || trim($key) === ''
            || !User::whereKey($params['user_id'] ?? '')->where('role', 'admin')
                ->where('is_active', true)->whereNull('deletion_started_at')->exists()) {
            return $failure + ['error' => 'trial_blocked', 'provider_request_blocked' => true];
        }

        $seconds = $helper ? 30 : self::SECONDS[$slot];
        // A slot, including a timeout or refusal, may dispatch only once across all runs.
        $identity = hash('sha256', 'elevenlabs:step6:'.$slot);
        try {
            $payload = $helper
                ? ['model_id' => self::MODEL, 'composition_plan' => app(ElevenLabsHelper::class)->shortPlan($params)]
                : $this->composition($params, $seconds);
        } catch (Throwable) {
            return $failure + ['error' => 'trial_blocked', 'provider_request_blocked' => true];
        }

        return $this->send($identity, $seconds, $payload);
    }

    public function lab(MusicLabSong $song, array $plan): array
    {
        abort_unless($song->exists && $song->status === 'pending' && isset(ElevenLabsHelper::LAB_LANGUAGES[$song->language])
            && $song->legacy_clip_id === null && $song->admin_id === auth()->id()
            && auth()->user()?->isAdmin() && auth()->user()->is_active, 403);

        return $this->send($song->exposure_key, $song->seconds, [
            'model_id' => self::MODEL, 'composition_plan' => $plan,
        ]);
    }

    private function send(string $identity, int $seconds, array $payload): array
    {
        $key = config('ai.elevenlabs.api_key');
        $failure = ['status' => 'failed', 'provider' => 'elevenlabs'];
        if (!is_string($key) || trim($key) === '') {
            return $failure + ['error' => 'trial_blocked', 'provider_request_blocked' => true];
        }
        $started = hrtime(true);
        $sent = false;
        try {
            $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $response = app(ProviderExposure::class)->invoke($identity, 'elevenlabs', self::MODEL, $seconds,
                function () use ($key, $body, $identity, &$sent) {
                    // Prepare only after the ledger has exclusively reserved this attempt.
                    $path = self::archivePath($identity);
                    $disk = Storage::disk(config('media.private_disk'));
                    if ($disk->exists($path) || !$disk->put($path, Crypt::encryptString($body), 'private')
                        || self::requestJson($identity) !== $body) {
                        throw new RuntimeException('Music request could not be archived.');
                    }

                    return function () use ($key, $body, &$sent) {
                        $sent = true;
                        return Http::withoutRedirecting()->connectTimeout(15)->timeout(600)
                            ->withHeaders(['xi-api-key' => $key])->accept('audio/mpeg')
                            ->withBody($body, 'application/json')
                            ->post('https://api.elevenlabs.io/v1/music?output_format=mp3_44100_128');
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
            return $failure + $meta + ['error' => $code, 'diagnostic' => MusicLabFailure::provider($response)];
        }

        return $meta + ['status' => 'done', 'provider' => 'elevenlabs', 'audio_data' => base64_encode($response->body())];
    }

    private static function archivePath(string $identity): string
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $identity)) {
            throw new InvalidArgumentException('Invalid music request identity.');
        }

        return 'admin/elevenlabs/requests/'.$identity.'.json.enc';
    }

    public static function hasRequest(string $identity): bool
    {
        return Storage::disk(config('media.private_disk'))->exists(self::archivePath($identity));
    }

    public static function requestJson(string $identity): string
    {
        abort_unless(app()->runningInConsole() || (auth()->user()?->isAdmin() && auth()->user()->is_active), 403);
        $encrypted = Storage::disk(config('media.private_disk'))->get(self::archivePath($identity));

        return Crypt::decryptString($encrypted);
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
