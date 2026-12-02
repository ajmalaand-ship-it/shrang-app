<?php

namespace Tests\Support;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Connection;
use RuntimeException;

final class TestEnvironmentSafety
{
    public const SENTINEL_NAME = 'SHRANG_TEST_ENVIRONMENT';

    public const SENTINEL_VALUE = 'isolated';

    /**
     * @param  array<string, mixed>|null  $environment
     */
    public static function assertBootstrapEnvironment(?array $environment = null): void
    {
        $environment ??= self::processEnvironment();

        self::assertSafe(
            appEnvironment: self::stringValue($environment['APP_ENV'] ?? null),
            sentinel: self::stringValue($environment[self::SENTINEL_NAME] ?? null),
            connection: self::stringValue($environment['DB_CONNECTION'] ?? null),
            database: self::stringValue($environment['DB_DATABASE'] ?? null),
            url: self::stringValue($environment['DB_URL'] ?? null),
        );

        $configCache = self::stringValue($environment['APP_CONFIG_CACHE'] ?? null);

        if ($configCache !== '/home/.agent-tmp/shrang-phpunit-config-cache-disabled.php' || is_file($configCache)) {
            self::block('APP_CONFIG_CACHE must point to the approved non-existent isolated test cache path.');
        }
    }

    public static function assertLaravelEnvironment(Application $app): void
    {
        $connection = self::stringValue($app['config']->get('database.default'));
        $configuration = $app['config']->get("database.connections.{$connection}");

        if (! is_array($configuration)) {
            self::block('The effective default database connection is missing or ambiguous.');
        }

        self::assertSafe(
            appEnvironment: self::stringValue($app->environment()),
            sentinel: self::environmentValue(self::SENTINEL_NAME),
            connection: self::stringValue($configuration['driver'] ?? $connection),
            database: self::stringValue($configuration['database'] ?? null),
            url: self::stringValue($configuration['url'] ?? null),
        );
    }

    public static function assertConnection(Application $app, Connection $connection): void
    {
        self::assertSafe(
            appEnvironment: self::stringValue($app->environment()),
            sentinel: self::environmentValue(self::SENTINEL_NAME),
            connection: self::stringValue($connection->getConfig('driver')),
            database: self::stringValue($connection->getConfig('database')),
            url: self::stringValue($connection->getConfig('url')),
        );
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public static function assertValues(array $values): void
    {
        self::assertSafe(
            appEnvironment: self::stringValue($values['APP_ENV'] ?? null),
            sentinel: self::stringValue($values[self::SENTINEL_NAME] ?? null),
            connection: self::stringValue($values['DB_CONNECTION'] ?? null),
            database: self::stringValue($values['DB_DATABASE'] ?? null),
            url: self::stringValue($values['DB_URL'] ?? null),
        );
    }

    private static function assertSafe(
        string $appEnvironment,
        string $sentinel,
        string $connection,
        string $database,
        string $url,
    ): void {
        $databaseLower = strtolower(trim($database));
        $denylistedDatabases = ['shrang_staging'];

        if ($appEnvironment !== 'testing') {
            self::block('APP_ENV must be exactly testing.');
        }

        if ($sentinel !== self::SENTINEL_VALUE) {
            self::block(self::SENTINEL_NAME.' must be exactly '.self::SENTINEL_VALUE.'.');
        }

        if ($connection === '' || $databaseLower === '') {
            self::block('Database connection and database name must be explicit.');
        }

        if (in_array($databaseLower, $denylistedDatabases, true)) {
            self::block('The configured database is denylisted as LIVE/production.');
        }

        if ($url !== '') {
            self::block('DB_URL must be empty so it cannot override the isolated database.');
        }

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            self::block('Only SQLite :memory: is allowed for this test suite.');
        }
    }

    /**
     * @return array<string, string>
     */
    private static function processEnvironment(): array
    {
        $environment = [];

        foreach (['APP_ENV', self::SENTINEL_NAME, 'DB_CONNECTION', 'DB_DATABASE', 'DB_URL', 'APP_CONFIG_CACHE'] as $name) {
            $environment[$name] = self::environmentValue($name);
        }

        return $environment;
    }

    private static function environmentValue(string $name): string
    {
        if (array_key_exists($name, $_ENV)) {
            return self::stringValue($_ENV[$name]);
        }

        if (array_key_exists($name, $_SERVER)) {
            return self::stringValue($_SERVER[$name]);
        }

        $value = getenv($name);

        return $value === false ? '' : self::stringValue($value);
    }

    private static function stringValue(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private static function block(string $reason): never
    {
        throw new RuntimeException(
            "SHRANG TEST SAFETY BLOCK:\n".
            "Unsafe database/environment detected.\n".
            "Tests were aborted before database access.\n".
            $reason
        );
    }
}
