<?php

use App\Services\AudioValidationService;
use App\Services\LyricSyncExperiment;
use App\Services\PashtoLongSong;
use App\Services\PashtoTestExperiment;
use Illuminate\Support\Facades\Http;

require __DIR__.'/../../vendor/autoload.php';
require __DIR__.'/PashtoThreeMinuteText.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
umask(0077);

try {
    $directory = '/home/shrang/experiments/step14-poem3';
    $test = new PashtoTestExperiment(app(LyricSyncExperiment::class), $directory);
    $lock = fopen($directory.'/runner.lock', 'c');
    if (! flock($lock, LOCK_EX | LOCK_NB)) {
        throw new RuntimeException('Experiment already running.');
    }
    $data = $test->read('manifest.json');
    $poem = <<<'PASHTO'
ډکه د جمال او د جلال غرنۍ ژبه ده
وايې وره پښتو د مستانه موسيقۍ ژبه ده

ډول سره چې غبرګه شي ګډا ګډا ګډا شي نو
چوپو ګړنګونو کې يو شور شي او غوغا شي نو
والوزي يو سېل شي د مرغيو په هوا شي نو
څڼې د نښترو ورته ګډې په شغا شي نو
درد لري د مينې د شپونکي د شپېلۍ ژبه ده
وايې وره پښتو د مستانه موسيقۍ ژبه ده

خرپ د سپينې تورې چې په برم او په پرتم کې شي
حسن په درخو کې شي سرشاره په ادم کې شي
ناڅاپه نغمه شي د رباب په زيروبم کې شي
چيغه شي ټپه په خوبولي شومه دم کې شي
ستوري ورته غوږ دي د آسمان د سپوږمۍ ژبه ده
وايې وره پښتو د مستانه موسيقۍ ژبه ده

هر څو که د غرونو د اوبو غوندې بې رنګه ده
پښې يې پر اغزو ايښې دي سرې وينې ګلرنګه ده
پاس د ګل منار ته ور ختلې دنګه دنګه ده
ډېره خوږ اروا ده ته وا پېغله غنمرنګه ده
جار يې شم کاروانه د خوږې ښاپېرۍ ژبه ده
وايې وره پښتو د مستانه موسيقۍ ژبه ده
PASHTO;
    $planned = array_values(array_filter(['poem3-1', 'poem3-2'], fn ($slot) => ! isset($data['calls'][$slot])));
    $attempts = (int) ($data['attempts'] ?? 0);
    if ($attempts + count($planned) > 3) {
        throw new RuntimeException('Music call cap would be exceeded.');
    }
    if (! $planned) {
        exit(0);
    }
    $pipeline = app(PashtoLongSong::class);
    if (! isset($data['marking'])) {
        $data['original'] = $poem;
        $data['cleaned'] = PashtoThreeMinuteText::clean($poem);
        $data['marking'] = $pipeline->prepare($data['cleaned']);
        $test->write('manifest.json', $data);
    }
    if (! is_string($data['marking']['marked'] ?? null)) {
        $data['whole_poem_marking'] ??= $data['marking'];
        $parts = preg_split('/(\R(?:\h*\R)+)/u', $data['cleaned'], -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $index => $part) {
            if ($index % 2 !== 0) {
                continue;
            }
            $stanza = $data['stanza_marks'][$index] ?? [];
            if (! is_string($stanza['marked'] ?? null)) {
                $stanza = $pipeline->prepare($part);
                $data['stanza_marks'][$index] = $stanza;
                $test->write('manifest.json', $data);
            }
            if (! is_string($stanza['marked'])) {
                throw new RuntimeException('A stanza did not pass Pro marking.');
            }
            $parts[$index] = $stanza['marked'];
        }
        $data['marking'] = [
            'marked' => implode('', $parts), 'status' => 'marked_by_stanza', 'error' => null,
            'cost' => $data['whole_poem_marking']['cost'] + array_sum(array_column($data['stanza_marks'], 'cost')),
        ];
        $test->write('manifest.json', $data);
    }
    $marking = $data['marking'];
    if (! is_string($marking['marked']) || PashtoLongSong::additions(PashtoLongSong::normalize($data['cleaned']), $marking['marked']) === null) {
        throw new RuntimeException('No validated Pro marks for Poem 3.');
    }
    $structure = PashtoThreeMinuteText::structure($marking['marked']);
    $data['sent_text'] = $structure;
    $prompt = $pipeline->prompt($structure, 180, 'traditional Pashto folk, rubab, tabla, dhol', 'male',
        'Sing the lyrics exactly as written, word for word, in the given order. Follow every section in order. Use only instrumental playing for the intro, short rubab breaks and outro. Keep the breaks short so every supplied vocal line fits. Sing each written lyric line once at its written position.');
    if (preg_match('/\b(?:Hindi|Arabic|Urdu|Persian)\b/i', $prompt)) {
        throw new RuntimeException('Unexpected language name in the prompt.');
    }

    $key = config('ai.gemini.api_key');
    if (! $key) {
        throw new RuntimeException('Provider key unavailable.');
    }
    $request = Http::withHeaders(['x-goog-api-key' => $key, 'Api-Revision' => '2026-05-20'])->connectTimeout(8)->timeout(240);
    foreach ($planned as $slot) {
        $data['attempts'] = ++$attempts;
        $data['calls'][$slot] = ['status' => 'attempting'];
        $data['pairs'][$slot] = ['sides' => ['A' => $slot]];
        $data['poems'][$slot] = ['name' => 'Take '.substr($slot, -1)];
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
