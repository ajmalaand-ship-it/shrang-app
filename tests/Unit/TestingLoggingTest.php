<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Log;
use Monolog\Handler\NullHandler;
use Tests\TestCase;

final class TestingLoggingTest extends TestCase
{
    public function test_testing_uses_null_logging_and_separate_file_paths(): void
    {
        $configuration = require config_path('logging.php');
        self::assertSame('testing', app()->environment());
        self::assertSame('null', $configuration['default']);
        foreach (['single', 'daily', 'emergency'] as $channel) {
            self::assertSame(storage_path('logs/testing.log'), $configuration['channels'][$channel]['path']);
        }
        self::assertInstanceOf(NullHandler::class, Log::getLogger()->getHandlers()[0]);
    }
}
