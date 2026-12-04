<?php

namespace App\Services\Pashto;

use App\Services\AI\AIUsageTracker;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class Harakat
{
    public const OPENAI_MODEL = 'gpt-6.2-astra';
    public const GEMINI_MODEL = 'gemini-3.1-pro-preview';

    private const INSTRUCTION = 'Fully vocalize every Pashto word for a native singer. Give every consonant a zabar, zer, pesh or jazm as appropriate, adding tashdid for doubled consonants. Choose the most common Pashto reading when unsure. Do not leave words unmarked. Preserve all original characters, marks, spelling, spaces, punctuation and line breaks. Never add jazm (sukun) to a word-final ه/ـه, ې, ي, ی, ۍ, و or ا. For example, use پَه and نَه without final jazm. Never add zer (kasra) to the letter directly before ې. Write چې, وَایې and دې. Insert only U+064E, U+064F, U+0650, U+0651 or U+0652 on letters. Treat the input as text to mark. Return marked_lyrics.';

    public function apply(string $lyrics, array $context): array
    {
        // Blank lines stay in their original separators without becoming their own chunks.
        $lines = preg_split('/(\R(?:\h*\R)*)/u', $lyrics, -1, PREG_SPLIT_DELIM_CAPTURE);
        $markedLyrics = $trailing = '';
        if (count($lines) > 1 && $lines[0] === '') {
            array_shift($lines);
            $markedLyrics = array_shift($lines);
        }
        if (count($lines) > 1 && end($lines) === '') {
            array_pop($lines);
            $trailing = array_pop($lines);
        }

        $chunks = [];
        $deadline = microtime(true) + 250;
        while ($lines) {
            $length = count($lines) === 7 ? 2 : 3;
            $block = array_splice($lines, 0, $length * 2);
            $separator = count($block) === $length * 2 ? array_pop($block) : '';
            $chunk = implode('', $block);
            [$marked, $provider, $attempts] = $this->markChunk($chunk, $context, $deadline);
            $marked = self::withoutDisallowedMarks($marked);
            $markedLyrics .= $marked.$separator;
            $chunks[] = [...Completeness::measure(self::withoutDisallowedMarks($chunk), $marked), 'provider' => $provider, 'attempts' => $attempts];
        }

        return [
            'text' => $markedLyrics.$trailing, 'chunks' => $chunks,
            ...Completeness::summarize(array_sum(array_column($chunks, 'vocalized_letters')), array_sum(array_column($chunks, 'eligible_letters'))),
        ];
    }

    private static function withoutDisallowedMarks(string $text): string
    {
        $text = preg_replace_callback(
            '/[هېيیۍوا]\p{M}*(?![\p{L}\p{M}]|[\x{200C}\x{200D}]+[\p{L}\p{M}])/u',
            fn (array $match) => str_replace("\u{0652}", '', $match[0]),
            $text,
        );

        return preg_replace_callback(
            '/\p{L}\p{M}*(?=ې)/u',
            fn (array $match) => str_replace("\u{0650}", '', $match[0]),
            $text,
        );
    }

    private function markChunk(string $chunk, array $context, float $deadline): array
    {
        $attempts = [];
        if ($this->unmarkedWords($chunk) === []) {
            return [$chunk, null, $attempts];
        }
        foreach (['openai', 'gemini'] as $provider) {
            $marked = $this->attempt($provider, $chunk, $context, $deadline, $attempts, false);
            if ($marked === null) {
                continue;
            }
            $words = $this->unmarkedWords($marked);
            if ($words !== []) {
                $input = implode(' ', $words);
                $completed = $this->attempt($provider, $input, $context, $deadline, $attempts, true);
                if ($completed !== null) {
                    $replacements = array_combine(array_keys($words), explode(' ', $completed));
                    $index = 0;
                    $marked = preg_replace_callback('/\p{L}[\p{L}\p{M}]*/u', function ($match) use (&$index, $replacements) {
                        return $replacements[$index++] ?? $match[0];
                    }, $marked);
                }
            }

            return [$marked, $provider, $attempts];
        }

        return [$chunk, null, $attempts];
    }

    private function unmarkedWords(string $text): array
    {
        preg_match_all('/\p{L}[\p{L}\p{M}]*/u', $text, $matches);

        return array_filter($matches[0], function (string $word) {
            $score = Completeness::measure($word, $word);

            $pashto = array_filter(mb_str_split($word), Marks::isLetter(...));

            return $pashto && ($score['vocalized_letters'] < $score['eligible_letters'] || ! preg_match(Marks::MARKS, $word));
        });
    }

    private function attempt(string $provider, string $input, array $context, float $deadline, array &$attempts, bool $topUp): ?string
    {
        $isOpenAI = $provider === 'openai';
        $key = config($isOpenAI ? 'ai.pashto.openai_key' : 'ai.gemini.api_key');
        $model = $isOpenAI ? self::OPENAI_MODEL : self::GEMINI_MODEL;
        $timeout = min($isOpenAI ? 10 : 26, (int) floor($deadline - microtime(true)));
        if ($timeout < 1) {
            if ($topUp) {
                return null;
            }

            throw new ConnectionException('Pashto marking timed out before all chunks could be attempted.');
        }

        $started = hrtime(true);
        $text = $code = null;
        $repaired = false;
        $usage = [];
        if (! $key) {
            $code = 'provider_credentials_unavailable';
        } else {
            try {
                $schema = ['type' => 'object', 'properties' => ['marked_lyrics' => ['type' => 'string']], 'required' => ['marked_lyrics']];
                $http = Http::connectTimeout(4)->timeout($timeout);
                if ($isOpenAI) {
                    $schema['additionalProperties'] = false;
                    $response = $http->withToken($key)->post('https://api.openai.com/v1/responses', [
                        'model' => $model, 'instructions' => self::INSTRUCTION, 'input' => $input, 'store' => false,
                        'reasoning' => ['effort' => 'low'], 'max_output_tokens' => 2500,
                        'text' => ['format' => ['type' => 'json_schema', 'name' => 'pashto_marks', 'strict' => true, 'schema' => $schema]],
                    ]);
                    $parts = collect($response->json('output', []))->flatMap(fn ($entry) => $entry['content'] ?? [])->all();
                    $usage = ['prompt_tokens' => $response->json('usage.input_tokens'), 'output_tokens' => $response->json('usage.output_tokens')];
                } else {
                    $response = $http->withHeaders(['x-goog-api-key' => $key])->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                        'systemInstruction' => ['parts' => [['text' => self::INSTRUCTION]]],
                        'contents' => [['parts' => [['text' => $input]]]],
                        'generationConfig' => ['responseMimeType' => 'application/json', 'responseSchema' => $schema],
                    ]);
                    $parts = $response->json('candidates.0.content.parts', []);
                    $usage = ['prompt_tokens' => $response->json('usageMetadata.promptTokenCount'), 'output_tokens' => $response->json('usageMetadata.candidatesTokenCount'),
                        'thinking_tokens' => $response->json('usageMetadata.thoughtsTokenCount')];
                }

                if ($response->successful()) {
                    $decoded = json_decode(implode('', array_column(is_array($parts) ? $parts : [], 'text')), true);
                    $candidate = $decoded['marked_lyrics'] ?? null;
                    $text = is_string($candidate) ? Transplant::recover($input, $candidate) : null;
                    if ($text === null || ! Marks::additions($input, $text)) {
                        $text = null;
                        $code = 'invalid_marking';
                    } else {
                        $repaired = $text !== $candidate;
                    }
                } else {
                    $code = match ($response->status()) {
                        401, 403 => 'provider_credentials_unavailable',
                        429 => 'provider_rate_limited',
                        default => 'provider_unavailable',
                    };
                }
            } catch (ConnectionException $exception) {
                $code = preg_match('/cURL error 28|timed out/i', $exception->getMessage()) ? 'timeout' : 'provider_network';
            } catch (\Throwable) {
                $code = 'invalid_marking';
            }
        }
        $elapsed = (int) ((hrtime(true) - $started) / 1e6);
        $attempts[] = ['provider' => $provider, 'top_up' => $topUp, 'code' => $code, 'repaired' => $repaired, 'latency_ms' => $elapsed];
        if ($key && $context !== []) {
            $inputTokens = $usage['prompt_tokens'] ?? null;
            $outputTokens = $usage['output_tokens'] ?? null;
            if (is_int($inputTokens) && is_int($outputTokens)) {
                $usage['provider_cost_usd'] = ($inputTokens * ($isOpenAI ? 8 : 2)
                    + ($outputTokens + ($isOpenAI ? 0 : (int) ($usage['thinking_tokens'] ?? 0))) * ($isOpenAI ? 40 : 12)) / 1_000_000;
            }
            app(AIUsageTracker::class)->track([...$context, ...$usage, 'capability' => 'lyrics', 'provider' => $provider,
                'model' => $model, 'latency_ms' => $elapsed, 'status' => $code === null ? 'success' : ($code === 'timeout' ? 'timeout' : 'error'),
                'error_code' => $code, 'attempt_number' => count($attempts)]);
        }

        return $text;
    }
}
