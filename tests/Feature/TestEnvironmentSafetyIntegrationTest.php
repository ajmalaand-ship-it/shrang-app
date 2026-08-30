<?php

namespace Tests\Feature;

use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\SQLiteConnection;
use RuntimeException;
use Tests\TestCase;

final class TestEnvironmentSafetyIntegrationTest extends TestCase
{
    public function test_effective_laravel_configuration_is_isolated(): void
    {
        self::assertSame('testing', app()->environment());
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));

        $this->assertIsolatedTestDatabase();
    }

    public function test_stale_monitor_local_guard_blocks_runtime_live_configuration_before_destructive_setup(): void
    {
        $originalDefault = config('database.default');

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => 'shrang_staging',
        ]);

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('SHRANG TEST SAFETY BLOCK:');
            $this->assertIsolatedTestDatabase();
        } finally {
            config(['database.default' => $originalDefault]);
        }
    }

    public function test_runtime_resolution_of_an_unsafe_connection_is_blocked_before_its_first_query(): void
    {
        $unsafeConnection = new SQLiteConnection(
            static fn () => throw new RuntimeException('The unsafe connection must never open.'),
            'shrang_staging',
            '',
            ['driver' => 'mysql', 'database' => 'shrang_staging', 'url' => null],
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SHRANG TEST SAFETY BLOCK:');

        event(new ConnectionEstablished($unsafeConnection));
    }
}
