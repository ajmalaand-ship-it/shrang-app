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

    public function test_words_choose_the_singing_pipeline(): void
    {
        $detector = new LyricsLanguageDetector;
        foreach ([
            ['fa_af', 'این خانه از آن من است', 'fa_af'],
            ['ps', "My Title\n[Intro]\n[Verse 1] 🎵 نه قاري یم نه حاجي یم\n[Instrumental]\n[Closing]", 'ps'],
            ['fa_af', 'نن راغلی دی دوستان', 'ps'],
            ['ps', 'پہ دونی جوند', 'ps'],
            ['ps', 'این خانه از آن من است', 'fa_af'],
            ['fa', 'این خانه از آن من است', 'fa'],
            ['ur', 'ښکلی وطن زما دی', 'ps'],
            ['fa', 'ښکلی وطن زما دی', 'ps'],
            ['fa_af', "[ښکلی]\nخانه من", 'fa_af'],
        ] as [$selected, $lyrics, $expected]) {
            $language = $detector->language($lyrics, $selected);
            self::assertNotSame('latin', $language);
            self::assertSame($expected, $detector->route($selected, $language));
        }
        self::assertSame('په دونی جوند ې بیا به بھ', \App\Services\Pashto\Clean::apply('پہ دونی جوند ے بےا بہ بھ'));
    }

    public function test_config_contains_only_script_policy(): void
    {
        $config = (new LyricsLanguageDetector)->clientConfig();
        self::assertSame(10, $config['minimumLetters']);
        self::assertSame(0.6, $config['dominance']);
        self::assertSame(['ignoredCharacterRanges', 'languageMarkers', 'minimumLetters', 'dominance', 'labels', 'languageScripts'], array_keys($config));
    }
}
