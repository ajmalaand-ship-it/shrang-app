<?php

namespace Tests\Unit;

use App\Services\FailurePresentationService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FailurePresentationRateLimitTest extends TestCase
{
    #[DataProvider('definiteRateLimitEvidence')]
    public function test_definite_rate_limit_evidence_has_its_own_safe_code(?string $evidence, ?string $status): void
    {
        self::assertSame(
            'provider_rate_limited',
            FailurePresentationService::safeFailureCode($evidence, $status),
        );
    }

    public static function definiteRateLimitEvidence(): array
    {
        return [
            'http 429' => ['Provider returned HTTP 429 with private diagnostic text', null],
            'explicit phrase' => ['rate limit exceeded with private diagnostic text', null],
            'established provider code' => ['RESOURCE_EXHAUSTED with private diagnostic text', null],
            'structured status' => ['otherwise unavailable', 'rate_limited'],
            'already safe' => ['provider_rate_limited', null],
        ];
    }

    #[DataProvider('ambiguousProviderEvidence')]
    public function test_ambiguous_provider_failures_remain_unavailable(string $evidence): void
    {
        self::assertSame('provider_unavailable', FailurePresentationService::safeFailureCode($evidence));
    }

    public static function ambiguousProviderEvidence(): array
    {
        return [
            'http 500' => ['HTTP 500 with private diagnostic text'],
            'internal' => ['internal_error with private diagnostic text'],
            'quota' => ['quota capacity unavailable with private diagnostic text'],
            'capacity' => ['capacity unavailable with private diagnostic text'],
            'already safe' => ['provider_unavailable'],
        ];
    }

    public function test_timeout_classification_is_unchanged_and_raw_text_is_not_returned(): void
    {
        self::assertSame('timeout', FailurePresentationService::safeFailureCode('curl error 28 private diagnostic'));
        self::assertNotSame('private diagnostic', FailurePresentationService::safeFailureCode('private diagnostic'));
    }
}
