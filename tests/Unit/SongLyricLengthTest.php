<?php

namespace Tests\Unit;

use App\Services\SongContentRetry;
use PHPUnit\Framework\TestCase;

final class SongLyricLengthTest extends TestCase
{
    public function test_japanese_counts_characters_and_latin_words_separately(): void
    {
        $poem = implode("\n", array_map(fn (int $length) => str_repeat('花', $length), [22, 22, 22, 22, 22, 22, 23, 23]));
        $this->assertSame(8, SongContentRetry::words($poem));
        $this->assertSame(81, SongContentRetry::words($poem, 'ja'));
        $this->assertSame(4, SongContentRetry::words('[Verse] あ、い う love-song', 'ja'));
        $shortened = SongContentRetry::shorten($poem, 30, 'ja');
        $this->assertSame(3, $shortened['lines']);
        $this->assertSame(30, SongContentRetry::words($shortened['lyrics'], 'ja'));
    }

    public function test_hangul_syllables_follow_the_same_limit_when_decomposed(): void
    {
        $this->assertSame(4, SongContentRetry::words("사랑사랑, blue sky", 'ko'));
        $shortened = SongContentRetry::shorten('[Verse] '.str_repeat('한', 70), 30, 'ko');
        $this->assertSame(1, $shortened['lines']);
        $this->assertSame('[Verse] '.str_repeat('한', 60), $shortened['lyrics']);
    }

    public function test_an_overlong_japanese_line_stops_at_a_whole_token(): void
    {
        $shortened = SongContentRetry::shorten(str_repeat('風', 65).' blue night', 30, 'ja');
        $this->assertSame(str_repeat('風', 65), $shortened['lyrics']);
    }
}
