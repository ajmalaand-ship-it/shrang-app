<?php

namespace App\Services\AI;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

final class GeminiLyricsProvider implements LyricsProviderInterface
{
    public function write(string $prompt, string $model, float $timeout): array
    {
        if (! config('ai.gemini.api_key')) {
            return ['status' => 'error', 'error_code' => 'provider_unavailable'];
        }
        try {
            $response = Http::withHeaders(['x-goog-api-key' => config('ai.gemini.api_key')])
                ->withoutRedirecting()->connectTimeout(min(5, $timeout))->timeout($timeout)
                ->post(rtrim(config('ai.gemini.base_url'), '/').'/v1beta/models/'.$model.':generateContent', [
                    'systemInstruction' => ['parts' => [['text' => $prompt]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => 'Write the requested song lyrics following the system instructions.']]]],
                    'generationConfig' => ['maxOutputTokens' => 32768, 'temperature' => 0.8, ...$this->thinkingConfig($model)],
                    'safetySettings' => array_map(fn ($category) => ['category' => $category, 'threshold' => 'BLOCK_LOW_AND_ABOVE'], [
                        'HARM_CATEGORY_HATE_SPEECH', 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'HARM_CATEGORY_DANGEROUS_CONTENT', 'HARM_CATEGORY_HARASSMENT',
                    ]),
                ]);
            $finish = $response->json('candidates.0.finishReason');
            $usage = [
                'prompt_tokens' => $response->json('usageMetadata.promptTokenCount'),
                'output_tokens' => $response->json('usageMetadata.candidatesTokenCount'),
                'thinking_tokens' => $response->json('usageMetadata.thoughtsTokenCount'),
                'finish_reason' => \App\Models\AiUsageLog::safeLyricsFinishReason($finish),
            ];
            if (! $response->successful()) {
                return ['status' => 'error', 'error_code' => $response->status() === 429 ? 'provider_rate_limited' : 'provider_unavailable', ...$usage];
            }
            if ($response->json('promptFeedback.blockReason') || in_array($finish, ['SAFETY', 'RECITATION', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII'], true)) {
                return ['status' => 'error', 'error_code' => 'provider_rejected', ...$usage];
            }
            if ($finish !== 'STOP') {
                return ['status' => 'error', 'error_code' => 'validation_failure', ...$usage];
            }
            $parts = $response->json('candidates.0.content.parts', []);
            $text = '';
            foreach (is_array($parts) ? $parts : [] as $part) {
                if (empty($part['thought']) && is_string($part['text'] ?? null)) $text .= $part['text'];
            }
            return ['status' => 'success', 'text' => $text, ...$usage];
        } catch (ConnectionException) {
            return ['status' => 'timeout', 'error_code' => 'timeout'];
        } catch (Throwable) {
            // Never log exception messages, request bodies, response bodies or credentials.
            return ['status' => 'error', 'error_code' => 'provider_unavailable'];
        }
    }

    private function thinkingConfig(string $model): array
    {
        // Keep this policy local to lyrics; other Gemini uses retain their own settings.
        if (preg_match('/^gemini-[34](?:[.-])/', $model)) {
            $minimal = str_starts_with($model, 'gemini-3') && str_contains($model, 'flash') && ! str_starts_with($model, 'gemini-3.8-');
            return ['thinkingConfig' => ['thinkingLevel' => $minimal ? 'MINIMAL' : 'LOW']];
        }
        if (str_starts_with($model, 'gemini-2.0-') || str_starts_with($model, 'gemini-1.5-')) return [];
        // Flash permits disabled thinking. 2.5 Pro requires at least 128 tokens.
        return ['thinkingConfig' => ['thinkingBudget' => str_starts_with($model, 'gemini-2.5-pro') ? 128 : 0]];
    }

}
