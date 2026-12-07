<?php

namespace Tests\Unit;

use App\Services\GenerationFailureDiagnostics;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GenerationFailureDiagnosticsTest extends TestCase
{
    public static function mappings(): array
    {
        return [
            'provider 500' => [['http_status' => 503], 'temporarily unavailable', 'provider_500'],
            'rate limited' => [['http_status' => 429], 'request failed', 'rate_limited'],
            'prohibited' => [['error_category' => 'prohibited_content'], 'no audio', 'prohibited_content'],
            'recitation' => [['provider_finish_reason' => 'RECITATION'], 'no audio', 'recitation_copyright'],
            'other block' => [['provider_block_reason' => 'OTHER'], 'no audio', 'provider_blocked_other'],
            'rejected' => [['error_category' => 'safety'], 'rejected', 'provider_rejected'],
            'no audio' => [[], 'missing_or_invalid_audio', 'no_audio'],
            'timeout' => [[], 'cURL error 28: timed out', 'timeout'],
            'redis' => [[], 'Redis connection refused', 'redis_unavailable'],
            'storage' => [[], 'Storage write failed', 'storage_error'],
            'worker killed' => [[], 'Job has been attempted too many times (max attempts)', 'worker_killed'],
            'unknown' => [[], 'unexpected condition', 'unexpected_error'],
        ];
    }

    #[DataProvider('mappings')]
    public function test_maps_safe_internal_error_codes(array $result, string $detail, string $expected): void
    {
        self::assertSame($expected, GenerationFailureDiagnostics::fromResult($result, $detail, 2)['error_code']);
    }

    public function test_sanitizes_and_bounds_internal_detail(): void
    {
        $diagnostics = GenerationFailureDiagnostics::fromResult([], 'token=private https://example.test/path '.str_repeat('x', 700), 3);

        self::assertLessThanOrEqual(500, mb_strlen($diagnostics['internal_error_detail']));
        self::assertStringNotContainsString('private', $diagnostics['internal_error_detail']);
        self::assertStringNotContainsString('example.test', $diagnostics['internal_error_detail']);
        self::assertSame(3, $diagnostics['attempt']);
    }

    public function test_billing_codes_are_preserved(): void
    {
        self::assertSame('billing_insufficient_credits', GenerationFailureDiagnostics::make('billing_insufficient_credits', 'insufficient', 0)['error_code']);
        self::assertSame('billing_reservation_error', GenerationFailureDiagnostics::make('billing_reservation_error', 'reservation', 0)['error_code']);
    }
}
