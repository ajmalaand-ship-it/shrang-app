<?php

namespace Tests\Feature;

use App\Services\PictureCheck;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PictureCheckTest extends TestCase
{
    public function test_corrections_are_bounded_and_outages_keep_the_picture(): void
    {
        config(['ai.gemini.api_key' => 'fake']);
        Http::preventStrayRequests();
        $responses = Http::sequence();
        foreach (['legs', 'good', 'words', 'face'] as $result) {
            $responses->push(['usageMetadata' => ['promptTokenCount' => 100, 'candidatesTokenCount' => 10],
                'candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => json_encode(compact('result'))]]]]]]);
        }
        Http::fake(['*' => $responses->push([], 503)]);
        $prompts = [];
        $state = [];
        $generate = function ($prompt) use (&$prompts) {
            $prompts[] = $prompt;

            return ['picture_usd' => .06, 'image_data' => base64_encode(file_get_contents(public_path('images/nc-still.png')))];
        };
        $save = function ($value) use (&$state) {
            $state = $value;
        };
        $service = app(PictureCheck::class);
        self::assertSame(['legs','arms','hands','extra','merged','cut','face','words','strip'], array_keys(PictureCheck::FAULTS));
        $this->assertSame('good', $service->run('Portrait', $generate, $save)['picture_check']);
        $this->assertSame(['Portrait', 'Portrait'], $prompts);
        $this->assertEqualsWithDelta(.06008, $state['usd'], .000001);
        $this->assertSame('error', $service->run('Portrait', $generate, $save)['status']);
        $this->assertSame('error', $service->run('Portrait', $generate, $save, $state)['status']);
        $this->assertCount(4, $prompts);
        $this->assertSame('unchecked', $service->run('Portrait', $generate, $save)['picture_check']);
        Http::assertSentCount(5);
    }
}
