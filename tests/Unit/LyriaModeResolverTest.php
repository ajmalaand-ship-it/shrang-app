<?php

namespace Tests\Unit;

use App\Services\AI\LyriaModeResolver;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LyriaModeResolverTest extends TestCase
{
    #[DataProvider('supportedModes')]
    public function test_supported_song_and_bed_modes_preserve_their_exact_routing(
        string $mode,
        string $provider,
        string $model,
        string $hint,
        int $duration
    ): void {
        self::assertSame([
            'provider' => $provider,
            'model' => $model,
            'hint' => $hint,
            'duration_seconds' => $duration,
        ], LyriaModeResolver::resolve($mode, 'dev_pro_60'));
    }

    public function test_missing_setting_preserves_song_and_bed_defaults(): void
    {
        self::assertSame(60, LyriaModeResolver::resolve(null, 'dev_pro_60')['duration_seconds']);
        self::assertSame(180, LyriaModeResolver::resolve(null, 'dev_pro_180')['duration_seconds']);
    }

    public function test_pashto_uses_default_clip_or_validated_experimental_mode(): void
    {
        self::assertSame(30, LyriaModeResolver::song('dev_pro_180', 'ps')['duration_seconds']);
        self::assertSame(60, LyriaModeResolver::song('dev_pro_180', 'ps', 'dev_pro_60')['duration_seconds']);
    }

    public function test_unsupported_stored_mode_fails_closed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported AI generation mode.');

        LyriaModeResolver::resolve('unsupported_mode', 'dev_pro_60');
    }

    public static function supportedModes(): array
    {
        return [
            'Developer Clip 30' => ['dev_clip_30', 'developer', 'lyria-3-clip-preview', '', 30],
            'Developer Pro 60' => ['dev_pro_60', 'developer', 'lyria-3-pro-preview', ' Up to 1 minute.', 60],
            'Developer Pro 180' => ['dev_pro_180', 'developer', 'lyria-3-pro-preview', ' Up to 3 minutes.', 180],
            'Vertex 002 30' => ['vertex_002_30', 'vertex', 'lyria-002', '', 30],
            'Vertex Lyria 3 Pro' => ['vertex_lyria3_pro', 'vertex_interactions', 'lyria-3-pro-preview', '', 180],
        ];
    }
}
