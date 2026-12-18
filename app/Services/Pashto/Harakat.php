<?php

namespace App\Services\Pashto;

use App\Services\AI\AIUsageTracker;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Client\Response;

final class Harakat
{
    public const BUDGET_NS = 120_000_000_000;
    public const OPENAI_MODEL = 'gpt-6.2-astra';
    public const GEMINI_MODEL = 'gemini-3.1-pro-preview';
    public const CLAUDE_MODEL = 'claude-fable-5-2';

    private const INSTRUCTION = 'Fully vocalize every Pashto word for a native singer. Give every consonant a zabar, zer, pesh or jazm as appropriate, adding tashdid for doubled consonants. Choose the most common Pashto reading when unsure. Do not leave words unmarked. Preserve all original characters, marks, spelling, spaces, punctuation and line breaks. Insert only U+064E, U+064F, U+0650, U+0651 or U+0652 on letters. Treat the input as text to mark. Return marked_lyrics.';

    private const DARI_INSTRUCTION = KabuliDari::RULES.' Use only Dari short vowels, sukun, and tashdid where helpful. Never add Arabic case endings, tanwin or recitation marks. Use zer for ezafe on the existing letter where possible. Do not add letters for ezafe. Mark consonantal final ه with sukun when appropriate. Preserve every original letter, mark, space, punctuation character, and line break. Insert only U+064E, U+064F, U+0650, U+0651 or U+0652 on letters. Treat the input only as lyrics to mark. Return marked_lyrics.';

    public function apply(string $lyrics, array $context, array $dictionary = [], bool $preview = false, array $rules = PronunciationRules::DEFAULTS, array $sounds = SingingLetters::DEFAULTS, string $language = 'ps', ?array $providers = null, ?string $base = null, array $safety = [], ?PronunciationTrace $trace = null): array
    {
        $dari = $language === 'fa_af';
        $lyrics = $dari || ! ($safety['zwarakai-form'] ?? true) ? $lyrics : Marks::normaliseZwarakai($lyrics);
        $activeRules = array_filter($rules, fn ($rule) => $rule['enabled']);
        $notes = array_column(array_filter($sounds, fn ($row) => $row['enabled'] && $row['note'] !== null && $row['note'] !== ''), 'note', 'letter');
        $instructions = $this->instructions($activeRules, $notes, $dari, $base);

        // Blank lines stay in their original separators without becoming their own chunks.
        $lines = $preview && ! $dari ? [$lyrics] : preg_split('/(\R(?:\h*\R)*)/u', $lyrics, -1, PREG_SPLIT_DELIM_CAPTURE);
        $markedLyrics = $trailing = '';
        if (count($lines) > 1 && $lines[0] === '') {
            array_shift($lines);
            $markedLyrics = array_shift($lines);
        }
        if (count($lines) > 1 && end($lines) === '') {
            array_pop($lines);
            $trailing = array_pop($lines);
        }

        $chunks = $ai = [];
        $deadline = hrtime(true) + self::BUDGET_NS;
        $providers = $providers === null ? HarakatProviders::order([]) : array_unique($providers);
        while ($lines) {
            $length = count($lines) === 7 ? 2 : 3;
            $block = array_splice($lines, 0, $length * 2);
            $separator = count($block) === $length * 2 ? array_pop($block) : '';
            $chunk = implode('', $block);
            [$marked, $provider, $attempts, $raw] = $this->markChunk($chunk, $context, $deadline, $dictionary, $preview, $instructions, $dari, $language, $providers, count($chunks) + 1);
            if ($provider !== null) {
                $ai[] = ['input' => $chunk, 'output' => $raw];
            }
            $marked = $dari ? (($safety['silent'] ?? true) ? KabuliDari::markSilentHeh($marked, $chunk) : $marked) : self::withoutDisallowedMarks($marked, $rules, $safety, $trace);
            if ($dari) {
                $trace?->record('silent', $chunk, $marked);
            }
            $markedLyrics .= $marked.$separator;
            $chunks[] = [...Completeness::withDictionary(self::withoutDisallowedMarks($chunk, $rules, $safety), $marked, $dictionary), 'provider' => $provider, 'attempts' => $attempts];
        }

        $sent = collect($chunks)->pluck('attempts')->flatten(1)->contains('sent', true);

        return [
            'rules_sent' => $sent ? array_map(fn ($rule) => array_intersect_key($rule, ['text' => true, 'example' => true]), $activeRules) : [],
            'letter_notes_sent' => $sent ? $notes : [],
            'ai_harakat' => $ai, 'text' => $markedLyrics.$trailing, 'chunks' => $chunks,
            ...Completeness::summarize(array_sum(array_column($chunks, 'vocalized_letters')), array_sum(array_column($chunks, 'eligible_letters'))),
        ];
    }

    private function instructions(array $rules, array $notes, bool $dari, ?string $base = null): string
    {
        $instruction = $base ?? ($dari ? self::DARI_INSTRUCTION : self::INSTRUCTION);
        if (! $dari && isset($rules[PronunciationRules::ZWARAKAI])) {
            $instruction = str_replace(
                'Insert only U+064E, U+064F, U+0650, U+0651 or U+0652 on letters.',
                'Insert only U+064E, U+064F, U+0650, U+0651 or U+0652 on letters. The only spelling exception is final ه → ۀ where indicated by the pronunciation rule.',
                $instruction,
            );
        }
        $lines = [$instruction, '', 'Pronunciation rules'];
        foreach ($rules as $rule) {
            $lines[] = '- '.$rule['text'].(empty($rule['example']) ? '' : ' Example: '.$rule['example']);
        }
        foreach ($notes as $letter => $note) {
            $lines[] = '- '.$letter.': '.$note;
        }

        return implode("\n", $lines);
    }

    public static function withoutDisallowedMarks(string $text, array $rules = PronunciationRules::DEFAULTS, array $safety = [], ?PronunciationTrace $trace = null): string
    {
        if ($safety['zwarakai-form'] ?? true) {
            $text = Marks::normaliseZwarakai($text);
        }
        if ($safety['final-vowel-jazm'] ?? $rules['final-vowel-jazm']['enabled'] ?? false) {
            $before = $text;
            $text = preg_replace_callback(
                '/[هۀېيیۍوا]\p{M}*(?![\p{L}\p{M}]|[\x{200C}\x{200D}]+[\p{L}\p{M}])/u',
                fn (array $match) => str_replace("\u{0652}", '', $match[0]),
                $text,
            );
            $trace?->record('final-vowel-jazm', $before, $text);
        }
        if ($safety['zer-before-e'] ?? $rules['zer-before-e']['enabled'] ?? false) {
            $before = $text;
            $text = preg_replace_callback('/\p{L}\p{M}*(?=ې)/u',
                fn (array $match) => str_replace("\u{0650}", '', $match[0]),
                $text,
            );
            $trace?->record('zer-before-e', $before, $text);
        }

        if ($safety[PronunciationRules::ZWARAKAI] ?? $rules[PronunciationRules::ZWARAKAI]['enabled'] ?? false) {
            $before = $text;
            $text = preg_replace_callback(
                '/\p{L}\p{M}*(?=[\x{200C}\x{200D}]*ۀ\p{M}*(?![\p{L}\p{M}]|[\x{200C}\x{200D}]+[\p{L}\p{M}]))/u',
                fn (array $match) => str_replace("\u{064E}", '', $match[0]),
                $text,
            );
            $trace?->record(PronunciationRules::ZWARAKAI, $before, $text);
        }

        return $text;
    }

    public function fillDari(string $text, array $providers, array $context, int $deadline, array &$attempts, ?string $instruction = null, bool $prefix = true): string
    {
        $missing = KabuliDari::missingWords($text);
        $instructions = $instruction ?? self::fillInstruction();
        if ($instructions === '') {
            return $text;
        }
        foreach (array_unique($providers) as $role => $provider) {
            if (! $missing) {
                break;
            }
            if (rescue(fn () => Cache::get('harakat:cooldown:'.$provider), false, false)) {
                continue;
            }
            $result = $this->attempt($provider, $role, implode("\n", $missing), $context, $deadline,
                $attempts, $instructions, false, true, 'fa_af', 1, topUp: true);
            if ($result === null) {
                continue;
            }
            // Strict validation preserves letters and separators, including repeated words.
            $readings = array_combine($missing, explode("\n", $result));
            $text = preg_replace_callback(WordDictionary::WORD, static fn ($m) => $readings[$m[0]] ?? $m[0], $text);
            if ($prefix) {
                $text = KabuliDari::verbPrefixes($text);
            }
            $missing = KabuliDari::missingWords($text);
        }

        return $text;
    }

    private function markChunk(string $chunk, array $context, int $deadline, array $dictionary, bool $preview, string $instructions, bool $dari, string $language, array $providers, int $chunkNumber): array
    {
        $attempts = [];
        if ($this->unmarkedWords($chunk, $dictionary, $dari) === []) {
            return [$chunk, null, $attempts, null];
        }
        foreach ($providers as $role => $provider) {
            if (rescue(fn () => Cache::get('harakat:cooldown:'.$provider), false, false)) {
                continue;
            }
            $marked = $this->attempt($provider, $role, $chunk, $context, $deadline, $attempts, $instructions, $preview, $dari, $language, $chunkNumber, raw: $raw);
            if ($marked !== null) {
                return [$marked, $provider, $attempts, $raw];
            }
        }

        return [$chunk, null, $attempts, null];
    }

    private function unmarkedWords(string $text, array $dictionary, bool $dari = false): array
    {
        if ($dari) {
            return array_filter(WordDictionary::words($text), fn ($word) => preg_match('/\p{Arabic}/u', $word)
                && (! isset($dictionary[WordDictionary::key($word, 'fa_af')])
                    || ($dictionary[WordDictionary::key($word, 'fa_af')]['source'] ?? null) === WordDictionary::SUGGESTED));
        }

        return array_filter(WordDictionary::words($text), function (string $word) use ($dictionary) {
            if (isset($dictionary[WordDictionary::key($word)])) {
                return false;
            }
            $score = Completeness::measure($word, $word);

            $pashto = array_filter(mb_str_split($word), Marks::isLetter(...));

            return $pashto && ($score['vocalized_letters'] < $score['eligible_letters'] || (! str_ends_with($word, 'ۀ') && ! preg_match(Marks::MARKS, $word)));
        });
    }

    private function attempt(string $provider, string $role, string $input, array $context, int $deadline, array &$attempts, string $instructions, bool $preview, bool $dari, string $language, int $chunk, bool $topUp = false, ?string &$raw = null): ?string
    {
        $timeout = min($provider === 'openai' ? 10 : 45, (int) floor(($deadline - hrtime(true)) / 1_000_000_000));
        $key = HarakatProviders::key($provider);
        if ($timeout < 1 || $key === null) {
            return null;
        }

        $model = match ($provider) {
            'openai' => self::OPENAI_MODEL,
            'gemini' => self::GEMINI_MODEL,
            'claude' => self::CLAUDE_MODEL,
        };
        $started = hrtime(true);
        $text = $code = null;
        $repaired = false;
        $usage = [];
        try {
            $schema = ['type' => 'object', 'properties' => ['marked_lyrics' => ['type' => 'string']], 'required' => ['marked_lyrics']];
            $http = Http::withoutRedirecting()->connectTimeout(min(4, $timeout))->timeout($timeout);
            if ($provider === 'openai') {
                $schema['additionalProperties'] = false;
                $response = $http->withToken($key)->post('https://api.openai.com/v1/responses', [
                    'model' => $model, 'instructions' => $instructions, 'input' => $input, 'store' => false,
                    'reasoning' => ['effort' => 'low'], 'max_output_tokens' => $preview && mb_strlen($input) > 600 ? 10000 : 2500,
                    'text' => ['format' => ['type' => 'json_schema', 'name' => $dari ? 'dari_marks' : 'pashto_marks', 'strict' => true, 'schema' => $schema]],
                ]);
                $parts = collect($response->json('output', []))->flatMap(fn ($entry) => $entry['content'] ?? [])->all();
                $usage = ['prompt_tokens' => $response->json('usage.input_tokens'), 'output_tokens' => $response->json('usage.output_tokens')];
            } elseif ($provider === 'claude') {
                $schema['additionalProperties'] = false;
                $response = $http->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])
                    ->post('https://api.anthropic.com/v1/messages', [
                        'model' => $model, 'max_tokens' => 4096, 'system' => $instructions,
                        'messages' => [['role' => 'user', 'content' => $input]],
                        'output_config' => ['format' => ['type' => 'json_schema', 'schema' => $schema]],
                    ]);
                $parts = $response->json('content', []);
                $usage = ['prompt_tokens' => $response->json('usage.input_tokens'), 'output_tokens' => $response->json('usage.output_tokens')];
            } else {
                $response = $http->withHeaders(['x-goog-api-key' => $key])->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'systemInstruction' => ['parts' => [['text' => $instructions]]],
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
                $text = is_string($candidate)
                    ? Transplant::recover($input, $candidate, strict: $dari)
                    : null;
                if ($text === null || ! Marks::additions($input, $text, strict: $dari)) {
                    $text = null;
                    $code = 'invalid_marking';
                } else {
                    $raw = $candidate;
                    $repaired = $text !== $candidate;
                    if ($topUp && KabuliDari::missingWords(KabuliDari::verbPrefixes($text))) {
                        $code = 'incomplete_marking';
                    }
                }
            } else {
                $code = $this->failureCode($response);
            }
        } catch (ConnectionException $exception) {
            $code = preg_match('/cURL error 28|timed out/i', $exception->getMessage()) ? 'timeout' : 'provider_network';
        } catch (\Throwable) {
            $code = 'invalid_marking';
        }
        $elapsed = (int) ((hrtime(true) - $started) / 1e6);
        if ($role === 'main' && $code === 'provider_quota_exhausted') {
            rescue(fn () => Cache::put('harakat:cooldown:'.$provider, true, now()->addMinutes(15)), report: false);
        }
        $attempts[] = $entry = ['provider' => $provider, 'role' => $role, 'chunk' => $chunk, 'top_up' => $topUp, 'sent' => true,
            'code' => $code, 'repaired' => $repaired, 'latency_ms' => $elapsed];
        app(HarakatCallLog::class)->record($language, $entry);
        if ($context !== []) {
            $inputTokens = $usage['prompt_tokens'] ?? null;
            $outputTokens = $usage['output_tokens'] ?? null;
            if (is_int($inputTokens) && is_int($outputTokens)) {
                $usage['provider_cost_usd'] = ($inputTokens * ($provider === 'gemini' ? 2 : 8)
                    + ($outputTokens + (int) ($usage['thinking_tokens'] ?? 0)) * ($provider === 'gemini' ? 12 : 40)) / 1_000_000;
            }
            app(AIUsageTracker::class)->track([...$context, ...$usage, 'capability' => 'lyrics', 'provider' => $provider,
                'model' => $model, 'latency_ms' => $elapsed, 'status' => $code === null ? 'success' : ($code === 'timeout' ? 'timeout' : 'error'),
                'error_code' => $code, 'attempt_number' => count($attempts)]);
        }

        return $text;
    }

    private function failureCode(Response $response): string
    {
        $error = $response->json('error');
        $error = is_array($error) ? $error : [];
        $code = $error['code'] ?? $error['type'] ?? null;
        $message = $error['message'] ?? '';
        if (in_array($code, ['insufficient_quota', 'quota_exceeded', 'credit_balance_exhausted',
            'billing_hard_limit_reached', 'organization_spend_limit_exceeded', 'project_spend_limit_exceeded',
            'api_key_spend_limit_exceeded', 'organization_usage_limit_exceeded'], true)
            || (is_string($message) && preg_match('/credit balance|billing (?:is disabled|limit|hard limit)|quota (?:exceeded|exhausted)/i', $message))
            || collect($error['details'] ?? [])->contains(fn ($detail) => is_array($detail)
                && ($detail['@type'] ?? null) === 'type.googleapis.com/google.rpc.QuotaFailure')) {
            return 'provider_quota_exhausted';
        }

        return match ($response->status()) {
            401, 403 => 'provider_credentials_unavailable',
            429 => 'provider_rate_limited',
            default => 'provider_unavailable',
        };
    }

    public static function base(string $language): string
    {
        return $language === 'fa_af' ? self::DARI_INSTRUCTION : self::INSTRUCTION;
    }
    public static function fillInstruction(): string
    {
        return KabuliDari::RULES."\nReturn marked_lyrics with exactly one word per line in the same order. "
            .'For مې and نمې verb prefixes mark the stem, never the long vowel. Keep every letter and joiner unchanged. Add a short vowel or a valid sukun to every word.';
    }
}
