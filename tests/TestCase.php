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

        return $app;
    }

    protected function assertIsolatedTestDatabase(): void
    {
        TestEnvironmentSafety::assertLaravelEnvironment($this->app);
    }
}
