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
    $directory = '/home/shrang/experiments/step14-three-minute';
    $test = new PashtoTestExperiment(app(LyricSyncExperiment::class), $directory);
    $lock = fopen($directory.'/runner.lock', 'c');
    if (! flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Experiment already running.');
    }
    $data = $test->read('manifest.json');
    $poem = app(PashtoTestExperiment::class)->read('manifest.json')['poems']['poem-2'];
    if (! $poem['pro']['accepted'] || PashtoLongSong::additions($poem['normalized'], $poem['pro']['text']) === null) {
        throw new RuntimeException('Previous Pro-marked input failed validation.');
    }
    $lines = preg_split('/\R/u', $poem['pro']['text'], -1, PREG_SPLIT_NO_EMPTY);
    if (count($lines) !== 6) {
        throw new RuntimeException('Expected three couplets.');
    }
    [$first, $second, $third] = array_map(fn (array $pair) => implode("\n", $pair), array_chunk($lines, 2));
    $structure = "[Intro]\n\n[Verse 1]\n{$first}\n\n[Chorus]\n{$first}\n\n[Instrumental break]\n\n[Verse 2]\n{$second}\n\n[Chorus]\n{$first}\n\n[Instrumental break]\n\n[Verse 3]\n{$third}\n\n[Chorus]\n{$first}\n\n[Outro]";
    $prompt = app(PashtoLongSong::class)->prompt($structure, 180, 'traditional Pashto folk, rubab, tabla', 'male',
        'Follow the full section order. The intro is instrumental rubab, the two breaks are instrumental rubab solos, and the outro is instrumental. Use instrumental music to fill the three-minute duration. Sing only the lines under the verse and chorus headings. Leave all instrumental sections free of vocals and spoken words.');
    $planned = array_values(array_filter(['structured-1', 'structured-2'], fn ($slot) => ! isset($data['calls'][$slot])));
    $attempts = (int) ($data['structured_attempts'] ?? 0);
    if ($attempts + count($planned) > 4) {
        throw new RuntimeException('Music call cap would be exceeded.');
    }

    $key = config('ai.gemini.api_key');
    if (! $key) {
        throw new RuntimeException('Provider key unavailable.');
    }
    $request = Http::withHeaders(['x-goog-api-key' => $key, 'Api-Revision' => '2026-05-20'])->connectTimeout(8)->timeout(240);
    foreach ($planned as $slot) {
        $data['structured_attempts'] = ++$attempts;
        $data['calls'][$slot] = ['status' => 'attempting'];
        $data['pairs'][$slot] = ['sides' => ['A' => $slot]];
        $data['poems'][$slot] = ['name' => 'Structured take '.substr($slot, -1)];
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
        $data['calls'][$slot] = $result;
        $test->write('manifest.json', $data);
        printf("%s %s %.2f seconds\n", $slot, $result['status'], $result['duration'] ?? 0);
    }
} catch (Throwable $exception) {
    fprintf(STDERR, "Private experiment stopped at line %d (%s).\n", $exception->getLine(), $exception::class);
    exit(1);
}
