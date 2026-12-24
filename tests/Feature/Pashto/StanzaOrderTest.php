<?php

namespace Tests\Feature\Pashto;

use App\Services\Pashto\Prompt;
use App\Services\Pashto\SongShape;
use Tests\TestCase;

final class StanzaOrderTest extends TestCase
{
    private function sample(int $size, int $groups): string
    {
        $lines = array_map(fn ($n) => "Paper planet number $n", range(1, $size * $groups));
        return implode("\n\n", array_map(fn ($group) => implode("\n", $group), array_chunk($lines, $size)));
    }

    public function test_complete_verses_and_original_reel_order_even_for_duet(): void
    {
        foreach ([[4,3], [4,5], [4,6], [5,3], [3,3]] as [$size, $count]) {
            $source = $this->sample($size, $count);
            $marked = str_replace('Paper', 'Marked', $source);
            $expected = [];
            foreach (array_chunk(range(1, $size * $count), $size) as $group) {
                $expected[] = '[Verse] '.implode(', ', $group);
                // Odd groups formerly had room for just one full opening stanza as a return.
                if ($size === 4 || $group[0] > ($count - intdiv($size, 2)) * $size) {
                    $expected[] = '[Chorus] 1, 2';
                }
            }
            foreach (array_keys(SongShape::CHORUS) as $style) {
                $plan = SongShape::pashto($source, $marked, $style, 180, 0);
                self::assertSame($expected, $plan['sections']);
                $text = Prompt::build($plan['lyrics'], 180, '', 'duet', styleKey: $style);
                self::assertStringEndsWith($plan['lyrics'], $text);
                self::assertSame(str_replace('Marked', 'Paper', preg_replace('/^\[.*\]\n|^\n/m', '', $plan['lyrics'])),
                    SongShape::captions($source, $plan['sections']));
            }
        }
    }

    public function test_short_plans_finish_at_boundaries(): void
    {
        $s = $this->sample(4, 3);
        foreach ([30, 60] as $seconds) {
            $plan = SongShape::pashto($s, $s, 'modern_emotional', $seconds, 24);
            self::assertSame('[Verse] 1, 2, 3, 4', $plan['sections'][0]);
            self::assertStringNotContainsString('number 5', $plan['lyrics']);
            self::assertSame($plan['sections'][0], SongShape::social($s, $s, 'en', $seconds, 24, false)['sections'][0]);
        }
        $s = $this->sample(3, 3);
        self::assertSame(['[Verse] 1, 2, 3', '[Verse] 4, 5, 6'],
            SongShape::pashto($s, $s, 'modern_ghazal', 60, 50)['sections']);
    }

    public function test_marked_hook_and_unchanged_pair_and_unseparated_plans(): void
    {
        $s = $this->sample(4, 2)."\n\n[Chorus]\nSilver bell\nPaper moon";
        self::assertContains('[Chorus] 9, 10', SongShape::pashto($s, $s, 'modern_emotional', 180, 0)['sections']);
        foreach ([$this->sample(2, 2), $this->sample(4, 1)] as $s) {
            self::assertSame(['[Chorus] 1, 2','[Verse] 3, 4','[Chorus] 1, 2'],
                SongShape::pashto($s, $s, 'modern_emotional', 180, 0)['sections']);
        }
        $s = $this->sample(8, 1);
        self::assertSame('[Chorus] 1, 2', SongShape::pashto($s, $s, 'modern_emotional', 180, 0)['sections'][3]);
    }
}
