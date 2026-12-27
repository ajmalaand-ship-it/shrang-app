<?php

namespace Tests\Feature;

use App\Services\PoemLanguage;
use Tests\TestCase;

final class PoemLanguageTest extends TestCase
{
    public function test_clear_words_take_priority_in_each_song_language(): void
    {
        $reader = new PoemLanguage;
        $cases = [
            'ps' => 'ښکلې نړۍ', 'fa_af' => 'این خانه من است', 'fa_ir' => 'این خانه من است',
            'ur' => 'یہ میرا گھر ہے', 'ar' => 'هذا هو القمر', 'hi' => 'नई सुबह',
            'ko' => '새로운 아침', 'ja' => '朝の光', 'en' => 'The sun shines in the sky',
            'es' => 'El sol brilla en el cielo', 'pt' => 'O sol brilha no céu',
            'fr' => 'Le soleil brille dans le ciel', 'de' => 'Die Sonne scheint am Himmel',
        ];
        foreach ($cases as $wanted => $text) {
            $from = $wanted === 'en' ? 'ps' : 'en';
            $result = $reader->decide($text, $from, $wanted === 'fa_af' ? 'fa' : 'fa-ir', null);
            self::assertSame($wanted, $result['language'], $wanted);
            self::assertFalse($result['ask']);
        }
        self::assertSame('ps', $reader->detect('Zma zra sta sara de'));
        self::assertNull($reader->detect('love'));
        self::assertNull($reader->detect('دل'));
        self::assertNull($reader->detect("ښکلې نړۍ\nThe morning sun shines"));
        self::assertSame('ps', $reader->detect("[Verse]\nښکلې نړۍ\nد سهار رڼا\nThe morning sun shines in the sky above the river"));
    }

    public function test_persian_choice_and_override_are_local_to_one_submission(): void
    {
        $reader = new PoemLanguage;
        $words = 'این خانه من است';
        self::assertTrue($reader->decide($words, 'en', 'de', null)['ask']);
        self::assertSame('fa_ir', $reader->decide($words, 'fa_ir', 'fa', 'AF')['language']);
        self::assertSame('fa_af', $reader->decide($words, 'fa_af', 'fa-ir', 'IR')['language']);
        self::assertSame('fa_ir', $reader->decide($words, 'ur', 'en', 'IR')['language']);
        self::assertSame('fa_af', $reader->decide($words, 'ar', 'en', 'AF')['language']);
        $text = 'د سهار رڼا';
        $override = $reader->decide($text, 'en', 'ps', null, 'en');
        self::assertTrue($override['override']);
        $reader->guard($text, 'en', 'Language: English', $override);
        $next = $reader->decide($text, 'en', 'ps', null);
        self::assertSame('ps', $next['language']);
        $this->expectException(\LogicException::class);
        $reader->guard($text,'ps','Language: English',$next);
    }
}
