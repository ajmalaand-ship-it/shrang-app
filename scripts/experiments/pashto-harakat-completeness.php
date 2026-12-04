<?php

use App\Models\GenerationJob;
use App\Services\PashtoLongSong;
use App\Services\PashtoMarkCompleteness;
use App\Services\PashtoSongText;
use App\Services\PashtoTestExperiment;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->useEnvironmentPath('/home/shrang/laravel-app');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
umask(0077);

try {
    $directory = '/home/shrang/experiments/step14-harakat-completeness';
    $test = new PashtoTestExperiment(app(App\Services\LyricSyncExperiment::class), $directory);
    $lock = fopen($directory.'/runner.lock', 'c');
    if (! flock($lock, LOCK_EX | LOCK_NB) || $test->read('comparison.json')) {
        exit(1);
    }
    DB::connection()->beforeExecuting(function (string $sql): void {
        if (! preg_match('/^\s*(select|show)\b/i', $sql)) {
            throw new RuntimeException('Read-only comparison.');
        }
    });
    $job = GenerationJob::findOrFail('5b02d3d3-01c8-5b90-9dc7-4bb0cd12e587');
    app(App\Services\LyricSyncExperiment::class)->manifest($job->user);
    $original = $job->request_metadata['original_lyrics'];
    $plain = PashtoLongSong::normalize(PashtoSongText::clean($original));
    $previous = (new PashtoTestExperiment(app(App\Services\LyricSyncExperiment::class),
        '/home/shrang/experiments/step14-harakat-reliability'))->read('manifest.json');
    $markedBefore = $previous['marking']['lyrics'];
    $before = PashtoMarkCompleteness::measure($plain, $markedBefore);
    $originalJob = PashtoMarkCompleteness::measure($plain, $job->request_metadata['pashto_harakat']['text'] ?? $plain);
    $after = app(PashtoLongSong::class)->prepareChunked($original, []);
    if (PashtoLongSong::additions($plain, $after['lyrics']) === null) {
        throw new RuntimeException('Prepared copy did not pass exact-text validation.');
    }
    $test->write('comparison.json', compact('originalJob', 'before', 'after'));
    printf("Original job %.1f%%; preceding rerun %.1f%%; new marking %.1f%%.\n",
        $originalJob['completeness'], $before['completeness'], $after['completeness']);
} catch (Throwable $exception) {
    fprintf(STDERR, "Read-only comparison stopped at line %d (%s).\n", $exception->getLine(), $exception::class);
    exit(1);
}
