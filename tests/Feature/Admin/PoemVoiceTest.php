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
            ->assertSee('Read this Pashto poem like a great Afghan poet on stage')->assertSee('As written');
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

    public function test_music_and_free_remix_keep_private_sources_and_follow_the_voice(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin);
        $tone = static fn ($hz, $length, $format) => (new \Symfony\Component\Process\Process([
            '/usr/bin/ffmpeg', '-v', 'error', '-f', 'lavfi', '-i', "sine=frequency=$hz:duration=$length:sample_rate=24000",
            '-af', $hz === 800 ? "volume=0:enable='between(t,1,3)'" : 'anull', '-f', $format, 'pipe:1',
        ]))->mustRun()->getOutput();
        $wav = $tone(800, 4, 'wav');
        $mp3 = $tone(220, 2, 'mp3');
        Http::fake([
            self::URL => Http::response(['status' => 'completed', 'steps' => [
                ['type' => 'model_output', 'content' => [['type' => 'audio', 'data' => base64_encode($wav)]]],
            ]]),
            '*/v1beta/models/lyria-*' => Http::response(['candidates' => [['content' => ['parts' => [
                ['inlineData' => ['data' => base64_encode($mp3)]],
            ]]]]]),
        ]);
        $review = '/admin/music-lab/review';
        $make = '/admin/music-lab/make';
        $this->post($review, ['music' => 'new'] + $this->input())->assertSessionHasErrors('description');
        $this->post($review, ['music' => 'reuse', 'music_id' => (string) Str::uuid()] + $this->input())->assertSessionHasErrors('music_id');
        $form = $this->post($review, ['music' => 'new', 'description' => 'Synthetic soft rubab'] + $this->input())
            ->assertOk()->assertSee('$0.08')->assertSee('Estimated total');
        Http::assertNothingSent();
        $confirm = ['approval' => $form->viewData('approval'), 'confirm' => 'yes'];
        $this->post($make, $confirm)->assertRedirect();
        $song = MusicLabSong::sole();
        $this->post($make, $confirm)->assertRedirect();
        Http::assertSentCount(2);
        Http::assertSent(fn ($r) => str_contains($r['contents'][0]['parts'][0]['text'] ?? '', 'Synthetic soft rubab')
            && str_contains($r['contents'][0]['parts'][0]['text'], 'no drums or steady beat'));
        $details = PoemVoice::details($song);
        self::assertSame('ready', $song->status);
        self::assertNull($details['mix_error'] ?? null);
        self::assertSame('low', $details['level']);
        self::assertSame(11, $song->measured_seconds);
        $disk = Storage::disk(config('media.private_disk'));
        $music = \App\Services\AI\PoemMusic::musicFile($song->id);
        self::assertTrue($disk->get($details['voice_file']) === $wav);
        self::assertTrue($disk->get($music) === $mp3);
        $this->get(route('admin.music-lab.show', $song))->assertOk()->assertSee('Remix for free');
        $this->get('/admin/music-lab?section=lab_voice&voice_source='.$song->id)->assertOk()->assertSee('No new voice charge');
        foreach (['music', 'voice'] as $track) {
            $this->get(route('admin.music-lab.audio', ['song' => $song, 'track' => $track, 'download' => 1]))->assertDownload();
        }
        $reuse = ['provider' => 'gemini_tts', 'submission' => (string) Str::uuid(), 'level' => 'high',
            'voice_source' => $song->id, 'music' => 'reuse', 'music_id' => $song->id];
        $this->post($review, $reuse)->assertRedirect();
        Http::assertSentCount(2);
        $remix = MusicLabSong::where('id', '!=', $song->id)->sole();
        self::assertSame('high', PoemVoice::details($remix)['level']);
        self::assertNotSame($song->checksum, $remix->checksum);
        self::assertSame(11, $remix->measured_seconds);
        $newVoice = $this->post($review, ['music' => 'reuse', 'music_id' => $song->id] + $this->input())
            ->assertOk()->assertSee('Reusing saved music is free')->assertDontSee('$0.08');
        $this->post($make, ['confirm' => 'yes', 'approval' => $newVoice->viewData('approval')])->assertRedirect();
        Http::assertSentCount(3);
        $saved = $this->post($review, ['submission' => (string) Str::uuid(), 'music' => 'new',
            'description' => 'Second instrumental'] + $reuse)->assertOk()->assertSee('$0.08');
        $this->post($make, ['confirm' => 'yes', 'approval' => $saved->viewData('approval')])->assertRedirect();
        Http::assertSentCount(4);
        self::assertCount(2, Http::recorded(fn ($request) => $request->url() === self::URL));
        $this->assertDatabaseCount('clips', 0);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        $this->post($review, $reuse)->assertSessionHasErrors('music_id');
        $this->get('/admin/music-lab?section=lab_voice&voice_source='.$song->id)->assertNotFound();
        Http::assertSentCount(4);
    }

    public function test_approval_redirects_to_a_pending_player_without_waiting_for_audio(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]));
        $review = $this->post('/admin/music-lab/review', $this->input())->assertOk();
        $confirm = ['approval' => $review->viewData('approval'), 'confirm' => 'yes'];
        $this->post('/admin/music-lab/make', $confirm)->assertRedirect();
        $song = MusicLabSong::sole();
        $this->get(route('admin.music-lab.show', $song))->assertOk()->assertSee('Creating your recording...');
        $this->post('/admin/music-lab/make', $confirm)->assertRedirect();
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\MakePoemRecording::class, 1);
        Http::assertNothingSent();
    }
}
