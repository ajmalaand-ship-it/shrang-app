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
        $model = app(LyricsWriterSettings::class)->model();
        if ($provider !== 'gemini' || ! preg_match('/\Agemini-[a-zA-Z0-9._-]{1,90}\z/', $model)) return $this->failure('lyrics_disabled');
        $fallback = LyricsWriterSettings::BACKUP;
        $models = $model === $fallback ? [$fallback, $fallback, $fallback] : [$model, $fallback];
        $failures = [];
        $length = (int) $input['song_length'];
        $budget = $this->settings->lyricsTimeout($length);
        $backupBudget = min([30 => 10, 60 => 13, 180 => 16][$length], $budget / 2);
        $lock = Cache::lock('lyrics-writing:'.$user->id, $budget + AdminSettingsService::LYRICS_TIMEOUT_MARGIN);
        if (! $lock->get()) return $this->failure('lyrics_busy', 429);
        $id = (string) Str::uuid();
        $properties = ['generation_type' => 'lyrics', 'provider' => $provider, 'language' => $input['language']];
        $event = fn ($name) => $this->analytics->capture($name, $user->id, $id.':'.$name, now()->toIso8601String(), $properties);
        try {
            $event('lyrics_write_requested');
            $deadline = microtime(true) + $budget;
            $code = 'timeout';
            foreach ($models as $attempt => $attemptModel) {
                $started = microtime(true);
                $remaining = $deadline - $started;
                if ($remaining < 0.1) break;
                try {
                    $timeout = $model === $fallback
                        ? min($remaining / (count($models) - $attempt), max(1, $budget / count($models) - 1))
                        : min($remaining, $attemptModel !== $model ? $backupBudget : $budget - $backupBudget - 1);
                    $result = $this->provider->write($this->prompts->build($input, $code === 'invalid_lyrics'), $attemptModel, $timeout);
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
                $latencyMs = (int) round((microtime(true) - $started) * 1000);
                \Illuminate\Support\Facades\Log::info('Lyrics writer attempt completed', [
                    'request_id' => $id, 'model' => $attemptModel, 'attempt' => $attempt + 1,
                    'status' => $status, 'http_status' => $result['http_status'] ?? null,
                    'provider_status' => $result['provider_status'] ?? null,
                    'finish_reason' => $result['finish_reason'] ?? null, 'latency_ms' => $latencyMs,
                    'seconds' => round($latencyMs / 1000, 3), 'backup_used' => $attemptModel !== $model,
                    'error_code' => $text === null ? $code : null,
                ]);
                $this->usage->track([
                    'user_id' => $user->id, 'provider' => $provider, 'model' => $attemptModel, 'capability' => 'lyrics',
                    'attempt_number' => $attempt + 1,
                    'finish_reason' => $result['finish_reason'] ?? null,
                    'thinking_tokens' => $this->tokens($result['thinking_tokens'] ?? null),
                    'prompt_tokens' => $this->tokens($result['prompt_tokens'] ?? null), 'output_tokens' => $this->tokens($result['output_tokens'] ?? null),
                    'latency_ms' => $latencyMs, 'status' => $status,
                    'error_code' => $text !== null ? null : $code,
                ]);
                if ($text !== null) {
                    $event('lyrics_write_succeeded');
                    return ['status' => 200, 'lyrics' => $text];
                }
                $failures[$attemptModel] = $code;
                if ($attempt === array_key_last($models) || $code === 'provider_rejected') {
                    break;
                }
                // A different model gets its own attempt, even if the first rejected the model ID.
                if ($attemptModel !== $models[$attempt + 1]) {
                    continue;
                }

                $delay = $attempt === 0 ? 150_000 : 400_000;
                if ((! GenerationErrorCatalog::retryable($code) && ! ($code === 'invalid_lyrics' && $attempt === 0))
                    || microtime(true) + $delay / 1_000_000 >= $deadline) {
                    break;
                }
                usleep($delay);
            }
            $event('lyrics_write_failed');
            $unavailable = ['provider_unavailable', 'provider_credentials_unavailable', 'provider_network', 'provider_500', 'timeout'];
            $bothUnavailable = count($failures) === 2 && array_diff($failures, $unavailable) === [];
            if ($bothUnavailable) {
                return $this->failure('provider_unavailable');
            }

            $failure = $this->failure($code);
            if (in_array($code, ['provider_unavailable', 'provider_credentials_unavailable'], true)) {
                $failure['message'] = __('ui.errors.error_lyrics_temporarily_unavailable');
            }

            return $failure;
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
