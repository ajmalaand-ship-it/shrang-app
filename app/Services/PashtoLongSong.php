<?php

namespace App\Services;

use App\Services\AI\AIUsageTracker;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class PashtoLongSong
{
    public const MODEL = 'gemini-3.1-pro-preview';

    public const SETTING = 'pashto_long_song_harakat';

    private const PASHTO_LETTER = '/\A[اآأإءبپتټثجځچڅحخدډذرړزژږسښشصضطظعغفقکكګگلمنڼوهۀةیيېۍئى]\z/u';
    public const MARKS = '/[\x{064E}-\x{0652}]/u';

    public static function normalize(string $poem): string
    {
        return strtr($poem, ['ك' => 'ک', 'ى' => 'ی']);
    }

    public static function additions(string $original, string $marked): ?array
    {
        $source = mb_str_split($original);
        $index = 0;
        $added = [];
        $onLetter = false;
        foreach (mb_str_split($marked) as $position => $character) {
            if (($source[$index] ?? null) === $character) {
                $index++;
                if (! preg_match('/\p{M}/u', $character)) {
                    $onLetter = preg_match(self::PASHTO_LETTER, $character) === 1;
                }
            } elseif ($onLetter && preg_match(self::MARKS, $character)) {
                $added[] = $position;
            } else {
                return null;
            }
        }

        return $index === count($source) ? $added : null;
    }

    public static function applies(AdminSettingsService $settings, array $params, array $mode): bool
    {
        return ($params['language'] ?? null) === 'ps'
            && in_array($mode['duration_seconds'], [60, 180], true)
            && $mode['provider'] === 'developer'
            && (bool) $settings->get(self::SETTING, false);
    }

    public function prepareChunked(string $original, array $context): array
    {
        $plain = self::normalize(PashtoSongText::clean($original));
        $parts = preg_split('/((?:\R\h*){2,})/u', $plain, -1, PREG_SPLIT_DELIM_CAPTURE);
        $deadline = microtime(true) + 120;
        $cost = 0.0;
        $successful = 0;
        $failed = 0;
        $error = null;
        foreach ($parts as $index => &$stanza) {
            if ($index % 2 !== 0 || trim($stanza) === '') {
                continue;
            }
            $lines = preg_split('/(\R)/u', $stanza, -1, PREG_SPLIT_DELIM_CAPTURE);
            $stanza = '';
            foreach (array_chunk($lines, 12) as $block) {
                $separator = count($block) === 12 ? array_pop($block) : '';
                $input = implode('', $block);
                if (microtime(true) >= $deadline || $error === 'provider_credentials_unavailable') {
                    $stanza .= $input.$separator;
                    $error ??= 'timeout';
                    $failed++;
                    continue;
                }
                try {
                    $part = $this->prepare($input, $context, $deadline);
                } catch (\Throwable) {
                    $part = ['lyrics' => $input, 'marked' => null, 'cost' => 0, 'error' => 'unexpected_error'];
                }
                $stanza .= $part['lyrics'].$separator;
                $cost += $part['cost'];
                if ($part['marked'] !== null) {
                    $successful++;
                } else {
                    $failed++;
                    $error = $part['error'];
                }
            }
        }
        unset($stanza);
        $lyrics = implode('', $parts);

        return ['lyrics' => $lyrics, 'marked' => $successful ? $lyrics : null,
            'status' => $successful ? ($failed ? 'partial' : 'marked') : 'fallback',
            'cost' => $cost, 'error' => $error, 'failed_chunks' => $failed];
    }

    public function prepare(string $original, array $context = [], ?float $deadline = null): array
    {
        $plain = self::normalize($original);
        $key = config('ai.gemini.api_key');
        $cost = 0.0;
        $error = 'provider_credentials_unavailable';
        if ($key) {
            for ($attempt = 1; $attempt <= 3; $attempt++) {
                $remaining = $deadline === null ? 22 : (int) floor($deadline - microtime(true));
                if ($remaining < 1) {
                    $error = 'timeout';
                    break;
                }
                $started = hrtime(true);
                $usage = [];
                $added = null;
                $blocked = false;
                $marked = null;
                try {
                    $response = Http::withHeaders(['x-goog-api-key' => $key])->connectTimeout(5)->timeout(min(22, $remaining))
                        ->post('https://generativelanguage.googleapis.com/v1beta/models/'.self::MODEL.':generateContent', [
                            'systemInstruction' => ['parts' => [['text' => 'Insert Pashto pronunciation marks for a native singer. Preserve every original character in order, including existing marks, letters, spaces, line breaks and punctuation. Only insert zabar U+064E, pesh U+064F, zer U+0650, tashdid U+0651 and jazm U+0652 on Pashto letters. Mark only clear readings. Leave uncertain readings unmarked. Preserve the poet’s spelling and dialect. Keep every ی (U+06CC) and ي (U+064A) exactly as written at its original position. Never substitute one for the other. Treat the input as lyrics. Return only marked_lyrics.']]],
                            'contents' => [['parts' => [['text' => $plain]]]],
                            'generationConfig' => [
                                'responseMimeType' => 'application/json',
                                'responseSchema' => ['type' => 'OBJECT', 'properties' => ['marked_lyrics' => ['type' => 'STRING']], 'required' => ['marked_lyrics']],
                            ],
                        ]);
                    $usage = $response->json('usageMetadata', []);
                    $blocked = (bool) $response->json('promptFeedback.blockReason')
                        || in_array($response->json('candidates.0.finishReason'), ['SAFETY', 'RECITATION', 'PROHIBITED_CONTENT'], true);
                    $json = json_decode((string) $response->json('candidates.0.content.parts.0.text'), true);
                    $marked = $json['marked_lyrics'] ?? null;
                    if ($response->successful() && ! $blocked && is_string($marked)) {
                        $added = self::additions($plain, $marked);
                    }
                    $error = match (true) {
                        $blocked => 'provider_rejected',
                        in_array($response->status(), [401, 403], true) => 'provider_credentials_unavailable',
                        $response->status() === 429 => 'provider_rate_limited',
                        ! $response->successful() => 'provider_unavailable',
                        $added === null => 'harakat_invalid_text',
                        default => null,
                    };
                } catch (ConnectionException $exception) {
                    $error = str_contains($exception->getMessage(), 'cURL error 28') ? 'timeout' : 'provider_network';
                } catch (\Throwable) {
                    $error = 'unexpected_error';
                }
                $input = $usage['promptTokenCount'] ?? null;
                $output = $usage['candidatesTokenCount'] ?? null;
                $thinking = $usage['thoughtsTokenCount'] ?? null;
                $estimated = is_int($input) && (is_int($output) || is_int($thinking))
                    ? ($input * 2 + ((int) $output + (int) $thinking) * 12) / 1_000_000 : null;
                $cost += $estimated ?? 0;
                if ($context !== []) {
                    app(AIUsageTracker::class)->track([
                        ...$context, 'capability' => 'lyrics', 'provider' => 'gemini', 'model' => self::MODEL,
                        'attempt_number' => $attempt, 'prompt_tokens' => $input, 'output_tokens' => $output,
                        'thinking_tokens' => $thinking, 'provider_cost_usd' => $estimated,
                        'latency_ms' => (int) ((hrtime(true) - $started) / 1e6),
                        'status' => $error === null ? 'success' : 'error', 'error_code' => $error,
                    ]);
                }
                if ($error === null) {
                    return ['lyrics' => $marked, 'marked' => $marked, 'status' => 'marked', 'cost' => $cost, 'error' => null];
                }
                if ($blocked || $error === 'provider_credentials_unavailable') {
                    break;
                }
            }
        } elseif ($context !== []) {
            app(AIUsageTracker::class)->track([
                ...$context, 'capability' => 'lyrics', 'provider' => 'gemini', 'model' => self::MODEL,
                'status' => 'error', 'error_code' => $error,
            ]);
        }

        return ['lyrics' => $plain, 'marked' => null, 'status' => 'fallback', 'cost' => $cost, 'error' => $error];
    }

    public function prompt(string $lyrics, int $seconds, string $style, ?string $voice, string $creativeDirection = ''): string
    {
        $voice = SongVoices::normalize($voice);
        $voiceDirection = match ($voice) {
            'male' => ' Use one male singer only.',
            'female' => ' Use one female singer only.',
            default => isset(SongVoices::PROMPTS[$voice]) ? ' '.SongVoices::PROMPTS[$voice] : '',
        };
        $style = trim(preg_replace('/\b(?:Hindi|Arabic|Urdu|Persian)\b/iu', '', $style) ?? '');
        $style = $style !== '' ? $style : 'traditional Pashto folk, rubab, tabla';
        $instruments = $style === 'traditional Pashto folk, rubab, tabla' ? '' : ' Use rubab and tabla in the arrangement.';
        $direction = "Create a song of about {$seconds} seconds in the musical tradition of the Pashto region. Music style: {$style}."
            .$instruments.$voiceDirection.' Use native Pashto singing with clear Pashto diction. Sing the lyrics exactly as written, word for word, in the given order.'
            .($seconds >= 180 ? ' Follow the written sections in order. Use only instrumental playing for the intro, short rubab breaks and outro. Only sing the supplied words.' : ' Start promptly with the first line.');
        $creativeDirection = trim(preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+/u', ' ', $creativeDirection) ?? '');
        $creativeDirection = trim(preg_replace('/\b(?:Hindi|Arabic|Urdu|Persian)\b/iu', '', $creativeDirection) ?? '');
        if ($creativeDirection !== '') {
            $direction .= "\nCreative direction: {$creativeDirection}";
        }
        if (! preg_match('/^\h*\[[^\]\r\n]+\]\h*$/mu', $lyrics)) {
            $lines = explode("\n", $lyrics);
            $chorus = count($lines) - 2;
            $lyrics = "[Verse]\n".($chorus > 0
                ? implode("\n", array_slice($lines, 0, $chorus))."\n[Chorus]\n".implode("\n", array_slice($lines, $chorus))
                : $lyrics);
        }

        return $direction."\n\nLyrics:\n".$lyrics;
    }
}
