<?php

namespace Tests\Feature\Pashto;

use App\Services\LyricsFormatting;
use App\Services\Pashto\SongShape;
use Tests\TestCase;

final class PoemCleanupTest extends TestCase
{
    public function test_debris_removed_only_from_the_performance(): void
    {
        $words = "A paper moon\nA quiet sea\nClouds roll in\nAbove the tree";
        foreach (['Repost please!', 'Share', 'Like, share and follow', 'شریک یې کړئ', 'بازنشر کنید', 'کپی کنید', 'شیئر کریں', 'إعادة نشر', 'शेयर करें', 'compartir', 'curtir', 'partagez', 'teilen', 'リポスト', '좋아요'] as $action) {
            $input = "@sample: $words\n$action";
            self::assertSame($words, LyricsFormatting::forSinging($input));
            self::assertStringContainsString($action, $input);
        }
        self::assertSame($words, LyricsFormatting::forSinging(str_replace("sea\n", "sea\nX\n", $words)));
        self::assertSame($words, LyricsFormatting::forSinging("sample_012\n".$words));
        self::assertSame("Like a river\nFollow the light", LyricsFormatting::forSinging("Like a river\nFollow the light"));
        self::assertSame("A\nB\nC\nD\nE", LyricsFormatting::forSinging("A\nB\nC\nD\nE"));
        $pairs = str_replace("sea\n", "sea\n\n", $words);
        $title = "When the quiet tide returns\n\n";
        self::assertSame($pairs, LyricsFormatting::forSinging($title.$pairs));
        self::assertSame($title.$words, LyricsFormatting::forSinging($title.$words));
        foreach (['tappa', 'modern_tappa', 'slow_ghazal', 'fast_ghazal'] as $style) {
            self::assertSame($title.$pairs, LyricsFormatting::forSinging($title.$pairs, $style));
        }
    }

    public function test_parentheses_and_capitals_are_not_proof_of_a_signature(): void
    {
        $words = "The evening light returns\nClouds cross the sky\n\nThe water shines\nBirds fly by\n\n(One Last Echo)";
        $copy = LyricsFormatting::forSinging("The evening light returns\n\n".$words);
        self::assertSame($words, $copy);
        self::assertStringContainsString('(One Last Echo)', SongShape::pashto($copy, $copy, 'sad_migration', 180, 0)['lyrics']);
        $ambiguous = "The river is quiet\n\nClouds cross the sky\nA bird flies home\n\nThe wind returns\nLeaves start to turn";
        self::assertSame($ambiguous, LyricsFormatting::forSinging($ambiguous));
    }

    public function test_odd_line_joins_its_neighbours_before_the_repeat(): void
    {
        $source = "Paper boats\nDrift to sea\nOne quiet pause\nBranches rise\nAbove the sea\nBirds return\nAcross the sea";
        $song = SongShape::pashto($source, $source, 'modern_emotional', 180, 0);
        self::assertSame(['[Chorus] 1, 2, 3', '[Verse] 4, 5', '[Verse] 6, 7', '[Chorus] 1, 2, 3'], $song['sections']);
        self::assertSame("[Verse 1]\nPaper boats\nDrift to sea\nOne quiet pause\n\n[Verse 2]\nBranches rise\nAbove the sea\n\n[Verse 3]\nBirds return\nAcross the sea", SongShape::numberedVerses($source, source: $source));
        self::assertSame(['[Chorus] 1, 2', '[Verse] 3, 4, 5', '[Chorus] 1, 2'],
            SongShape::pashto("one\ntwo\nthree\nfour\nfive", "one\ntwo\nthree\nfour\nfive", 'modern_emotional', 180, 0)['sections']);
    }

    public function test_interruption_in_a_cached_request_falls_back_to_one_marked_pass(): void
    {
        $source = "One\nTwo\nThree\n\nFour\nFive\nSix";
        $bad = "[Chorus]\nONE\nTWO\n[Verse]\nTHREE\n[Chorus]\nONE\nTWO\n[Verse]\nFOUR\nFIVE\nSIX";
        $safe = SongShape::guardRequest($source, $bad, ['[Chorus] 1, 2', '[Verse] 3', '[Chorus] 1, 2', '[Verse] 4, 5, 6']);
        self::assertSame("[Verse]\nONE\nTWO\nTHREE\nFOUR\nFIVE\nSIX", $safe['lyrics']);
        self::assertTrue(SongShape::safeOrder($source, $safe['sections']));
        self::assertFalse(SongShape::safeOrder("One\nTwo\nThree\nFour", ['[Verse] 1', '[Chorus] 1', '[Verse] 2, 3, 4']));
    }

    public function test_blank_after_every_line_cannot_generate_a_one_line_chorus(): void
    {
        $poem = "Clouds gather\n\nRain returns\n\nLight breaks\n\nThe river turns";
        $plan = SongShape::pashto($poem, $poem, 'modern_emotional', 180, 0);
        self::assertSame(['[Verse] 1, 2, 3, 4'], $plan['sections']);
        self::assertSame("[Verse]\n".str_replace("\n\n", "\n", $poem), $plan['lyrics']);
    }
}
