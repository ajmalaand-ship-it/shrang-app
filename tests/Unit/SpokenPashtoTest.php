<?php

namespace Tests\Unit;

use App\Services\Pashto\SpokenPashto;
use PHPUnit\Framework\TestCase;

final class SpokenPashtoTest extends TestCase
{
    public function test_only_vocalic_final_heh_drops_at_every_position(): void
    {
        $text = "مَیْکَدَه، سِیپَارَه شَپَه\nهَغَه شاه الله آه! هِله هَم هَغَه\nتۀ زْړۀ پۀ نۀ بۀ څۀ نه\u{0654} شپهَ";
        self::assertSame("مَیْکَدَ، سِیپَارَ شَپَ\nهَغَ شا اللا آه! هِله هَم هَغَ\nتۀ زْړۀ پۀ نۀ بۀ څۀ نۀ شپَ",
            SpokenPashto::render($text, [], SpokenPashto::EXCEPTIONS));
        self::assertSame('آ شاه مَیْکَدَه', SpokenPashto::render('آه شاه مَیْکَدَه', [], ['شاه', 'میکده']));
    }

    public function test_common_clusters_survive_incorrect_marking_without_changing_unrelated_words(): void
    {
        self::assertSame('زْمَکَ خْیَال خْیَالُونَ سْتُونَ سْتَرْګې سْپِین زْړۀ دْرُوند سْپَوږمۍ زَمَانَ',
            SpokenPashto::render('زَمْکَه خَیَال خَیَالُونَه ستونه سترګې سپین زړه دروند سپوږمۍ زَمَانَه', [], []));
        self::assertSame('زَمْکَ', SpokenPashto::render('زَمْکَه', ['زمکه' => ['source' => 'admin']], []));
        self::assertSame('زْمَکَ', SpokenPashto::render('زَمْکَه', ['زمکه' => ['source' => 'learned']], []));
    }

    public function test_ayn_keeps_its_vowel_and_only_changes_initially(): void
    {
        self::assertSame('اِشق اُمر اِلم، اَدل ساعت جمع ق ث ص ض ط ظ ذ', SpokenPashto::render('عشق عمر عِلم، عَدل ساعت جمع ق ث ص ض ط ظ ذ', [], []));
    }
}
