<?php

namespace Tests;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\TestEnvironmentSafety;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        TestEnvironmentSafety::assertLaravelEnvironment($app);

        $app['events']->listen(
            ConnectionEstablished::class,
            fn (ConnectionEstablished $event) => TestEnvironmentSafety::assertConnection($app, $event->connection)
        );

        // Synthetic signup fixtures have no public DNS. Keep the actual disposable list and burst limits.
        $app->bind(\App\Services\ReminderAddress::class, fn () => new class extends \App\Services\ReminderAddress
        {
            protected function hasMx(string $domain): bool
            {
                return true;
            }
        });

        return $app;
    }

    protected function assertIsolatedTestDatabase(): void
    {
        TestEnvironmentSafety::assertLaravelEnvironment($this->app);
    }
}
