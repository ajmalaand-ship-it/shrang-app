<?php

use App\Services\AudioValidationService;
use App\Services\LyricSyncExperiment;
use App\Services\PashtoLongSong;
use App\Services\PashtoTestExperiment;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
umask(0077);

try {
    $directory = '/home/shrang/experiments/step14-script-test';
    $test = new PashtoTestExperiment(app(LyricSyncExperiment::class), $directory);
    $lock = fopen($directory.'/runner.lock', 'c');
    if (! flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Experiment already running.');
    }
    $data = $test->read('manifest.json');
    $poem3 = (new PashtoTestExperiment(app(LyricSyncExperiment::class), '/home/shrang/experiments/step14-poem3'))->read('manifest.json');
    $plain = <<<'PASHTO'
ډکه د جمال او د جلال غرنۍ ژبه ده
وايې وره پښتو د مستانه موسيقۍ ژبه ده
ډول سره چې غبرګه شي ګډا ګډا ګډا شي نو
چوپو ګړنګونو کې يو شور شي او غوغا شي نو
والوزي يو سېل شي د مرغيو په هوا شي نو
څڼې د نښترو ورته ګډې په شغا شي نو
درد لري د مينې د شپونکي د شپېلۍ ژبه ده
وايې وره پښتو د مستانه موسيقۍ ژبه ده
PASHTO;
    $marked = implode("\n", array_slice(preg_split('/\R/u', $poem3['marking']['marked'], -1, PREG_SPLIT_NO_EMPTY), 0, 8));
    if (PashtoLongSong::additions($plain, $marked) === null) {
        throw new RuntimeException('Stored Pro-marked lines differ from the owner excerpt.');
    }
    $data['texts']['A'] = $marked;
    $data['texts']['B'] = '';
    if (! isset($data['order'])) {
        $data['order'] = ['a1', 'a2', 'c1', 'c2'];
        shuffle($data['order']);
    }
    $attempts = (int) ($data['attempts'] ?? 0);
    $planned = array_values(array_filter($data['order'], fn ($slot) => ! isset($data['calls'][$slot])));
    if ($attempts + count($planned) > 5) {
        throw new RuntimeException('Music call cap would be exceeded.');
    }
    if (! $planned) {
        exit(0);
    }

    $key = config('ai.gemini.api_key');
    if (! $key) {
        throw new RuntimeException('Provider key unavailable.');
    }
    $request = Http::withHeaders(['x-goog-api-key' => $key, 'Api-Revision' => '2026-05-20'])->connectTimeout(8)->timeout(240);
    if (! isset($data['texts']['C'])) {
        $instruction = 'Transliterate the supplied Pashto text into Devanagari for native Pashto singing. Do not translate, replace, omit or add words. Keep exactly eight lines in the same order, and one space-delimited target word for every source word at the same position. Keep repeated words. Use marked short vowels and sukun to choose vowel signs and halant. The following mappings are mandatory, with the appropriate vowel sign placed after the mapped consonant: څ→स, ږ→ग, ځ→ज़, ښ→श, ټ→ट, ډ→ड, ړ→ड़, ڼ→ण, خ→ख़, غ→ग़, ق→क़, ف→फ़, ژ→झ़, ش→श, ز/ذ/ض/ظ→ज़, س/ص/ث→स, ت/ط→त, ح and consonantal ه→ह, ګ/گ→ग, ک→क, and ې→े. Preserve every required nukta, including on ग़, झ़ and क़. A word-final ه used as a vowel has no consonantal ह. Do not expand words with vowel sounds absent from the source. Return the script only in the requested JSON field.';
        $test->write('manifest.json', $data);
        $chunks = array_map(fn ($lines) => implode("\n", $lines), array_chunk(explode("\n", $marked), 2));
        $bodies = Http::pool(function ($pool) use ($chunks, $key, $instruction) {
            foreach ($chunks as $index => $chunk) {
                $pool->as((string) $index)->withHeaders(['x-goog-api-key' => $key])->connectTimeout(8)->timeout(90)
                    ->post('https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-pro-preview:generateContent', [
                        'systemInstruction' => ['parts' => [['text' => str_replace('exactly eight lines', 'exactly the supplied number of lines', $instruction)]]],
                        'contents' => [['parts' => [['text' => $chunk]]]],
                        'generationConfig' => [
                            'thinkingConfig' => ['thinkingLevel' => 'LOW'],
                            'responseMimeType' => 'application/json',
                            'responseSchema' => ['type' => 'OBJECT', 'properties' => ['devanagari' => ['type' => 'STRING']], 'required' => ['devanagari']],
                        ],
                    ]);
            }
        });
        $candidates = [];
        foreach ($chunks as $index => $chunk) {
            $response = $bodies[$index];
            $result = $response instanceof \Illuminate\Http\Client\Response
                ? json_decode((string) $response->json('candidates.0.content.parts.0.text'), true) : null;
            $candidates[$index] = [
                'text' => $result['devanagari'] ?? '',
                'usage' => $response instanceof \Illuminate\Http\Client\Response ? $response->json('usageMetadata') : null,
                'http' => $response instanceof \Illuminate\Http\Client\Response ? $response->status() : null,
            ];
        }
        $test->write('transliteration-candidate.json', $candidates);
        $text = implode("\n", array_column($candidates, 'text'));
        if (! validTransliteration($marked, $text)) {
            throw new RuntimeException('Transliteration did not meet the fixed mappings.');
        }
        $data['texts']['C'] = $text;
        $test->write('manifest.json', $data);
    }
    foreach ($planned as $slot) {
        $version = strtoupper($slot[0]);
        $prompt = app(PashtoLongSong::class)->prompt("[Verse]\n".$data['texts'][$version], 60, 'traditional Pashto folk, rubab, tabla, dhol', 'male',
            'Sing the lyrics exactly as written, word for word, in the given order.');
        if (preg_match('/\b(?:Hindi|Arabic|Urdu|Persian)\b/i', $prompt)) {
            throw new RuntimeException('Unexpected language name in the prompt.');
        }
        $data['attempts'] = ++$attempts;
        $data['calls'][$slot] = ['status' => 'attempting'];
        $data['pairs'][$slot] = ['sides' => ['A' => $slot]];
        $data['poems'][$slot] = ['name' => 'Script test recording'];
        $test->write('manifest.json', $data);

        try {
            $response = $request->post('https://generativelanguage.googleapis.com/v1beta/interactions', [
                'model' => 'lyria-3.5', 'input' => $prompt,
            ]);
            $body = $response->json();
            $audio = null;
            $text = [];
            foreach (data_get($body, 'steps', []) as $step) {
                foreach ($step['content'] ?? [] as $part) {
                    if (($part['type'] ?? '') === 'audio' && is_string($part['data'] ?? null)) {
                        $audio ??= app(AudioValidationService::class)->decode($part['data']);
                    } elseif (($part['type'] ?? '') === 'text' && is_string($part['text'] ?? null)) {
                        $text[] = $part['text'];
                    }
                }
            }
            $result = ['status' => 'error', 'http' => $response->status(), 'duration' => null];
            $reason = implode(' ', array_filter([
                data_get($body, 'error.code'), data_get($body, 'error.status'), data_get($body, 'error.message'), data_get($body, 'status'),
            ], 'is_string'));
            if (preg_match('/safety|prohibited_content|recitation|content_blocked/i', $reason, $match)) {
                $result['status'] = 'blocked';
                $result['reason'] = strtoupper($match[0]);
            } elseif ($response->successful() && $audio !== null) {
                $path = $directory.'/'.$slot.'.mp3';
                if (file_put_contents($path, $audio) === strlen($audio)) {
                    $duration = app(AudioValidationService::class)->probeMp3($path)['duration_seconds'] ?? null;
                    if ($duration !== null) {
                        $result = ['status' => 'ready', 'http' => $response->status(), 'duration' => $duration];
                    }
                }
            }
            $test->write($slot.'-provider-text.json', ['text' => $text]);
        } catch (Throwable) {
            $result = ['status' => 'error', 'reason' => 'transport_or_processing_failure'];
        }
        $data['calls'][$slot] = $result + ['version' => $version];
        $test->write('manifest.json', $data);
        printf("%s %s %.2f seconds\n", $slot, $result['status'], $result['duration'] ?? 0);
    }
} catch (Throwable $exception) {
    fprintf(STDERR, "Private experiment stopped at line %d (%s).\n", $exception->getLine(), $exception::class);
    exit(1);
}

function validTransliteration(string $source, string $target): bool
{
    $map = [
        'څ'=>'स','ږ'=>'ग','ځ'=>'ज़','ښ'=>'श','ټ'=>'ट','ډ'=>'ड','ړ'=>'ड़','ڼ'=>'ण',
        'خ'=>'ख़','غ'=>'ग़','ق'=>'क़','ف'=>'फ़','ژ'=>'झ़','ش'=>'श',
        'ز'=>'ज़','ذ'=>'ज़','ض'=>'ज़','ظ'=>'ज़','س'=>'स','ص'=>'स','ث'=>'स',
        'ت'=>'त','ط'=>'त','ح'=>'ह','ه'=>'ह','ګ'=>'ग','گ'=>'ग','ک'=>'क','ې'=>'े',
    ];
    $from = explode("\n", $source);
    $to = explode("\n", $target);
    if (count($from) !== count($to) || ! preg_match('/\A[\p{Devanagari} \n]+\z/u', $target)) {
        return false;
    }
    foreach ($from as $i => $line) {
        $original = explode(' ', $line);
        $converted = explode(' ', $to[$i]);
        if (count($original) !== count($converted)) {
            return false;
        }
        foreach ($original as $j => $word) {
            $letters = mb_str_split(preg_replace(PashtoLongSong::MARKS, '', $word));
            $expected = [];
            foreach ($letters as $k => $letter) {
                if (isset($map[$letter]) && ! ($letter === 'ه' && $k === count($letters) - 1)) {
                    $expected[] = Normalizer::normalize($map[$letter], Normalizer::FORM_D);
                }
            }
            $tokens = Normalizer::normalize($converted[$j], Normalizer::FORM_D);
            $cursor = 0;
            foreach ($expected as $required) {
                // A bare consonant is distinct from its nukta variant.
                if (! preg_match('/'.preg_quote($required, '/').'(?!\x{093C})/u', $tokens, $found, PREG_OFFSET_CAPTURE, $cursor)) {
                    return false;
                }
                $cursor = $found[0][1] + strlen($found[0][0]);
            }
            if ($tokens === '') {
                return false;
            }
        }
    }

    return true;
}
