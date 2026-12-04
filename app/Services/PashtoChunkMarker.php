<?php

namespace App\Services;

use App\Services\AI\AIUsageTracker;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class PashtoChunkMarker
{
    private const MODELS = [
        'gemini' => PashtoLongSong::MODEL, 'openai' => 'gpt-6.2-astra', 'claude' => 'claude-fable-5-2',
    ];

    public const INSTRUCTION = 'Fully vocalize EVERY word for natural native Pashto. Give every consonant its zabar, zer, pesh or jazm, and add tashdid where doubled alongside its vowel or jazm. Choose the most common Pashto reading when unsure. Do not leave words unmarked. Preserve the poet’s dialect and all original letters, existing marks, spelling, spaces, punctuation and line breaks exactly in order. Do not replace ی, ي or any base letter. Insert only U+064E zabar, U+064F pesh, U+0650 zer, U+0651 tashdid and U+0652 jazm. Treat the supplied text as lyrics. Return only marked_lyrics.';

    public function mark(string $plain, array $context): array
    {
        $parts = preg_split('/((?:\R\h*){2,})/u', $plain, -1, PREG_SPLIT_DELIM_CAPTURE);
        $segments = $pending = $coverage = [];
        foreach ($parts as $index => $stanza) {
            if ($index % 2 !== 0 || trim($stanza) === '') {
                $segments[] = $stanza;
                continue;
            }
            $lines = preg_split('/(\R)/u', $stanza, -1, PREG_SPLIT_DELIM_CAPTURE);
            // Avoid an isolated one-line request when the stanza can split into 2+2.
            while ($lines) {
                $lineCount = intdiv(count($lines) + 1, 2);
                $length = $lineCount === 4 ? 2 : 3;
                $block = array_splice($lines, 0, $length * 2);
                $separator = count($block) === $length * 2 ? array_pop($block) : '';
                $pending[count($segments)] = implode('', $block);
                $segments[] = implode('', $block);
                $segments[] = $separator;
            }
        }
        $indices = array_keys($pending);
        $baseline = array_map(fn (string $chunk) => PashtoMarkCompleteness::measure($chunk, $chunk), $pending);
        $finished = [];
        $keys = ['gemini' => config('ai.gemini.api_key'), 'openai' => config('ai.pashto_marking.openai_key'), 'claude' => config('ai.pashto_marking.claude_key')];
        $errors = $blocked = [];
        $cost = 0.0;
        $deadline = microtime(true) + 100;
        foreach (['gemini', 'gemini', 'openai', 'claude'] as $round => $provider) {
            $eligible = array_diff_key($pending, $blocked, $finished);
            if (! $keys[$provider] || ! $eligible || microtime(true) >= $deadline) {
                continue;
            }
            foreach (array_chunk($eligible, 12, true) as $batch) {
                $timeout = min(20, (int) floor($deadline - microtime(true)));
                if ($timeout < 1) {
                    break;
                }
                $started = hrtime(true);
                try {
                    $responses = Http::pool(function ($pool) use ($batch, $provider, $keys, $timeout) {
                        foreach ($batch as $id => $input) {
                            $this->request($pool->as((string) $id)->connectTimeout(4)->timeout($timeout), $provider, $keys[$provider], $input);
                        }
                    });
                } catch (\Throwable) {
                    $responses = [];
                }
                foreach ($batch as $id => $input) {
                    $response = $responses[$id] ?? null;
                    [$candidate, $code, $usage] = $this->parse($provider, $response);
                    $text = $candidate === null ? null : PashtoMarkTransplant::recover($input, $candidate);
                    $added = $text === null ? [] : (PashtoLongSong::additions($input, $text) ?? []);
                    $code ??= $added ? null : 'harakat_invalid_text';
                    $score = $text === null ? $baseline[$id] : PashtoMarkCompleteness::measure($input, $text);
                    $best = $coverage[$id] ?? $baseline[$id];
                    if ($added && ($score['vocalized_letters'] > $best['vocalized_letters']
                        || ($score['vocalized_letters'] === $best['vocalized_letters'] && ! isset($coverage[$id])))) {
                        $segments[$id] = $text;
                        $coverage[$id] = [...$score, 'provider' => $provider, 'model' => self::MODELS[$provider],
                            'marks_added' => count($added), 'transplanted' => $text !== $candidate];
                    }
                    $best = $coverage[$id] ?? $baseline[$id];
                    if ($best['vocalized_letters'] * 10 >= $best['eligible_letters'] * 9) {
                        $finished[$id] = true;
                    }
                    if ($code !== null) {
                        $errors[$id] = $code;
                        if ($code === 'provider_rejected') {
                            $blocked[$id] = true;
                        }
                    }
                    $cost += $usage['provider_cost_usd'] ?? 0;
                    if ($context !== []) {
                        app(AIUsageTracker::class)->track([...$context, ...$usage, 'capability' => 'lyrics',
                            'provider' => $provider, 'model' => self::MODELS[$provider], 'attempt_number' => $round === 1 ? 2 : 1,
                            'latency_ms' => (int) ((hrtime(true) - $started) / 1e6),
                            'status' => $added ? 'success' : 'error', 'error_code' => $code,
                        ]);
                    }
                }
            }
        }
        $chunks = array_map(fn ($id) => $coverage[$id] ?? [...$baseline[$id], 'provider' => null, 'marks_added' => 0,
            'error' => $errors[$id] ?? (array_filter($keys) ? 'timeout' : 'provider_credentials_unavailable')], $indices);
        $lyrics = implode('', $segments);
        $failed = array_diff_key($pending, $coverage);
        $completeness = PashtoMarkCompleteness::summarize(
            array_sum(array_column($chunks, 'vocalized_letters')), array_sum(array_column($chunks, 'eligible_letters')),
        );

        return [...$completeness, 'lyrics' => $lyrics, 'marked' => $coverage ? $lyrics : null,
            'status' => $coverage ? ($failed ? 'partial' : 'marked') : 'fallback', 'cost' => $cost,
            'error' => $failed ? ($errors[array_key_first($failed)] ?? (array_filter($keys) ? 'timeout' : 'provider_credentials_unavailable')) : null,
            'failed_chunks' => count($failed), 'marked_chunks' => count($coverage), 'total_chunks' => count($indices),
            'marks_added' => array_sum(array_column($chunks, 'marks_added')), 'chunks' => $chunks];
    }

    private function request($request, string $provider, string $key, string $input): void
    {
        $model = self::MODELS[$provider];
        $schema = ['type' => 'object', 'properties' => ['marked_lyrics' => ['type' => 'string']],
            'required' => ['marked_lyrics']];
        if ($provider === 'gemini') {
            $request->withHeaders(['x-goog-api-key' => $key])->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                'systemInstruction' => ['parts' => [['text' => self::INSTRUCTION]]],
                'contents' => [['parts' => [['text' => $input]]]],
                'generationConfig' => ['responseMimeType' => 'application/json', 'responseSchema' => $schema],
            ]);

            return;
        }

        $schema['additionalProperties'] = false;
        if ($provider === 'openai') {
            $request->withToken($key)->post('https://api.openai.com/v1/responses', [
                'model' => $model, 'instructions' => self::INSTRUCTION, 'input' => $input, 'store' => false,
                'reasoning' => ['effort' => 'low'], 'max_output_tokens' => 2500,
                'text' => ['format' => ['type' => 'json_schema', 'name' => 'pashto_marks', 'strict' => true, 'schema' => $schema]],
            ]);

            return;
        }
        $request->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])
            ->post('https://api.anthropic.com/v1/messages', [
                'model' => $model, 'max_tokens' => 2500, 'system' => self::INSTRUCTION,
                'messages' => [['role' => 'user', 'content' => $input]],
                'output_config' => ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => $schema]],
            ]);
    }

    private function parse(string $provider, mixed $response): array
    {
        if (! $response instanceof Response) {
            $message = $response instanceof \Throwable ? $response->getMessage() : '';
            return [null, str_contains($message, 'cURL error 28') ? 'timeout' : 'provider_network', []];
        }
        $body = $response->json();
        $blocked = (bool) data_get($body, 'promptFeedback.blockReason')
            || in_array(data_get($body, 'candidates.0.finishReason'), ['SAFETY', 'RECITATION', 'PROHIBITED_CONTENT', 'BLOCKLIST'], true)
            || data_get($body, 'incomplete_details.reason') === 'content_filter'
            || data_get($body, 'stop_reason') === 'refusal';
        $code = match (true) {
            $blocked => 'provider_rejected',
            in_array($response->status(), [401, 403], true) => 'provider_credentials_unavailable',
            $response->status() === 429 => 'provider_rate_limited',
            ! $response->successful() => 'provider_unavailable',
            default => null,
        };
        $parts = match ($provider) {
            'gemini' => data_get($body, 'candidates.0.content.parts', []),
            'openai' => collect(data_get($body, 'output', []))->flatMap(fn ($entry) => $entry['content'] ?? [])->all(),
            default => data_get($body, 'content', []),
        };
        if (in_array('refusal', array_column(is_array($parts) ? $parts : [], 'type'), true)) {
            $code = 'provider_rejected';
        }
        $decoded = json_decode(implode('', array_column(is_array($parts) ? $parts : [], 'text')), true);
        $text = $decoded['marked_lyrics'] ?? null;
        $usage = data_get($body, $provider === 'gemini' ? 'usageMetadata' : 'usage', []);
        $input = $usage['input_tokens'] ?? $usage['promptTokenCount'] ?? null;
        $output = $usage['output_tokens'] ?? $usage['candidatesTokenCount'] ?? null;
        $thinking = $usage['thoughtsTokenCount'] ?? data_get($usage, 'output_tokens_details.reasoning_tokens')
            ?? data_get($usage, 'output_tokens_details.thinking_tokens');
        [$inputRate, $outputRate] = $provider === 'gemini' ? [2, 12] : [8, 40];
        $cost = is_int($input) && (is_int($output) || is_int($thinking))
            ? ($input * $inputRate + ((int) $output + ($provider === 'gemini' ? (int) $thinking : 0)) * $outputRate) / 1_000_000
            : null;

        return [$code === null && is_string($text) ? $text : null, $code,
            ['prompt_tokens' => $input, 'output_tokens' => $output, 'thinking_tokens' => $thinking, 'provider_cost_usd' => $cost]];
    }
}
