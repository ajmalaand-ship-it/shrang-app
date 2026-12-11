<?php

namespace Tests\Feature;

use App\Jobs\GenerateSongJob;
use App\Models\GenerationJob;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\Pashto\SingingPipeline;
use App\Services\Pashto\WordDictionary;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class DariPronunciationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('x', 32)),
            'ai.pashto.openai_key' => 'synthetic', 'ai.gemini.api_key' => 'synthetic',
        ]);
        $paths = array_filter(glob(database_path('migrations/*.php')),
            fn ($path) => ! str_ends_with($path, '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php'));
        self::assertSame(0, Artisan::call('migrate', ['--path' => array_values(array_map(
            fn ($path) => 'database/migrations/'.basename($path), $paths,
        ))]));
        Http::preventStrayRequests();
    }

    public function test_admin_controls_and_dictionary_are_separate_from_pashto(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $member = User::factory()->create(['is_active' => true]);
        $settings = app(AdminSettingsService::class);
        $pashto = $settings->pashtoPronunciation();
        foreach ([30, 60, 180] as $length) {
            self::assertTrue(SingingPipeline::applies('fa_af', $length, true));
            self::assertFalse(SingingPipeline::applies('fa_af', $length));
        }
        self::assertFalse(SingingPipeline::applies('fa_ir', 60, true));
        $this->actingAs($member)->get('/admin/dari-pronunciation')->assertForbidden();
        $this->actingAs($admin)->get('/admin/dari-pronunciation')->assertOk()
            ->assertSee('Admins only')->assertSee('/admin/dari-pronunciation/words', false);
        $this->postJson('/admin/dari-pronunciation/settings', ['lengths' => [30 => false, 60 => true, 180 => true], 'audience' => 'all'])->assertOk();
        self::assertFalse(SingingPipeline::applies('fa_af', 30, true));
        self::assertTrue(SingingPipeline::applies('fa_af', 60));
        self::assertSame($pashto, $settings->pashtoPronunciation());
        $this->postJson('/admin/dari-pronunciation/rules', ['text' => 'Mark ezafe with zer.', 'enabled' => true])->assertOk();
        self::assertCount(1, $settings->pashtoControls('fa_af')['rules']);
        $this->postJson('/admin/dari-pronunciation/words', ['word' => 'شیر', 'marked' => 'شِیر', 'sing_as' => 'شېر'])->assertOk();
        $this->assertDatabaseHas('dari_words', ['word' => 'شیر', 'sing_as' => 'شېر']);
        $this->assertDatabaseMissing('pashto_words', ['word' => 'شیر']);
        $this->postJson('/admin/dari-pronunciation/words/not-guided', ['word' => 'شیر', 'confirmed' => true])->assertOk();
        self::assertSame([], (new WordDictionary('fa_af'))->lookup('شیر'));
        $this->assertDatabaseHas('dari_words', ['word' => 'شیر', 'source' => WordDictionary::NOT_GUIDED]);
    }

    public function test_valid_marking_and_admin_override_reach_the_enabled_dari_song(): void
    {
        DB::table('dari_words')->insert(['word' => 'شیر', 'source' => 'learned', 'marked' => 'شُیر']);
        (new WordDictionary('fa_af'))->save('شیر', 'شِیر', singAs: 'شېر');
        $this->actingAs(User::factory()->create([
            'role' => 'admin', 'is_active' => true, 'email_verified_at' => now(), 'credit_balance' => 1000,
        ]));
        Http::fake([
            'https://api.openai.com/v1/responses' => function (Request $request) {
                self::assertStringContainsString('Kabuli Dari', $request['instructions']);

                return $this->openAi('باغِ نو و شُیر');
            },
            'https://generativelanguage.googleapis.com/v1beta/models/lyria-*' => function (Request $request) {
                $prompt = data_get($request->data(), 'contents.0.parts.0.text');
                self::assertStringContainsString('Sing in natural Kabuli Dari', $prompt);
                self::assertStringContainsString('باغِ نو و شېر', $prompt);

                return Http::response(['candidates' => []]);
            },
        ]);
        Queue::fake();
        $this->post(route('create.song'), [
            'title' => 'Synthetic Dari check', 'lyrics' => 'باغ نو و شیر', 'language' => 'fa_af', 'song_length' => 60,
            'submission_token' => '4aa24695-272d-494d-b59f-bb2fd500b2db',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $worker = Queue::pushed(GenerateSongJob::class)->sole();
        app()->call([$worker, 'handle']);
        $song = GenerationJob::where('job_class', GenerateSongJob::class)->sole();
        $report = $song->request_metadata['dari_pronunciation'];
        self::assertSame('marked', $report['status']);
        self::assertFalse($report['fallback']);
        self::assertSame(1, $report['dictionary_hits']);
        Http::assertSentCount(2);
    }

    public function test_changed_letters_are_rejected_and_unmarked_lyrics_are_preserved(): void
    {
        Http::fake([
            'https://api.openai.com/v1/responses' => $this->openAi('داغِ نو'),
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-*:generateContent' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode(['marked_lyrics' => 'باغِ تو'])]]]]],
            ]),
        ]);

        $prepared = app(SingingPipeline::class)->prepare('باغ نو', 60, '', null, [], language: 'fa_af');
        self::assertSame('باغ نو', $prepared['lyrics']);
        self::assertFalse($prepared['marking']['applied']);
        self::assertTrue($prepared['marking']['fallback']);
        self::assertSame(['openai', 'gemini'], array_column($prepared['marking']['chunks'][0]['attempts'], 'provider'));
        Http::assertSentCount(2);
    }

    public function test_gemini_can_supply_valid_marks_after_an_invalid_openai_response(): void
    {
        Http::fake([
            'https://api.openai.com/v1/responses' => $this->openAi('داغِ نو'),
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-*:generateContent' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode(['marked_lyrics' => 'باغِ نَو'])]]]]],
            ]),
        ]);

        $prepared = app(SingingPipeline::class)->prepare('باغ نو', 60, '', null, [], language: 'fa_af');
        self::assertSame('باغِ نَو', $prepared['lyrics']);
        self::assertTrue($prepared['marking']['fallback_provider']);
        self::assertFalse($prepared['marking']['fallback']);
        Http::assertSentCount(2);
    }

    public function test_a_reading_learns_after_three_distinct_poems(): void
    {
        $dictionary = new WordDictionary('fa_af');
        $user = User::factory()->create();
        foreach (['باغ نو', 'باغ نو', 'باغ روشن', 'باغ زیبا'] as $index => $poem) {
            $job = GenerationJob::create(['user_id' => $user->id, 'job_class' => GenerateSongJob::class, 'status' => 'done']);
            $dictionary->recordSong($job->id, $poem, 'باغِ');
            if ($index < 3) {
                $this->assertDatabaseMissing('dari_words', ['word' => 'باغ', 'source' => 'learned']);
            }
        }
        $this->assertDatabaseHas('dari_words', ['word' => 'باغ', 'source' => 'learned', 'marked' => 'باغِ', 'seen_count' => 3]);
    }

    private function openAi(string $marked): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response(['output' => [['content' => [['text' => json_encode(['marked_lyrics' => $marked])]]]]]);
    }
}
