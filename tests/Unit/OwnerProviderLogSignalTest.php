<?php

namespace Tests\Unit;

use App\Services\OwnerProviderLogSignal;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OwnerProviderLogSignalTest extends TestCase
{
    #[DataProvider('nonProductionEnvironments')]
    public function test_non_production_failures_do_not_count(string $environment): void
    {
        $this->withLog(function (string $path) use ($environment) {
            foreach ([
                'LyriaProvider developer error {"status":503}',
                'Gemini31 cover error {"http_status":429}',
                'LyriaProvider exception {"exception":"Illuminate\\\\Http\\\\Client\\\\ConnectionException"}',
            ] as $message) {
                file_put_contents($path, str_repeat($this->line($environment, $message), 10));
                self::assertFalse(app(OwnerProviderLogSignal::class)->repeatedFailure());
            }
        });
    }

    public static function nonProductionEnvironments(): array
    {
        return [['testing'], ['local'], ['staging'], ['production_extra'], ['Production']];
    }

    public function test_test_entries_cannot_complete_a_production_failure_threshold(): void
    {
        $this->withLog(function (string $path) {
            $message = 'LyriaProvider developer error {"status":503}';
            $production = str_repeat($this->line('production', $message), 4);
            $noise = str_repeat($this->line('testing', $message).$this->line('local', $message), 10);
            file_put_contents($path, $production.$noise);
            self::assertFalse(app(OwnerProviderLogSignal::class)->repeatedFailure());
            file_put_contents($path, $this->line('production', $message), FILE_APPEND);
            self::assertTrue(app(OwnerProviderLogSignal::class)->repeatedFailure());
        });
    }

    private function line(string $environment, string $message): string
    {
        return '['.now()->format('Y-m-d H:i:s').'] '.$environment.'.ERROR: '.$message."\n";
    }

    private function withLog(callable $check): void
    {
        $path = tempnam(sys_get_temp_dir(), 'shrang-alert-test-');
        config(['logging.default' => 'single', 'logging.channels.single.path' => $path]);
        try {
            $check($path);
        } finally {
            unlink($path);
        }
    }
}
