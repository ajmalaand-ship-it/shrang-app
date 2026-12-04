<?php

use App\Models\GenerationJob;
use App\Services\AI\LyriaProvider;
use App\Services\AudioValidationService;
use App\Services\LyricSyncExperiment;
use App\Services\PashtoLongSong;
use App\Services\PashtoTestExperiment;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->useEnvironmentPath('/home/shrang/laravel-app');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
umask(0077);

try {
    $directory = '/home/shrang/experiments/step14-harakat-reliability';
    $test = new PashtoTestExperiment(app(LyricSyncExperiment::class), $directory);
    $lock = fopen($directory.'/runner.lock', 'c');
    if (! flock($lock, LOCK_EX | LOCK_NB)) {
        exit(1);
    }
    $data = $test->read('manifest.json');
    if (($data['attempts'] ?? 0) >= 1) {
        exit(1);
    }
    DB::connection()->beforeExecuting(function (string $sql): void {
        if (! preg_match('/^\s*(select|show)\b/i', $sql)) {
            throw new RuntimeException('Read-only preview.');
        }
    });
    $source = GenerationJob::findOrFail('5b02d3d3-01c8-5b90-9dc7-4bb0cd12e587');
    $owner = $source->user;
    app(LyricSyncExperiment::class)->manifest($owner);
    $original = $source->request_metadata['original_lyrics'];
    $pipeline = app(PashtoLongSong::class);
    if (! isset($data['marking'])) {
        $data['marking'] = $pipeline->prepareChunked($original, []);
        $test->write('manifest.json', $data);
    }
    $result = $data['marking'];
    printf("Marking: %d/%d chunks, %d added marks\n", $result['marked_chunks'], $result['total_chunks'], $result['marks_added']);
    if (! $result['marked_chunks']) {
        exit(2);
    }
    $prompt = $pipeline->prompt($result['lyrics'], 60, '', 'male');
    $data['attempts'] = 1;
    $slot = 'harakat-reliability';
    $data['calls'][$slot] = ['status' => 'attempting'];
    $data['pairs'][$slot] = ['sides' => ['A' => $slot]];
    $data['poems'][$slot] = ['name' => 'Harakat reliability check'];
    $test->write('manifest.json', $data);
    $song = app(LyriaProvider::class)->longSongInteraction($prompt, 60);
    $audio = app(AudioValidationService::class)->decode($song['audio_data'] ?? '');
    $path = $directory.'/'.$slot.'.mp3';
    $probe = null;
    if ($audio !== null && file_put_contents($path, $audio) === strlen($audio)) {
        $probe = app(AudioValidationService::class)->probeMp3($path);
    }
    $data['calls'][$slot] = ['status' => $probe ? 'ready' : 'error', 'duration' => $probe['duration_seconds'] ?? null];
    $data['returned_text'] = $song['lyrics'] ?? null;
    $test->write('manifest.json', $data);
    printf("One music attempt: %s, %.2f seconds\n", $data['calls'][$slot]['status'], $data['calls'][$slot]['duration']);
} catch (Throwable $exception) {
    fprintf(STDERR, "Private preview stopped at line %d (%s).\n", $exception->getLine(), $exception::class);
    exit(1);
}
