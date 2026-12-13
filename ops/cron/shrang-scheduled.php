<?php

declare(strict_types=1);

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
$allowed = ['credits:release-expired', 'generation:monitor-stale', 'reminders:queue', 'reminders:monitor', 'queue:prune-failed', 'account:deletion-recover', 'payments:close-expired-checkouts'];
$listed = [];
foreach ($app->make(Schedule::class)->events() as $event) {
    $command = $event->command ?? '';
    preg_match("~(?:^|\\s)[\"']?artisan[\"']?\\s+([a-z0-9:-]+)~i", $command, $matches);
    $name = $matches[1] ?? '';
    if (! in_array($name, $allowed, true)) {
        $event->skip(static fn (): bool => true);
        continue;
    }
    if ($name === 'queue:prune-failed') {
        if (preg_match('/(?:^|\s)--hours(?:[=\s]|$)/', $command)) {
            fwrite(STDERR, "The Shrang failed-job schedule already specifies retention. Review it before continuing.\n");
            exit(1);
        }
        // Keep the recent cutover failure records available for recovery review.
        $event->command .= ' --hours=168';
    }
    $listed[] = $name;
}
sort($listed);
sort($allowed);
if ($listed !== $allowed) {
    fwrite(STDERR, "The approved Shrang scheduler commands do not match the application schedule.\n");
    exit(1);
}
if (($argv[1] ?? '') === '--list') {
    echo implode("\n", $listed), "\n";
    exit(0);
}
$input = new ArrayInput(['command' => 'schedule:run', '--no-interaction' => true]);
$output = new ConsoleOutput;
$status = $kernel->handle($input, $output);
$kernel->terminate($input, $status);
exit($status);
