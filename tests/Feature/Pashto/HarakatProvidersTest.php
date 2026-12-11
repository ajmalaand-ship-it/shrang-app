<?php

namespace Tests\Feature\Pashto;

use App\Services\Pashto\Harakat;
use App\Services\Pashto\HarakatCallLog;
use App\Services\Pashto\HarakatProviders;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class HarakatProvidersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'ai.gemini.api_key' => 'fake', 'ai.pashto.claude_key' => 'fake',
            'ai.pashto.openai_key' => 'fake']);
        config(['ai.pashto.providers' => ['main' => 'gemini', 'backup' => 'claude']]);
        Http::preventStrayRequests();
    }

    public function test_billing_failure_skips_main_across_languages_until_cooldown_expires(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Quota exceeded']], 429),
            'https://api.anthropic.com/v1/messages' => function (Request $request) {
                self::assertSame(Harakat::CLAUDE_MODEL, $request['model']);
                self::assertSame('json_schema', $request['output_config']['format']['type']);

                return Http::response(['content' => [['text' => json_encode(['marked_lyrics' => 'باغِ نَو'])]]]);
            },
        ]);

        self::assertSame(['main' => 'gemini', 'backup' => 'claude'], HarakatProviders::order([]));
        self::assertArrayHasKey('openai', HarakatProviders::options());
        $first = app(Harakat::class)->apply("باغ نو\n\nباغ نو\nباغ نو\nباغ نو", [], language: 'fa_af');
        self::assertSame('provider_quota_exhausted', $first['chunks'][0]['attempts'][0]['code']);
        self::assertArrayHasKey('gemini', HarakatProviders::options());

        $second = app(Harakat::class)->apply('باغ نو', []);
        self::assertSame(['claude'], array_column($second['chunks'][0]['attempts'], 'provider'));
        self::assertSame('backup', $second['chunks'][0]['attempts'][0]['role']);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'api.anthropic.com'));

        $this->travel(15)->minutes();
        $third = app(Harakat::class)->apply('باغ نو', [], language: 'fa_af');
        self::assertSame(['gemini', 'claude'], array_column($third['chunks'][0]['attempts'], 'provider'));
        $latest = app(HarakatCallLog::class)->recent('fa_af');
        self::assertSame(['backup', 'main'], array_column(array_slice($latest, 0, 2), 'role'));
        self::assertSame([1, 1], array_column(array_slice($latest, 0, 2), 'chunk'));
        self::assertIsInt($latest[0]['latency_ms']);
    }

    public function test_backup_repairs_dari_marks_without_replacing_source_letters(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([], 503),
            'https://api.anthropic.com/v1/messages' => Http::response([
                'content' => [['text' => json_encode(['marked_lyrics' => 'باغِ روشن، کنارِ جوی است.'])]],
            ]),
        ]);

        $result = app(Harakat::class)->apply('باغ روشن کنار جوی است', [], language: 'fa_af');
        self::assertSame('باغِ روشن کنارِ جوی است', $result['text']);
        self::assertSame('claude', $result['chunks'][0]['provider']);
        self::assertTrue($result['chunks'][0]['attempts'][1]['repaired']);
        Http::assertSentCount(2);
    }

    public function test_plain_fallback_uses_each_provider_once_when_neither_can_mark(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([], 503),
            'https://api.anthropic.com/v1/messages' => Http::response(['content' => [['text' => '{"marked_lyrics":"changed"}']]]),
        ]);
        $result = app(Harakat::class)->apply('خنده در خانه', [], language: 'fa_af');

        self::assertSame('خندَه در خانَه', $result['text']);
        self::assertNull($result['chunks'][0]['provider']);
        self::assertSame(['provider_unavailable', 'invalid_marking'], array_column($result['chunks'][0]['attempts'], 'code'));
        Http::assertSentCount(2);
    }
}
