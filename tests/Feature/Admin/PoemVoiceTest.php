<?php

namespace Tests\Feature\Admin;

use App\Models\MusicLabSong;
use App\Models\User;
use App\Services\AI\PoemVoice;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

final class PoemVoiceTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private const URL = 'https://generativelanguage.googleapis.com/v1beta/interactions';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['ai.gemini.api_key' => 'fake', 'ai.pashto.openai_key' => 'fake',
            'ai.pashto.providers' => ['main' => 'openai', 'backup' => null]]);
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (!str_ends_with($path, 'add_uploaded_video_to_media_assets_type.php')) {
                (require $path)->up();
            }
        }
        $this->useIsolatedMediaDisks();
        $this->travelTo(now()->setDate(2026, 12, 22));
    }

    private function input(): array
    {
        return ['provider' => 'gemini_tts', 'submission' => (string) Str::uuid(), 'language' => 'ps',
            'voice' => 'Algenib', 'text_mode' => 'written', 'lyrics' => "  شپه\r\n\r\nشپه \n",
            'direction' => 'A private synthetic direction.'];
    }

    public function test_private_wav_and_exact_request_require_one_paid_confirmation(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $member = User::factory()->create(['is_active' => true]);
        $url = '/admin/music-lab?section=lab_voice';
        $this->get($url)->assertRedirect();
        $this->actingAs($member)->get($url)->assertForbidden();
        $this->post('/admin/music-lab/review', $this->input())->assertForbidden();
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Poem voice test')
            ->assertSee('Read this poem aloud in Pashto')->assertSee('As written');
        $data = $this->input();
        $this->post('/admin/music-lab/review', ['language' => 'fa_ir', 'text_mode' => 'marked'] + $data)
            ->assertSessionHasErrors('text_mode');
        $this->post('/admin/music-lab/review', ['voice' => 'invalid'] + $data)->assertSessionHasErrors('voice');
        $this->post('/admin/music-lab/review', ['language' => 'en'] + $data)->assertSessionHasErrors('language');
        $review = $this->post('/admin/music-lab/review', $data)->assertOk()->assertSee('Estimated cost');
        $confirm = ['approval' => $review->viewData('approval')];
        $this->post('/admin/music-lab/make', $confirm)->assertSessionHasErrors('confirm');
        $confirm['confirm'] = 'yes';
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]))
            ->post('/admin/music-lab/make', $confirm)->assertForbidden();
        Http::assertNothingSent();
        $this->assertDatabaseCount('music_lab_songs', 0);
        $wav = 'RIFF'.pack('V', 48036).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 24000, 48000, 2, 16)
            .'data'.pack('V', 48000).str_repeat("\0", 48000);
        Http::fake([self::URL => Http::response(['status' => 'completed',
            'usage' => ['total_input_tokens' => 40, 'total_output_tokens' => 25],
            'steps' => [['type' => 'model_output', 'content' => [['type' => 'audio', 'data' => base64_encode($wav)]]]]])]);
        $this->actingAs($admin)->post('/admin/music-lab/make', $confirm)->assertRedirect();
        $song = MusicLabSong::sole();
        $this->post('/admin/music-lab/make', $confirm)->assertRedirect(route('admin.music-lab.show', $song));
        Http::assertSentCount(1);
        $body = PoemVoice::details($song)['request'];
        Http::assertSent(fn ($r) => $r->data() === $body && $r->hasHeader('x-goog-api-key', 'fake'));
        self::assertFalse($body['store']);
        self::assertSame('gemini-3.8-flash-tts', $body['model']);
        self::assertSame('Algenib', $body['generation_config']['speech_config'][0]['voice']);
        self::assertSame(['type' => 'audio'], $body['response_format']);
        self::assertSame($data['lyrics'], $song->source);
        self::assertSame($data['lyrics'], $body['input'][0]['content'][0]['text']);
        self::assertSame([['type' => 'speech_metadata', 'style' => $data['direction']]], $body['input'][0]['content'][0]['annotations']);
        self::assertSame('ready', $song->status);
        $disk = Storage::disk(config('media.private_disk'));
        self::assertSame($wav, $disk->get($song->storage_key));
        self::assertStringNotContainsString($data['direction'], $disk->get("admin/music-lab/{$song->id}.voice"));
        $this->assertDatabaseCount('clips', 0);
        $this->assertDatabaseCount('provider_exposures', 1);
        $this->assertDatabaseHas('ai_usage_logs', ['capability' => 'voice', 'provider_cost_usd' => null, 'prompt_tokens' => 40, 'output_tokens' => 25]);
        $this->get('/admin/music-lab?section=lab_library')->assertOk()->assertSee('Download WAV');
        $this->get(route('admin.music-lab.show', $song))->assertOk()->assertSee('Show what was sent')
            ->assertSee($data['direction'])->assertSee($data['lyrics'])->assertSee('$0.000245');
        $audio = route('admin.music-lab.audio', $song);
        $this->get($audio)->assertOk()->assertHeader('Content-Type', 'audio/wav');
        $this->get($audio.'?download=1')->assertDownload();
        $this->actingAs($member)->get($audio.'?download=1')->assertForbidden();
        $this->get(route('admin.music-lab.show', $song))->assertForbidden();
    }

    public function test_marking_only_after_confirmation_and_no_voice_retry_on_failure(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        Http::fake([
            'https://api.openai.com/*' => fn ($r) => Http::response(['output' => [['content' => [
                ['text' => json_encode(['marked_lyrics' => str_replace(['شپه', 'شب'], ['شْپَه', 'شَبْ'], $r['input'])])],
            ]]]]),
            self::URL => Http::response(['error' => ['message' => 'private response']], 429),
        ]);
        foreach (['ps' => 'شپه', 'fa_af' => 'شب', 'fa_ir' => 'شعر'] as $code => $word) {
            $input = ['language' => $code, 'lyrics' => "$word\n\n$word", 'voice' => 'Achernar',
                'text_mode' => $code === 'fa_ir' ? 'written' : 'marked'] + $this->input();
            $review = $this->post('/admin/music-lab/review', $input)->assertOk();
            $data = ['approval' => $review->viewData('approval'), 'confirm' => 'yes'];
            if ($code === 'ps') {
                Http::assertNothingSent();
            }
            $this->post('/admin/music-lab/make', $data)->assertRedirect();
            $song = MusicLabSong::whereLanguage($code)->sole();
            self::assertSame('failed', $song->status);
            $details = PoemVoice::details($song);
            self::assertSame('voice_request', $details['error']);
            $sent = $details['request']['input'][0]['content'][0]['text'];
            self::assertStringContainsString("\n\n", $sent);
            self::assertStringNotContainsString('[Verse]', $sent);
            self::assertStringNotContainsString('[Chorus]', $sent);
            self::assertSame('Achernar', $details['request']['generation_config']['speech_config'][0]['voice']);
            if ($code !== 'fa_ir') {
                self::assertMatchesRegularExpression('/[\x{064B}-\x{0652}]/u', $sent);
            } else {
                self::assertSame($input['lyrics'], $sent);
            }
            $this->get(route('admin.music-lab.show', $song))->assertSee('HTTP 429')->assertDontSee('private response');
        }
        self::assertCount(3, Http::recorded(fn ($r) => $r->url() === self::URL));
    }

    public function test_expired_approval_and_malformed_audio_never_retry(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        $review = $this->post('/admin/music-lab/review', $this->input())->assertOk();
        $this->travel(16)->minutes();
        $this->post('/admin/music-lab/make', ['approval' => $review->viewData('approval'), 'confirm' => 'yes'])
            ->assertRedirect()->assertSessionHas('error');
        Http::assertNothingSent();
        Http::fake([self::URL => Http::response(['status' => 'completed', 'steps' => []])]);
        $review = $this->post('/admin/music-lab/review', $this->input())->assertOk();
        $this->post('/admin/music-lab/make', ['approval' => $review->viewData('approval'), 'confirm' => 'yes']);
        $song = MusicLabSong::sole();
        self::assertSame('failed', $song->status);
        $this->get(route('admin.music-lab.audio', $song))->assertNotFound();
        Http::assertSentCount(1);
    }

    public function test_voice_price_changes_in_january(): void
    {
        self::assertSame('$0.013500', PoemVoice::price(60 * 25 * 18));
        $this->travelTo(now('UTC')->setDate(2027, 1, 1));
        self::assertSame('$0.027000', PoemVoice::price(60 * 25 * 18));
    }
}
