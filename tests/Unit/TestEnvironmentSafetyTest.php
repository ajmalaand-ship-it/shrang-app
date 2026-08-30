<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\TestEnvironmentSafety;

final class TestEnvironmentSafetyTest extends TestCase
{
    #[DataProvider('unsafeEnvironments')]
    public function test_unsafe_environments_are_blocked(array $environment): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SHRANG TEST SAFETY BLOCK:');
        $this->expectExceptionMessage('Tests were aborted before database access.');

        TestEnvironmentSafety::assertValues($environment);
    }

    public static function unsafeEnvironments(): array
    {
        return [
            'production and live database' => [[
                'APP_ENV' => 'production',
                TestEnvironmentSafety::SENTINEL_NAME => TestEnvironmentSafety::SENTINEL_VALUE,
                'DB_CONNECTION' => 'mysql',
                'DB_DATABASE' => 'shrang_staging',
            ]],
            'testing with live database' => [[
                'APP_ENV' => 'testing',
                TestEnvironmentSafety::SENTINEL_NAME => TestEnvironmentSafety::SENTINEL_VALUE,
                'DB_CONNECTION' => 'mysql',
                'DB_DATABASE' => 'shrang_staging',
            ]],
            'missing sentinel' => [[
                'APP_ENV' => 'testing',
                'DB_CONNECTION' => 'sqlite',
                'DB_DATABASE' => ':memory:',
            ]],
            'ordinary mysql database' => [[
                'APP_ENV' => 'testing',
                TestEnvironmentSafety::SENTINEL_NAME => TestEnvironmentSafety::SENTINEL_VALUE,
                'DB_CONNECTION' => 'mysql',
                'DB_DATABASE' => 'shrang_local',
            ]],
            'mysql database that only looks test-specific' => [[
                'APP_ENV' => 'testing',
                TestEnvironmentSafety::SENTINEL_NAME => TestEnvironmentSafety::SENTINEL_VALUE,
                'DB_CONNECTION' => 'mysql',
                'DB_DATABASE' => 'shrang_test',
            ]],
            'database URL override' => [[
                'APP_ENV' => 'testing',
                TestEnvironmentSafety::SENTINEL_NAME => TestEnvironmentSafety::SENTINEL_VALUE,
                'DB_CONNECTION' => 'sqlite',
                'DB_DATABASE' => ':memory:',
                'DB_URL' => 'mysql://unsafe.example/unsafe',
            ]],
        ];
    }

    public function test_sqlite_memory_with_explicit_sentinel_is_allowed(): void
    {
        TestEnvironmentSafety::assertValues([
            'APP_ENV' => 'testing',
            TestEnvironmentSafety::SENTINEL_NAME => TestEnvironmentSafety::SENTINEL_VALUE,
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'DB_URL' => '',
        ]);

        self::addToAssertionCount(1);
    }
}
