<?php

namespace Tests\Feature;

use App\Jobs\GenerateCoverImageJob;
use App\Services\AI\GeminiProvider;
use Illuminate\Support\Facades\Http;
use ReflectionMethod;
use Tests\TestCase;

class CoverProviderConfigurationTest extends TestCase
{
    public function test_cover_label_matches_existing_provider_and_engine_configuration(): void
    {
        $this->assertIsolatedTestDatabase();
        Http::preventStrayRequests();
        $this->assertSame('gemini', config('ai.default_cover_provider'));
        $this->assertSame([
            'engine' => 'gemini31',
            'gemini_model' => 'gemini-3.1-flash-image',
            'gemini_location' => 'global',
        ], config('ai.cover'));
        $parameter = (new ReflectionMethod(GenerateCoverImageJob::class, 'handle'))->getParameters()[1];
        $this->assertSame(GeminiProvider::class, $parameter->getType()->getName());
        $this->assertInstanceOf(GeminiProvider::class, app($parameter->getType()->getName()));
        Http::assertNothingSent();
    }
}
