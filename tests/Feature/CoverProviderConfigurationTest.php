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
    public function test_gemini_cover_handles_safety_empty_response_and_missing_token(): void
    {
        $this->assertIsolatedTestDatabase();
        $settings = \Mockery::mock(\App\Services\AdminSettingsService::class);
        $settings->shouldReceive('coverModel')->andReturn('gemini-3.1-flash-image');
        $this->app->instance(\App\Services\AdminSettingsService::class, $settings);
        $path = tempnam(sys_get_temp_dir(), 'fake-cover-');
        file_put_contents($path, '{}');
        config(['ai.vertex.key_path' => $path, 'ai.vertex.project' => 'synthetic']);
        Http::preventStrayRequests();
        Http::fake(['aiplatform.googleapis.com/*' => Http::sequence()
            ->push(['candidates' => [['finishReason' => 'IMAGE_SAFETY']]])
            ->push(['candidates' => [['safetyRatings' => [['blocked' => true]]]]])
            ->push(['candidates' => [['content' => ['parts' => 'malformed']]]])
            ->push(['candidates' => [['content' => ['parts' => [['inlineData' => ['data' => 'eA==']]]]]]])
            ->push(['candidates' => [['content' => ['parts' => [['inlineData' => [
                'data' => 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jKZkAAAAASUVORK5CYII=',
            ]]]]]]])]);
        $provider = new class extends GeminiProvider {
            public ?string $token = 'test-only';
            protected function fetchCoverAccessToken(array $credentials): ?string
            {
                return $this->token;
            }
        };
        $method = new ReflectionMethod(GeminiProvider::class, 'generateCoverGemini31');
        try {
            $this->assertSame('provider_rejected', $method->invoke($provider, [])['error']);
            $this->assertSame('provider_rejected', $method->invoke($provider, [])['error']);
            $this->assertSame('no_image', $method->invoke($provider, [])['error']);
            $this->assertSame('no_image', $method->invoke($provider, [])['error']);
            $this->assertSame('done', $method->invoke($provider, [])['status']);
            $provider->token = null;
            $this->assertSame('provider_credentials_unavailable', $method->invoke($provider, [])['error']);
            config(['ai.vertex.key_path' => $path.'.missing']);
            $this->assertSame('provider_credentials_unavailable', $method->invoke($provider, [])['error']);
            Http::assertSentCount(5);
        } finally {
            unlink($path);
        }
    }

    public function test_two_worker_attempts_can_spill_large_http_bodies_after_scratch_cleanup(): void
    {
        $process = new \Symfony\Component\Process\Process([PHP_BINARY, '-r', <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $storage = $app->make(App\Services\GenerationTemporaryStorage::class);
            foreach ([1, 2] as $attempt) {
                $workspace = $storage->begin('synthetic-'.$attempt);
                try {
                    if (sys_get_temp_dir() === $workspace->directory || getenv('TMPDIR') !== $workspace->directory) {
                        exit(12);
                    }
                    $body = GuzzleHttp\Psr7\Utils::streamFor();
                    if ($body->write(str_repeat('x', 3 * 1024 * 1024)) !== 3 * 1024 * 1024) {
                        exit(13);
                    }
                    $body->close();
                } finally {
                    $workspace->close();
                }
            }
            PHP], base_path());
        $process->run();
        $this->assertSame(0, $process->getExitCode());
    }

}
