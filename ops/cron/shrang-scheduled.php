<?php

declare(strict_types=1);

use App\Services\ScheduleHealth;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;

$appDirectory = ($argv[1] ?? '') === '--list' && is_file(__DIR__.'/../../artisan') ? realpath(__DIR__.'/../..') : '/home/shrang/laravel-app';
chdir($appDirectory);
require $appDirectory.'/vendor/autoload.php';
$app = require $appDirectory.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

// Run only the approved operations, reminder delivery and monitoring commands.
// Laravel still owns timing, overlap locks, and background execution.
// Scratch cleanup has a separate root-owned timer. Never run it as the app user.
$listed = [];
foreach ($app->make(Schedule::class)->events() as $event) {
    $name = ScheduleHealth::name($event);
    if ($name === null) {
        $event->skip(static fn (): bool => true);
        continue;
    }
    if ($name === 'queue:prune-failed') {
        $event->command .= ' --hours=168';
    }
    $listed[] = $name;
}
sort($listed);
if (($argv[1] ?? '') === '--list') {
    echo implode("\n", $listed), "\n";
    exit(0);
}
$input = new ArrayInput(['command' => 'schedule:run', '--no-interaction' => true]);
$output = new ConsoleOutput;
$status = $kernel->handle($input, $output);
$kernel->terminate($input, $status);
exit($status);
