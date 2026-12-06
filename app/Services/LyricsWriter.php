<?php

namespace App\Services;

use App\Models\User;
use App\Services\AI\AIUsageTracker;
use App\Services\AI\LyricsProviderInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

final class LyricsWriter
{
    public function __construct(
        private readonly AdminSettingsService $settings,
        private readonly LyricsProviderInterface $provider,
        private readonly LyricsPromptService $prompts,
        private readonly LyricsOutputValidator $validator,
        private readonly AIUsageTracker $usage,
        private readonly ProductAnalytics $analytics,
    ) {}

    public function write(User $user, array $input): array
    {
        if (! $this->settings->lyricsEnabled()) return $this->failure('lyrics_disabled', 403);
        $provider = $this->settings->lyricsProvider($input['language']);
        $model = (string) $this->settings->get('lyrics_model', 'gemini-flash-latest');
        if ($provider !== 'gemini' || ! preg_match('/\Agemini-[a-zA-Z0-9._-]{1,90}\z/', $model)) return $this->failure('lyrics_disabled');
        $budget = $this->settings->lyricsTimeout((int) $input['song_length']);
        $lock = Cache::lock('lyrics-writing:'.$user->id, $budget + AdminSettingsService::LYRICS_TIMEOUT_MARGIN);
        if (! $lock->get()) return $this->failure('lyrics_busy', 429);
        $id = (string) Str::uuid();
        $properties = ['generation_type' => 'lyrics', 'provider' => $provider, 'language' => $input['language']];
        $event = fn ($name) => $this->analytics->capture($name, $user->id, $id.':'.$name, now()->toIso8601String(), $properties);
        try {
            $event('lyrics_write_requested');
            $deadline = microtime(true) + $budget;
            $code = 'timeout';
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $started = microtime(true);
                $remaining = $deadline - $started;
                if ($remaining < 0.1) break;
                try {
                    $result = $this->provider->write($this->prompts->build($input, $attempt === 1), $model, min($remaining / (3 - $attempt), max(1, $budget / 3 - 1)));
                } catch (Throwable $error) {
                    \Illuminate\Support\Facades\Log::warning('Lyrics generation failed unexpectedly', [
                        'code' => 'unexpected_error', 'exception' => class_basename($error),
                        'source' => basename($error->getFile()).':'.$error->getLine(),
                    ]);
                    $result = ['status' => 'error', 'error_code' => 'unexpected_error'];
                }
                $text = ($result['status'] ?? '') === 'success' ? $this->validator->clean((string) ($result['text'] ?? ''), $input['language'], (int) $input['song_length']) : null;
                $status = $text !== null ? 'success' : (($result['status'] ?? '') === 'timeout' ? 'timeout' : 'error');
                $code = ($result['status'] ?? '') === 'success' || ($result['error_code'] ?? null) === 'validation_failure'
                    ? 'invalid_lyrics' : GenerationErrorCatalog::code($result['error_code'] ?? null);
                $this->usage->track([
                    'user_id' => $user->id, 'provider' => $provider, 'model' => $model, 'capability' => 'lyrics',
                    'attempt_number' => $attempt + 1,
                    'finish_reason' => $result['finish_reason'] ?? null,
                    'thinking_tokens' => $this->tokens($result['thinking_tokens'] ?? null),
                    'prompt_tokens' => $this->tokens($result['prompt_tokens'] ?? null), 'output_tokens' => $this->tokens($result['output_tokens'] ?? null),
                    'latency_ms' => (int) round((microtime(true) - $started) * 1000), 'status' => $status,
                    'error_code' => $text !== null ? null : $code,
                ]);
                if ($text !== null) {
                    $event('lyrics_write_succeeded');
                    return ['status' => 200, 'lyrics' => $text];
                }
                $delay = $attempt === 0 ? 150_000 : 400_000;
                if ($attempt === 2 || (! GenerationErrorCatalog::retryable($code) && ! ($code === 'invalid_lyrics' && $attempt === 0))
                    || microtime(true) + $delay / 1_000_000 >= $deadline) {
                    break;
                }
                usleep($delay);
            }
            $event('lyrics_write_failed');
            return $this->failure($code);
        } finally {
            $lock->release();
        }
    }

    private function tokens(mixed $value): ?int
    {
        return is_int($value) && $value >= 0 ? min($value, 2147483647) : null;
    }

    private function failure(string $code, int $status = 503): array
    {
        return ['status' => $status, 'error_code' => $code, 'message' => GenerationErrorCatalog::user($code, 'lyrics'), 'help_url' => GenerationErrorCatalog::helpUrl($code)];
    }
}
