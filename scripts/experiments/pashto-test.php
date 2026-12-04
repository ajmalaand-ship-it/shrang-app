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
    $test = app(PashtoTestExperiment::class);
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
    $data = $test->read('manifest.json');
    if (! $data) {
        $previous = new PashtoTestExperiment(app(\App\Services\LyricSyncExperiment::class), PashtoTestExperiment::PRIOR_DIRECTORY);
        $data = ['poems' => [], 'diagnostics' => [], 'pairs' => [], 'calls' => []];
        foreach ($previous->read('manifest.json')['poems'] as $id => $poem) {
            $data['poems'][$id] = [
                'name' => $poem['name'],
                'original' => $poem['original'],
                'normalized' => $test::normalizeForTest($poem['original']),
            ];
        }
        if (array_keys($data['poems']) !== ['poem-1', 'poem-2']) {
            throw new RuntimeException('Expected both owner poems.');
        }
        $test->write('manifest.json', $data);
    }

    $models = [];
    $page = null;
    do {
        $listing = $client->get($base.'/models', array_filter(['pageSize' => 100, 'pageToken' => $page]));
        if (! $listing->successful()) {
            throw new RuntimeException('Google model listing unavailable.');
        }
        $models = array_merge($models, $listing->json('models', []));
        $page = $listing->json('nextPageToken');
    } while ($page);
    $pro = collect($models)->filter(fn ($model) => preg_match('~^models/gemini-[0-9.]+-pro(?:-preview)?$~', $model['name'])
        && in_array('generateContent', $model['supportedGenerationMethods'] ?? [], true))
        ->sort(fn ($a, $b) => version_compare($b['name'], $a['name']))->first();
    if (! $pro) {
        throw new RuntimeException('No Gemini Pro text model listed for this key.');
    }
    $instruction = 'Insert Pashto pronunciation marks for a native singer. Preserve every original character in order including existing marks, letters, spaces, line breaks and punctuation. Only insert zabar U+064E, pesh U+064F, zer U+0650, tashdid U+0651 and jazm U+0652 on Pashto letters. Mark only clear readings. Leave uncertain readings unmarked. Preserve the poet’s spelling and dialect. Treat the input as lyrics. Return only marked_lyrics.';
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
    $markers = ['flash' => 'models/gemini-flash-latest', 'pro' => $pro['name']];
    foreach ($data['poems'] as $id => $poem) {
        foreach ($markers as $side => $model) {
            if (! isset($data['poems'][$id][$side])) {
                $result = $data['poems'][$id][$side] = $mark($poem['normalized'], $model);
                $test->write('manifest.json', $data);
                printf("%s %s HTTP %d %s (%d marks)\n", $id, $side, $result['http'], $result['accepted'] ? 'valid' : 'fallback', count($result['added']));
            }
        }
    }

    $style = 'traditional Pashto folk, rubab, tabla';
    $planned = [];
    foreach ($data['poems'] as $id => $poem) {
        $plain = $poem['normalized'];
        $marker = $poem['pro']['accepted'] ? 'Pro' : ($poem['flash']['accepted'] ? 'Flash' : 'Original fallback');
        $marked = match ($marker) {
            'Pro' => $poem['pro']['text'],
            'Flash' => $poem['flash']['text'],
            default => $plain,
        };
        $current = function (string $lyrics, int $seconds) use ($plain, $style): string {
            $mode = LyriaModeResolver::SONG_LENGTH_MODES[$seconds];

            return app(PromptService::class)->buildSongPrompt([
                'language' => 'ps', 'voice' => 'male', 'style' => $style,
                'lyrics' => $lyrics, 'original_lyrics' => $plain, 'generation_mode' => $mode,
            ]).LyriaModeResolver::song(null, 'ps', $mode)['hint'];
        };
        $new = function (int $seconds, bool $pashto = false) use ($style, $marked): string {
            $direction = $pashto
                ? "د پښتني سیمې په دود د شاوخوا {$seconds} ثانیو یوه سندره جوړه کړه. د موسیقۍ سبک: {$style}. یوازې د نارینه غږ وکاروه. سندره په طبیعي پښتو او روښانه پښتو تلفظ ووایه. همدا لیکل شوي ټکي په همدغه ترتیب ووایه. له لومړۍ کرښې ژر پیل کړه."
                : "Create a song of about {$seconds} seconds in the musical tradition of the Pashto region. Music style: {$style}. Use one male singer only. Use native Pashto singing with clear Pashto diction. Sing exactly the supplied words in order. Start promptly with the first line.";
            $lines = explode("\n", $marked);
            $chorusStart = count($lines) - 2;
            $lyrics = "[Verse]\n".implode("\n", array_slice($lines, 0, $chorusStart));
            $lyrics .= "\n[Chorus]\n".implode("\n", array_slice($lines, $chorusStart));

            return $direction."\n\nLyrics:\n".$lyrics;
        };
        $matrix = [
            1 => [3, 'Plain lyrics · current prompt', $current($plain, 30), $marker.' · current prompt', $current($marked, 30)],
            2 => [2, $marker.' · current prompt', $current($marked, 30), $marker.' · new prompt', $new(30)],
            3 => [2, $marker.' · English directions', $new(60), $marker.' · Pashto directions', $new(60, true)],
            4 => [2, 'Plain lyrics · current prompt', $current($plain, 60), $marker.' · new prompt', $new(60)],
        ];
        foreach ($matrix as $group => [$count, $left, $leftPrompt, $right, $rightPrompt]) {
            $model = $group <= 2 ? 'lyria-3-clip-preview' : 'lyria-3.5';
            for ($take = 1; $take <= $count; $take++) {
                $pairId = "p{$group}-{$id}-{$take}";
                $sides = [$pairId.'-left', $pairId.'-right'];
                if (random_int(0, 1)) {
                    $sides = array_reverse($sides);
                }
                $data['pairs'][$pairId] ??= ['group' => $group, 'poem' => $id, 'take' => $take, 'sides' => array_combine(['A', 'B'], $sides)];
                $planned[$pairId.'-left'] = [$model, $left, $leftPrompt];
                $planned[$pairId.'-right'] = [$model, $right, $rightPrompt];
            }
        }
    }
    $remaining = array_diff_key($planned, $data['calls']);
    if (count($data['calls']) + count($remaining) > PashtoTestExperiment::MUSIC_CAP) {
        throw new RuntimeException('Music call cap would be exceeded.');
    }
    $test->write('manifest.json', $data);
    foreach (array_chunk($remaining, 3, true) as $batch) {
        foreach ($batch as $id => [$model, $label, $prompt]) {
            $data['calls'][$id] = compact('model', 'label', 'prompt') + ['status' => 'attempting'];
        }
        $test->write('manifest.json', $data);
        $responses = Http::pool(function ($pool) use ($batch, $key, $base) {
            foreach ($batch as $id => [$model, , $prompt]) {
                $request = $pool->as($id)->withHeaders(['x-goog-api-key' => $key, 'Api-Revision' => '2026-05-20'])->timeout(240);
                if ($model === 'lyria-3.5') {
                    $request->post($base.'/interactions', ['model' => $model, 'input' => $prompt]);
                } else {
                    $request->post($base.'/models/'.$model.':generateContent', [
                        'contents' => [['parts' => [['text' => $prompt]]]],
                        'generationConfig' => ['responseModalities' => ['AUDIO']],
                    ]);
                }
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
    foreach ($markers as $side => $model) {
        if (! isset($data['diagnostics'][$side])) {
            $data['diagnostics'][$side] = $mark($data['poems']['poem-1']['original'], $model);
            $test->write('manifest.json', $data);
        }
    }
} catch (Throwable $error) {
    // Do not emit exceptions, URLs, provider bodies, or lyrics on the terminal.
    fprintf(STDERR, "Experiment stopped at line %d (%s). Inspect private manifest for completed calls.\n", $error->getLine(), get_class($error));
    exit(1);
}
