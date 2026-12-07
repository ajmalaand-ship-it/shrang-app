<?php

namespace Tests\Unit;

use App\Services\LyricsLanguageDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LyricsLanguageDetectorTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_checks_only_dominant_letter_script(string $text, string $selected, ?string $script, bool $warn): void
    {
        $detector = new LyricsLanguageDetector;
        $detected = $detector->detect($text, $selected);
        self::assertSame($script, $detected['script'] ?? null);
        self::assertSame($warn, $detector->mismatches($detected, $selected));
        if ($detected !== null) {
            self::assertArrayNotHasKey('language', $detected);
        }
    }

    public static function cases(): array
    {
        $cases = [];
        foreach (json_decode(file_get_contents(__DIR__.'/../Fixtures/lyrics-script-cases.json'), true) as $row) {
            $cases[$row['name']] = [$row['text'], $row['selected'], $row['script'], $row['warn']];
        }

        return $cases;
    }

    public function test_config_contains_only_script_policy(): void
    {
        $config = (new LyricsLanguageDetector)->clientConfig();
        self::assertSame(10, $config['minimumLetters']);
        self::assertSame(0.6, $config['dominance']);
        self::assertSame(['ignoredCharacterRanges', 'languageMarkers', 'minimumLetters', 'dominance', 'labels', 'languageScripts'], array_keys($config));
    }
}
