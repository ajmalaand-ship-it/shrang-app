<?php

namespace App\Console\Commands;

use App\Services\OwnerAlertMonitor;
use App\Services\OwnerAlertRecipient;
use Illuminate\Console\Command;

final class MonitorOwnerAlerts extends Command
{
    protected $signature = 'owner:monitor {--initialize : Save the existing unambiguous Admin email without sending mail} {--report-only : Inspect without sending mail} {--test-alert : Send one safe delivery check to the configured owner}';

    protected $description = 'Notify the configured owner about important production failures';

    public function handle(OwnerAlertMonitor $monitor, OwnerAlertRecipient $recipient): int
    {
        try {
            if ($this->option('initialize')) {
                $email = $recipient->current();
                if ($email === null) {
                    throw new \RuntimeException;
                }
                $recipient->save($email);
                $this->info('Owner Alert Email initialized from existing configuration or the unique active Admin.');

                return self::SUCCESS;
            }
            $path = '/run/shrang-owner-alerts/status.json';
            $system = is_readable($path) ? json_decode((string) file_get_contents($path), true) : [];
            $result = $monitor->run(is_array($system) ? $system : [], (bool) $this->option('report-only'), (bool) $this->option('test-alert'));
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Owner monitoring could not complete. Check Owner Alert Email, mail delivery and local monitoring state.');

            return self::FAILURE;
        }
    }
}
