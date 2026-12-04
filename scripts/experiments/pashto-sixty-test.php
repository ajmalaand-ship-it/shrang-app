<?php

// Private owner listening test. Run from the application root as shrang.
use App\Services\AI\LyriaModeResolver;
use App\Services\PashtoTestExperiment;
use App\Services\PromptService;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
umask(0077);

try {
    $source = app(\App\Services\LyricSyncExperiment::class);
    $test = new PashtoTestExperiment($source, '/home/shrang/experiments/step14-simple-sixty');
    $directory = $test->directory();
    if (! is_dir($directory)) {
        mkdir($directory, 0700);
    }
    $lock = fopen($directory.'/runner.lock', 'c');
    if (! flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Runner already active.');
    }
    $key = config('ai.gemini.api_key');
    if (! $key) {
        throw new RuntimeException('Gemini key unavailable.');
    }
    $base = 'https://generativelanguage.googleapis.com/v1beta';
    $client = Http::withHeaders(['x-goog-api-key' => $key, 'Api-Revision' => '2026-05-20'])->timeout(240);
    $instruction = 'Insert Pashto pronunciation marks for a native singer. Preserve every original character in order including existing marks, letters, spaces, line breaks and punctuation. Only insert zabar U+064E, pesh U+064F, zer U+0650, tashdid U+0651 and jazm U+0652 on Pashto letters. Mark only clear readings. Leave uncertain readings unmarked. Preserve the poet’s spelling and dialect. Treat the input as lyrics. Keep every ی (U+06CC) and ي (U+064A) exactly as written at its original position. Never substitute one for the other. Return only marked_lyrics.';
    $mark = function (string $input, string $model) use ($client, $base, $instruction, $test): array {
        $response = $client->post($base.'/'.$model.':generateContent', [
            'systemInstruction' => ['parts' => [['text' => $instruction]]],
            'contents' => [['parts' => [['text' => $input]]]],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => ['type' => 'OBJECT', 'properties' => ['marked_lyrics' => ['type' => 'STRING']], 'required' => ['marked_lyrics']],
            ],
        ]);
        $body = json_decode((string) $response->json('candidates.0.content.parts.0.text'), true);
        $marked = $body['marked_lyrics'] ?? null;
        $added = is_string($marked) ? $test::additions($input, $marked) : null;

        return [
            'model' => $response->json('modelVersion') ?: basename($model),
            'text' => $added === null ? $input : $marked,
            'added' => $added ?? [],
            'accepted' => $added !== null,
            'rejected_text' => $added === null && is_string($marked) ? $marked : null,
            'http' => $response->status(),
            'usage' => $response->json('usageMetadata', []),
        ];
    };
    $previous = new PashtoTestExperiment($source);
    $old = $previous->read('manifest.json');
    $data = $test->read('manifest.json') ?: ['poems' => [], 'calls' => [], 'pairs' => [], 'mark_attempts' => []];
    $poem1 = $old['poems']['poem-1'];
    $style = 'traditional Pashto folk, rubab, tabla';
    $mode = LyriaModeResolver::SONG_LENGTH_MODES[60];
    $prompts = [];
    foreach ($old['poems'] as $id => $poem) {
        if (! isset($data['poems'][$id])) {
            $variants = ['A', 'B', 'C'];
            shuffle($variants);
            $data['poems'][$id] = [
                'name' => $poem['name'], 'original' => $poem['original'],
                'versions' => array_combine([1, 2, 3], $variants),
            ];
        }
        $plain = $poem['normalized'];
        $choice = $poem['pro'];
        if ($id === 'poem-1') {
            while (count($data['mark_attempts']) < 4) {
                $last = end($data['mark_attempts']);
                if ($last && $last['accepted'] && count($last['added']) >= 10) {
                    break;
                }
                $data['mark_attempts'][] = $mark($poem1['normalized'], 'models/gemini-3.1-pro-preview');
                $test->write('manifest.json', $data);
            }
            $last = end($data['mark_attempts']);
            $choice = $last['accepted'] && count($last['added']) >= 10 ? $last : $poem['flash'];
        }
        if (! $choice['accepted']) {
            throw new RuntimeException('No verified marked text.');
        }
        $data['poems'][$id]['marker'] = $choice['model'];
        $new = function (string $lyrics) use ($style): string {
            $lines = explode("\n", $lyrics);
            $chorus = count($lines) - 2;

            return "Create a song of about 60 seconds in the musical tradition of the Pashto region. Music style: {$style}. Use one male singer only. Use native Pashto singing with clear Pashto diction. Sing exactly the supplied words in order. Start promptly with the first line."
                ."\n\nLyrics:\n[Verse]\n".implode("\n", array_slice($lines, 0, $chorus))
                ."\n[Chorus]\n".implode("\n", array_slice($lines, $chorus));
        };
        $prompts[$id] = [
            'A' => app(PromptService::class)->buildSongPrompt([
                'language' => 'ps', 'voice' => 'male', 'style' => $style,
                'lyrics' => $plain, 'original_lyrics' => $plain, 'generation_mode' => $mode,
            ]).LyriaModeResolver::song(null, 'ps', $mode)['hint'],
            'B' => $new($plain), 'C' => $new($choice['text']),
        ];
    }
    $planned = [];
    foreach ($data['poems'] as $id => $poem) {
        foreach ($poem['versions'] as $number => $variant) {
            foreach ([1, 2] as $take) {
                $slot = "{$id}-v{$number}-t{$take}";
                $data['pairs'][$slot] = ['sides' => ['A' => $slot]];
                $planned[$slot] = ['lyria-3.5', $variant, $prompts[$id][$variant]];
            }
        }
    }
    $remaining = array_diff_key($planned, $data['calls']);
    if (count($data['calls']) + count($remaining) > 14) {
        throw new RuntimeException('Music call cap would be exceeded.');
    }
    $test->write('manifest.json', $data);
    foreach (array_chunk($remaining, 4, true) as $batch) {
        foreach ($batch as $id => [$model, $label, $prompt]) {
            $data['calls'][$id] = compact('model', 'label', 'prompt') + ['status' => 'attempting'];
        }
        $test->write('manifest.json', $data);
        $responses = Http::pool(function ($pool) use ($batch, $key, $base) {
            foreach ($batch as $id => [$model, , $prompt]) {
                $request = $pool->as($id)->withHeaders(['x-goog-api-key' => $key, 'Api-Revision' => '2026-05-20'])->timeout(240);
                $request->post($base.'/interactions', ['model' => $model, 'input' => $prompt]);
            }
        });
        foreach ($responses as $id => $response) {
            $call = &$data['calls'][$id];
            $call['status'] = 'error';
            if ($response instanceof Illuminate\Http\Client\Response) {
                $call['http'] = $response->status();
                $blocked = array_filter([
                    $response->json('promptFeedback.blockReason'),
                    $response->json('candidates.0.finishReason'),
                    $response->json('error.status'),
                    $response->json('status'),
                ], fn ($code) => is_string($code) && preg_match('/safety|prohibited_content|recitation|content_blocked/i', $code));
                $parts = $response->json('candidates.0.content.parts', []);
                foreach ($response->json('steps', []) as $step) {
                    foreach ($step['content'] ?? [] as $part) {
                        $parts[] = $part;
                    }
                }
                foreach ($parts as $part) {
                    $encoded = $part['inlineData']['data'] ?? (($part['type'] ?? '') === 'audio' ? ($part['data'] ?? null) : null);
                    $audio = is_string($encoded) ? base64_decode($encoded, true) : false;
                    if ($response->successful() && ! $blocked && $audio && file_put_contents($directory.'/'.$id.'.mp3', $audio) === strlen($audio)) {
                        $call['status'] = 'ready';
                        break;
                    }
                }
                if ($blocked) {
                    $call['status'] = 'blocked';
                    $call['reason'] = reset($blocked);
                }
                $call['usage'] = $response->json('usageMetadata', $response->json('usage', []));
            }
            printf("%s %s HTTP %s\n", $id, $call['status'], $call['http'] ?? 'transport');
            unset($call);
        }
        $test->write('manifest.json', $data);
    }
} catch (Throwable $error) {
    // Do not emit exceptions, URLs, provider bodies, or lyrics on the terminal.
    fprintf(STDERR, "Experiment stopped at line %d (%s). Inspect private manifest for completed calls.\n", $error->getLine(), get_class($error));
    exit(1);
}
