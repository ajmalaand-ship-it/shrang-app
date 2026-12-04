<?php

use App\Services\LyricSyncExperiment;
use App\Services\PashtoLongSong;
use App\Services\PashtoTestExperiment;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
umask(0077);

$directory = '/home/shrang/experiments/step14-harakat-judge';
$source = app(LyricSyncExperiment::class);
$judge = new PashtoTestExperiment($source, $directory);
$lock = fopen($directory.'/setup.lock', 'c');
if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
    exit(1);
}

try {
    if ($judge->read('manifest.json')) {
        exit(0);
    }
    $prior = (new PashtoTestExperiment($source, '/home/shrang/experiments/step14-poem3'))->read('manifest.json');
    $script = (new PashtoTestExperiment($source, '/home/shrang/experiments/step14-script-test'))->read('manifest.json');
    $original = array_slice(preg_split('/\R/u', $prior['original'], -1, PREG_SPLIT_NO_EMPTY), 0, 8);
    $marked = explode("\n", $script['texts']['A']);
    if (count($original) !== 8 || count($marked) !== 8) {
        throw new RuntimeException('Expected the eight-line owner excerpt.');
    }

    $models = ['gemini-3.1-pro-preview' => $marked];
    $data = ['models' => array_keys($models), 'poems' => []];
    foreach ($original as $index => $line) {
        $order = array_keys($models);
        shuffle($order);
        $choices = [];
        foreach ($order as $position => $model) {
            $text = $models[$model][$index];
            $added = PashtoLongSong::additions($line, $text);
            if ($added === null) {
                throw new RuntimeException('The reused marks failed exact-text validation.');
            }
            $choices[['X', 'Y', 'Z'][$position]] = compact('text', 'added', 'model');
        }
        $data['poems']['line-'.($index + 1)] = ['original' => $line, 'choices' => $choices];
    }
    $judge->write('manifest.json', $data);
    printf("Ready: %d lines, %d available provider.\n", count($data['poems']), count($data['models']));
} catch (Throwable $e) {
    fprintf(STDERR, "Judge setup stopped at line %d (%s).\n", $e->getLine(), $e::class);
    exit(1);
}
