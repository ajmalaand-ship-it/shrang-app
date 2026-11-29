<?php
namespace Tests\Unit;
use App\Services\LyricsLanguageDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
final class LyricsLanguageDetectorTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_detects_clear_scripts(string $lyrics, string $expected): void
    { self::assertSame($expected, (new LyricsLanguageDetector)->detect($lyrics)['language'] ?? null); }
    public static function cases(): array
    { return [['Love is here tonight','en'],['मेरा दिल गाता है','hi'],['زما زړه ټپه وایي','ps'],['میرا دل ٹوٹ گیا ہے','ur'],['هذه أغنية جميلة','ar'],['دل من پر از عشق است','fa']]; }
    public function test_uncertain_text_is_silent_and_persian_family_is_compatible(): void
    {
        $d = new LyricsLanguageDetector;
        self::assertNull($d->detect('من تو دل عشق')); self::assertNull($d->detect('hello زړه'));
        $found = $d->detect('دل من پر از عشق است');
        self::assertFalse($d->mismatches($found, 'fa_af')); self::assertFalse($d->mismatches($found, 'fa_ir')); self::assertTrue($d->mismatches($found, 'ps'));
    }
}
