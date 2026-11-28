<?php

namespace App\Services;

use App\Services\AI\AIUsageTracker;
use App\Services\AI\GeminiProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;
use Throwable;

/** Reviewed preparation only. Never invoked by a paid music worker. */
final class PashtoPreparationService
{
    public const VERSION = 'refined-c-full-poem-v3';

    public function __construct(private readonly PronunciationService $dictionary, private readonly GeminiProvider $gemini, private readonly AIUsageTracker $usage) {}

    private function requireEnabled(): void
    {
        if (! app(AdminSettingsService::class)->pashtoPreparationEnabled()) {
            throw new RuntimeException('Pashto pronunciation preparation is disabled.');
        }
    }

    private function identity(string $original, string $userId): array
    {
        $guidance = $this->dictionary->preparationGuidance($original);
        $instructions = file_get_contents(resource_path('prompts/pashto-preparation.txt'));
        $key = 'ps-preparation:'.hash_hmac('sha256', json_encode([self::VERSION, $userId, $original, $guidance, $instructions, config('ai.default_lyrics_provider'), config('ai.gemini.base_url'), 'gemini-flash-latest'], JSON_THROW_ON_ERROR), (string) config('app.key'));

        return [$key, $guidance, $instructions];
    }

    public function prepare(string $original, string $userId): string
    {
        $this->requireEnabled();
        try {
            [$key, $guidance, $instructions] = $this->identity($original, $userId);

            return Cache::lock($key.':lock', 90)->block(1, function () use ($key, $original, $guidance, $instructions, $userId) {
                if ($cached = Cache::get($key)) {
                    return $this->read($cached);
                }
                if (config('ai.default_lyrics_provider', 'gemini') !== 'gemini' || ! config('ai.gemini.api_key')) {
                    throw new RuntimeException('Preparation is unavailable.');
                }
                // Reuse existing account generation-rate policy, separate from paid-song credits.
                $limit = 'ps-preparation-rate:'.$userId;
                if (RateLimiter::tooManyAttempts($limit, 20)) {
                    throw new RuntimeException('Preparation is temporarily unavailable.');
                }
                RateLimiter::hit($limit, 3600);
                // Commit a no-repeat marker BEFORE transport: timeouts cannot trigger another request.
                if (! Cache::put($key, ['status' => 'unavailable'], 3600)) {
                    throw new RuntimeException('Preparation request guard is unavailable.');
                }
                $start = microtime(true);
                $result = $this->gemini->preparePashtoPronunciation($instructions, $original, $guidance);
                $this->usage->track(['user_id' => $userId, 'provider' => 'gemini', 'capability' => 'transcribe',
                    'latency_ms' => (int) ((microtime(true) - $start) * 1000),
                    'status' => ($result['status'] ?? '') === 'done' ? 'success' : 'error',
                    'error_code' => ($result['status'] ?? '') === 'done' ? null : 'preparation_unavailable']);
                if (($result['status'] ?? '') !== 'done') {
                    throw new RuntimeException('Preparation is unavailable.');
                }
                $prepared = $this->applyEdits($original, (string) ($result['processed_lyrics'] ?? ''));
                if (! Cache::put($key, ['status' => 'ready', 'text' => Crypt::encryptString($prepared)], 86400)) {
                    throw new RuntimeException('Preparation result could not be retained.');
                }

                return $prepared;
            });
        } catch (Throwable) {
            // Never expose lyrics, raw response, credentials or transport exception messages.
            throw new RuntimeException('Preparation could not be completed. Your original and manual Singing Version are unchanged. Use Original or edit a Singing Version to continue.');
        }
    }

    public function reviewedVersion(string $original, string $userId, ?string $reviewed): string
    {
        $this->requireEnabled();
        try {
            [$key] = $this->identity($original, $userId);
            $cached = Cache::get($key);
            if (! $cached || $this->read($cached) !== $reviewed) {
                throw new RuntimeException('Review is required.');
            }

            return $reviewed;
        } catch (Throwable) {
            throw new RuntimeException('Prepare and review the Singing Version for these original lyrics, or select Original or Manual.');
        }
    }

    private function read(array $cached): string
    {
        if (($cached['status'] ?? '') !== 'ready') {
            throw new RuntimeException('Preparation is temporarily unavailable.');
        }

        return Crypt::decryptString($cached['text']);
    }

    public static function reviewLineIndices(string $original): array
    {
        return array_keys(array_filter(preg_split('/\R/u', $original), fn ($line) => trim($line) !== ''));
    }

    public function reviewedEvidence(string $original, string $userId, string $reviewed): array
    {
        $this->reviewedVersion($original, $userId, $reviewed);

        return ['source' => 'reviewed_ai_preparation', 'version' => self::VERSION,
            'reviewed_nonempty_lines' => count(self::reviewLineIndices($original)),
            'full_poem_review_attested' => true, 'original_sha256' => hash('sha256', $original),
            'singing_sha256' => hash('sha256', $reviewed)];
    }

    /** Apply only aligned, conservative pronunciation edits; whitespace/punctuation never leave the server. */
    public function applyEdits(string $original, string $json): string
    {
        $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        if (! is_array($data) || ! isset($data['edits']) || ! is_array($data['edits']) || ! array_is_list($data['edits'])) {
            throw new RuntimeException('Invalid pronunciation preparation.');
        }
        preg_match_all('/\p{L}[\p{L}\p{M}]*/u', $original, $matches, PREG_OFFSET_CAPTURE);
        $words = $matches[0];
        $expectedLines = self::reviewLineIndices($original);
        if (($data['final_review_complete'] ?? null) !== true || ($data['reviewed_lines'] ?? null) !== $expectedLines) {
            throw new RuntimeException('The complete poem was not reviewed.');
        }
        $edits = [];
        foreach ($data['edits'] as $edit) {
            $index = $edit['index'] ?? null;
            $replacement = $edit['replacement'] ?? null;
            if (! is_int($index) || ! isset($words[$index]) || isset($edits[$index]) || ! is_string($replacement)
                || ($edit['original'] ?? null) !== $words[$index][0] || ! is_string($edit['reason'] ?? null)
                || ! preg_match('/^\p{L}[\p{L}\p{M}]*$/uD', $replacement)
                || ! preg_match('/^[\x{0621}-\x{063A}\x{0641}-\x{065F}\x{0670}-\x{06D3}\x{06FA}-\x{06FC}]+$/uD', $replacement)) {
                throw new RuntimeException('Invalid pronunciation alignment.');
            }
            $word = $words[$index][0];
            $skeleton = fn (string $s) => preg_replace('/[\p{M}اآأإؤئىيیېۍو]/u', '', $s);
            if (preg_replace('/\p{M}/u', '', $word) === 'فرعون' || $skeleton($word) !== $skeleton($replacement)
                || mb_strlen($replacement) > mb_strlen($word) * 2 + 8
                || levenshtein($word, $replacement) > 12) {
                throw new RuntimeException('Unsupported pronunciation adaptation.');
            }
            $edits[$index] = $replacement;
        }
        $text = '';
        $cursor = 0;
        foreach ($words as $index => [$word, $offset]) {
            $text .= substr($original, $cursor, $offset - $cursor).($edits[$index] ?? $word);
            $cursor = $offset + strlen($word);
        }

        return $text.substr($original, $cursor);
    }
}
