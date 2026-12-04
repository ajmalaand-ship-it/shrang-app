<?php

use App\Services\AI\LyriaProvider;
use App\Services\AudioValidationService;
use App\Services\LyricSyncExperiment;
use App\Services\PashtoLongSong;
use App\Services\PashtoTestExperiment;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->useEnvironmentPath('/home/shrang/laravel-app');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
umask(0077);

try {
    $directory = '/home/shrang/experiments/step14-three-minute';
    $lock = fopen($directory.'/runner.lock', 'c');
    if (! flock($lock, LOCK_EX | LOCK_NB)) {
        exit(1);
    }
    $test = new PashtoTestExperiment(app(LyricSyncExperiment::class), $directory);
    $data = $test->read('manifest.json');
    if (($data['attempts'] ?? 0) >= 2 || ($data['calls']['three-minute']['status'] ?? '') === 'ready') {
        exit(1);
    }
    $original = app(PashtoTestExperiment::class)->read('manifest.json')['poems']['poem-2']['original'];
    $pipeline = app(PashtoLongSong::class);
    $marked = $pipeline->prepare($original);
    $prompt = $pipeline->prompt($marked['lyrics'], 180, 'traditional Pashto folk, rubab, tabla', 'male');
    $priorCost = (float) ($data['marking_cost'] ?? 0);
    $data = [
        'attempts' => ($data['attempts'] ?? 0) + 1, 'marking_status' => $marked['status'],
        'marking_error' => $marked['error'], 'marking_cost' => $priorCost + $marked['cost'],
        'pairs' => ['three-minute' => ['sides' => ['A' => 'three-minute']]],
        'poems' => ['three-minute' => ['name' => 'Three-minute check']],
        'calls' => ['three-minute' => ['status' => 'attempting']],
    ];
    $test->write('manifest.json', $data);
    $result = app(LyriaProvider::class)->longSongInteraction($prompt, 180);
    $audio = app(AudioValidationService::class)->decode($result['audio_data'] ?? '');
    $path = $directory.'/three-minute.mp3';
    if ($audio !== null && file_put_contents($path, $audio) === strlen($audio)) {
        $probe = app(AudioValidationService::class)->probeMp3($path);
    }
    $data['duration'] = $probe['duration_seconds'] ?? null;
    $data['calls']['three-minute']['status'] = $data['duration'] ? 'ready' : 'error';
    $data['error'] = $result['error'] ?? ($data['duration'] ? null : 'invalid_audio');
    $test->write('manifest.json', $data);
    printf("Music attempt %d: %s; marks %s; duration %.2f seconds; marking estimate %.6f USD\n",
        $data['attempts'], $data['calls']['three-minute']['status'], $marked['status'], $data['duration'], $data['marking_cost']);
} catch (Throwable $exception) {
    fprintf(STDERR, "Private preview stopped at line %d (%s).\n", $exception->getLine(), $exception::class);
    exit(1);
}
