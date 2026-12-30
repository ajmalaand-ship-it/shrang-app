<?php

namespace Tests\Feature;

use App\Services\PictureCheck;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class CoverArtTest extends TestCase
{
    public function test_empty_edge_gets_only_one_repaint_even_without_remote_review(): void
    {
        Http::preventStrayRequests();
        $image = imagecreatetruecolor(256,256);
        for ($x = 0; $x < 256; $x++) imageline($image, $x, 0, $x, 255, $x * 65793);
        $bytes = function () use ($image) {
            ob_start();
            imagepng($image);
            return ob_get_clean();
        };
        $good = $bytes();
        $this->assertFalse(PictureCheck::hasStrip($good));
        imagefilledrectangle($image, 0, 206, 255, 255, 0xeeeeee);
        $bad = $bytes();
        $this->assertTrue(PictureCheck::hasStrip($bad));
        config(['ai.gemini.api_key'=>'']);
        foreach ([$good, $bad] as $second) {
            $calls = 0;
            $result = app(PictureCheck::class)->run('Abstract', function ($text) use (&$calls, $bad, $second) {
                ++$calls;
                $this->assertSame('Abstract', $text);
                return ['image_data'=>base64_encode($calls === 1 ? $bad : $second)];
            }, fn () => null);
            $this->assertSame(2, $calls);
            $this->assertSame($second === $good, isset($result['image_data']));
        }
        Http::assertNothingSent();
    }
}
