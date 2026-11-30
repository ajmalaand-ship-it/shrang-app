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
        if (! $this->settings->lyricsEnabled()) return $this->failure(403);
        $provider = $this->settings->lyricsProvider($input['language']);
        $model = (string) $this->settings->get('lyrics_model', 'gemini-flash-latest');
        if ($provider !== 'gemini' || ! preg_match('/\Agemini-[a-zA-Z0-9._-]{1,90}\z/', $model)) return $this->failure();
        $budget = $this->settings->lyricsTimeout((int) $input['song_length']);
        $lock = Cache::lock('lyrics-writing:'.$user->id, $budget + AdminSettingsService::LYRICS_TIMEOUT_MARGIN);
        if (! $lock->get()) return $this->failure(429);
        $id = (string) Str::uuid();
        $properties = ['generation_type' => 'lyrics', 'provider' => $provider, 'language' => $input['language']];
        $event = fn ($name) => $this->analytics->capture($name, $user->id, $id.':'.$name, now()->toIso8601String(), $properties);
        try {
            $event('lyrics_write_requested');
            $deadline = microtime(true) + $budget;
            for ($attempt = 0; $attempt < 2; $attempt++) {
                $started = microtime(true);
                $remaining = $deadline - $started;
                if ($remaining < 0.1) break;
                try {
                    $result = $this->provider->write($this->prompts->build($input, $attempt === 1), $model, $remaining);
                } catch (Throwable) {
                    $result = ['status' => 'error', 'error_code' => 'provider_unavailable'];
                }
                $text = ($result['status'] ?? '') === 'success' ? $this->validator->clean((string) ($result['text'] ?? ''), $input['language'], (int) $input['song_length']) : null;
                $status = $text !== null ? 'success' : (($result['status'] ?? '') === 'timeout' ? 'timeout' : 'error');
                $this->usage->track([
                    'user_id' => $user->id, 'provider' => $provider, 'model' => $model, 'capability' => 'lyrics',
                    'attempt_number' => $attempt + 1,
                    'finish_reason' => $result['finish_reason'] ?? null,
                    'thinking_tokens' => $this->tokens($result['thinking_tokens'] ?? null),
                    'prompt_tokens' => $this->tokens($result['prompt_tokens'] ?? null), 'output_tokens' => $this->tokens($result['output_tokens'] ?? null),
                    'latency_ms' => (int) round((microtime(true) - $started) * 1000), 'status' => $status,
                    'error_code' => $text !== null ? null : ($result['error_code'] ?? 'validation_failure'),
                ]);
                if ($text !== null) {
                    $event('lyrics_write_succeeded');
                    return ['status' => 200, 'lyrics' => $text];
                }
                // Only unusable output is retried, never timeouts, refusals, authentication or quota errors.
                if (($result['status'] ?? '') !== 'success' && ($result['error_code'] ?? '') !== 'validation_failure') break;
            }
            $event('lyrics_write_failed');
            return $this->failure();
        } finally {
            $lock->release();
        }
    }

    private function tokens(mixed $value): ?int
    {
        return is_int($value) && $value >= 0 ? min($value, 2147483647) : null;
    }

    private function failure(int $status = 503): array
    {
        return ['status' => $status, 'message' => __('ui.lyrics_writer.error', [], 'en')];
    }
}
