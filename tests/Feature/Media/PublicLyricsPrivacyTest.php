<?php

namespace Tests\Feature\Media;

use App\Models\Clip;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\Reels\ClipLyricTiming;
use App\Services\Reels\LyricTiming;
use App\Services\Reels\LyricWaveRenderer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class PublicLyricsPrivacyTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private const FIRST_LINE = 'SyntheticHiddenLyricFirstLine';

    private const SECOND_LINE = 'SyntheticHiddenLyricSecondLine';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        Http::preventStrayRequests();
        Queue::fake();
        $this->rebuildIsolatedMediaSchema();
        (require database_path('migrations/2026_12_06_060000_add_legal_acceptance_and_feature_permission.php'))->up();
        $this->useIsolatedMediaDisks();
        // This privacy fixture has no financial tables; isolate the existing Studio balance dependency.
        $minimum = app(\App\Services\CreditService::class)->minimumSongCost();
        $credits = $this->mock(\App\Services\CreditService::class);
        $credits->shouldReceive('spendableBalance')->andReturn(100);
        $credits->shouldReceive('minimumSongCost')->andReturn($minimum);
        Schema::table('clip_features', function (Blueprint $table): void {
            $table->integer('sort_order')->default(0);
        });
    }

    public function test_hidden_lyrics_preserve_explicit_public_title_and_audio(): void
    {
        [$clip, , $audio] = $this->clip('Explicit public title');
        $response = $this->get(route('player.show', $clip->slug))->assertOk()
            ->assertSee('<title>Listen to Explicit public title — Shrang</title>', false)->assertSee($audio->delivery_url, false);
        $this->assertHidden($response->getContent());
        $response->assertSee('<meta property="og:title" content="Explicit public title — Shrang">', false)
            ->assertSee('<meta property="og:description" content="">', false)
            ->assertSee('<meta name="twitter:description" content="">', false);
        $this->get($audio->delivery_url)->assertOk()->assertHeader('content-type', 'audio/mpeg');
        Queue::assertNothingPushed();
    }

    public function test_hidden_lyrics_with_blank_title_keep_first_line_title_fallback(): void
    {
        [$clip] = $this->clip();
        $response = $this->get(route('player.show', $clip->slug))->assertOk()
            ->assertSee('<title>Listen to '.self::FIRST_LINE.' — Shrang</title>', false)
            ->assertSee('<meta property="og:title" content="'.self::FIRST_LINE.' — Shrang">', false)
            ->assertSee('<meta name="twitter:title" content="'.self::FIRST_LINE.' — Shrang">', false);
        $this->assertHiddenBody($response->getContent());
        $response->assertSee('<h1 class="studio-hero__title sh-song-text" lang="en" dir="auto">'.self::FIRST_LINE.'</h1>', false);
        $this->assertSame(self::FIRST_LINE, $clip->display_title);
        $this->assertSame(self::FIRST_LINE, $clip->fresh()->public_display_title);
        $this->assertSame('', $clip->fresh()->title);
    }

    public function test_hidden_metadata_stays_private_without_audio_too(): void
    {
        [$clip] = $this->clip(withAudio: false);
        $response = $this->get(route('player.show', $clip->slug))->assertOk()->assertSee(self::FIRST_LINE);
        $this->assertHiddenBody($response->getContent());
    }

    public function test_opted_in_lyrics_keep_public_body_metadata_and_title_fallback(): void
    {
        [$clip, $owner] = $this->clip(publicLyrics: true);
        $clip->generationJobs()->create(['user_id' => $owner->id, 'job_class' => \App\Jobs\GenerateSongJob::class, 'status' => 'done']);
        MediaAsset::create([
            'clip_id' => $clip->id, 'user_id' => $owner->id, 'type' => 'cover_image',
            'storage_disk' => 'public', 'storage_key' => 'covers/synthetic.jpg',
            'is_primary' => true, 'is_temp' => false, 'lifecycle_status' => 'ready',
        ]);
        $this->get(route('player.show', $clip->slug))->assertOk()
            ->assertSee(self::SECOND_LINE)
            ->assertSee('player-lyrics-card')
            ->assertSee('<title>Listen to '.self::FIRST_LINE.' — Shrang</title>', false)
            ->assertSee('<meta property="og:description" content="'.self::FIRST_LINE.' '.self::SECOND_LINE.'">', false)
            ->assertSee('<meta name="twitter:description" content="'.self::FIRST_LINE.' '.self::SECOND_LINE.'">', false);
        $this->get('/discover')->assertOk()->assertSee(self::FIRST_LINE)->assertSee(self::SECOND_LINE);
        $this->get('/')->assertOk()->assertSee(self::FIRST_LINE);
    }

    public function test_hidden_lyrics_exclude_discover_and_preserve_home_title_and_alt_without_excerpts(): void
    {
        [$clip, $owner] = $this->clip();
        $clip->generationJobs()->create(['user_id' => $owner->id, 'job_class' => \App\Jobs\GenerateSongJob::class, 'status' => 'done']);
        MediaAsset::create([
            'clip_id' => $clip->id, 'user_id' => $owner->id, 'type' => 'cover_image',
            'storage_disk' => 'public', 'storage_key' => 'covers/synthetic.jpg',
            'is_primary' => true, 'is_temp' => false, 'lifecycle_status' => 'ready',
        ]);
        $this->get('/discover')->assertOk()->assertDontSee(self::FIRST_LINE)->assertDontSee(self::SECOND_LINE)
            ->assertDontSee($clip->slug);
        $response = $this->get('/')->assertOk()->assertSee(self::FIRST_LINE)
            ->assertSee('alt="'.self::FIRST_LINE.'"', false);
        $this->assertHiddenBody($response->getContent());

        $clip->update(['title' => 'Explicit discovery title']);
        $this->get('/discover')->assertOk()->assertDontSee('Explicit discovery title')->assertDontSee($clip->slug);
        $response = $this->get('/')->assertOk()->assertSee('Explicit discovery title');
        $this->assertHidden($response->getContent());
    }

    public function test_private_and_moderation_hidden_clips_stay_off_public_surfaces(): void
    {
        (require database_path('migrations/2026_12_06_100000_create_help_center.php'))->up();

        foreach ([['visibility' => 'private'], ['moderation_status' => 'hidden']] as $attributes) {
            [$clip, , $audio] = $this->clip(publicLyrics: true);
            $clip->update($attributes);
            $this->get(route('player.show', $clip->slug))->assertNotFound();
            $this->get($audio->delivery_url)->assertNotFound();
            foreach (['/discover', '/', '/sitemap.xml'] as $url) {
                $response = $this->get($url)->assertOk()->assertDontSee($clip->slug);
                $this->assertHidden($response->getContent());
            }
        }
    }

    public function test_owner_studio_and_my_clips_keep_internal_title_and_lyric_access(): void
    {
        [$clip, $owner] = $this->clip(withAudio: false);
        $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()
            ->assertSee(self::FIRST_LINE)->assertSee(self::SECOND_LINE);
        $this->get('/dashboard')->assertOk()->assertSee(self::FIRST_LINE);
        $this->actingAs(User::factory()->create(['is_active' => true]))->get(route('studio.show', $clip))->assertForbidden();
        $this->get('/dashboard')->assertOk()->assertDontSee(self::FIRST_LINE);
    }

    public function test_dari_singer_text_is_private_and_reel_words_keep_source_onsets(): void
    {
        [$clip, $owner, $audio] = $this->clip(publicLyrics: true);
        $title = 'به پیش امید دیر هیچ';
        $original = $title."\n".'پیش امید دیر هیچ';
        $sung = \App\Services\Pashto\DariSungSpelling::render($original, ['kabuli_vowels'=>'yeh']);
        $sung = \App\Services\Pashto\KabuliSmallWords::render($sung, []);
        self::assertStringContainsString('بَپےش', $sung);
        self::assertSame(8, substr_count($sung, 'ے'));
        self::assertStringContainsString('اُمّےد', $sung);
        $clip->forceFill(['language'=>'fa_af', 'lyrics_input'=>$original, 'script_direction'=>'rtl'])->save();
        $job = new \App\Models\GenerationJob;
        $job->forceFill(['created_at'=>now(), 'request_metadata'=>[
            'effective_model'=>'lyria-4', 'lyrics_sent_to_lyria'=>$sung,
            'lyria_edit'=>\Illuminate\Support\Facades\Crypt::encrypt(['id'=>'test-only']),
            'song_outbound_attempts'=>[['lyrics'=>$sung]],
        ]]);
        $snapshot = \App\Services\SongTakes::snapshot($clip, $audio, $job);
        self::assertSame($original, $snapshot['poem']);
        self::assertSame($original, $snapshot['words']);
        self::assertSame('test-only', \App\Services\SongTakes::interaction($snapshot));
        self::assertSame($title, $clip->public_display_title);
        self::assertSame($title, $clip->display_title);
        $cover = app(\App\Services\PromptService::class)->buildCoverPrompt([
            'title'=>$clip->display_title, 'language'=>$clip->language, 'lyrics'=>$clip->lyrics_input,
        ]);
        self::assertStringContainsString($title, $cover);
        $public = $this->get(route('player.show', $clip->slug))->assertOk()->assertSee($title);
        $studio = $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()->assertSee($title);
        $download = $this->get(route('media.delivery', ['path'=>$audio->storage_key, 'download'=>1]))->assertOk();
        $filename = rawurldecode($download->headers->get('Content-Disposition'));
        self::assertStringContainsString($title.'.mp3', $filename);
        foreach ([$studio->getContent(), $public->getContent(), $filename, $cover] as $output) {
            self::assertStringNotContainsString('اُمّےد', $output);
            self::assertStringNotContainsString('پےش', $output);
        }
        $lines = LyricTiming::lines(ClipLyricTiming::lyrics($clip->fresh()));
        self::assertSame(explode("\n", $original), array_column($lines, 'text'));
        $times = [1.1, 1.35, 1.85, 2.4, 3.5];
        $words = [];
        foreach (explode(' ', $title) as $index=>$text) {
            $words[] = ['index'=>$index, 'text'=>$text, 'start'=>$times[$index], 'end'=>$times[$index]+0.2];
        }
        $cues = LyricTiming::merge($lines, [], [['line_id'=>1,'start'=>1,'end'=>4,'words'=>$words]], 5);
        $visible = LyricWaveRenderer::displayText(['cues'=>$cues])['cues'][0]['words'];
        self::assertSame(explode(' ', $title), array_column($visible, 'text'));
        self::assertSame($times, array_column($visible, 'start'));
        self::assertSame([1.35, 1.85, 2.4, 3.5, 4.0], array_column($visible, 'end'));
        Http::assertNothingSent();
    }

    public function test_studio_showcase_and_reel_timing_keep_original_tatweel(): void
    {
        [$clip, $owner] = $this->clip(publicLyrics: true);
        $original = "دـــل\u{200C}دار";
        $clip->forceFill(['lyrics_input' => $original, 'share_token' => '0123456789abcdef01234567'])->save();
        $this->get(route('player.share', $clip->share_token))->assertNotFound()->assertDontSee($original);
        $this->get(route('player.show', $clip->slug))->assertOk()->assertSee($original);
        $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()->assertSee($original);

        self::assertSame($original, ClipLyricTiming::lyrics($clip->fresh()));
        $lines = LyricTiming::lines(ClipLyricTiming::lyrics($clip));
        $cues = LyricTiming::merge($lines, [['line_id' => 1, 'start' => 1, 'end' => 3]], [], 5);
        self::assertSame($original, LyricWaveRenderer::displayText(['cues' => $cues])['cues'][0]['words'][0]['text']);
        self::assertSame([1.0, 3.0], [$cues[0]['words'][0]['start'], $cues[0]['words'][0]['end']]);
    }

    public function test_status_json_remains_owner_only_and_contains_no_lyrics(): void
    {
        [$clip, $owner] = $this->clip();
        $url = route('studio.clip.status', $clip);
        $this->get($url)->assertRedirect(route('login'));
        $response = $this->actingAs($owner)->getJson($url)->assertOk();
        $this->assertHidden($response->getContent());
        $this->actingAs(User::factory()->create(['is_active' => true]))->getJson($url)->assertForbidden();
    }

    private function assertHiddenBody(string $html): void
    {
        // The first line is allowed as a title only, not as a body or description.
        $this->assertStringNotContainsString(self::SECOND_LINE, $html);
        $this->assertStringNotContainsString('player-lyrics-card', $html);
        $this->assertStringNotContainsString('discover-card__excerpt', $html);
        foreach (['og:description', 'twitter:description'] as $name) {
            if (preg_match('/<meta (?:property|name)="'.preg_quote($name, '/').'" content="([^"]*)">/', $html, $match)) {
                $this->assertStringNotContainsString(self::FIRST_LINE, $match[1]);
            }
        }
    }

    public function test_title_matrix_and_empty_fallback_do_not_change_stored_content(): void
    {
        foreach ([true, false] as $publicLyrics) {
            foreach (['Explicit matrix title', ''] as $title) {
                [$clip, $owner] = $this->clip(title: $title, publicLyrics: $publicLyrics, withAudio: false);
                $expected = $title ?: self::FIRST_LINE;
                $before = $clip->fresh()->getRawOriginal();
                $this->assertSame($expected, $clip->display_title);
                $this->assertSame($expected, $clip->public_display_title);
                $this->get(route('player.show', $clip->slug))->assertOk()
                    ->assertSee('<meta property="og:title" content="'.$expected.' — Shrang">', false)
                    ->assertSee('<meta name="twitter:title" content="'.$expected.' — Shrang">', false);
                $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()->assertSee($expected);
                $this->get('/dashboard')->assertOk()->assertSee($expected);
                $this->assertSame($before, $clip->fresh()->getRawOriginal());
            }
            $clip = new Clip(['title' => '', 'lyrics_input' => '', 'lyrics_public' => $publicLyrics]);
            $this->assertSame('Untitled Clip', $clip->display_title);
            $this->assertSame('Untitled Clip', $clip->public_display_title);
            $clip->lyrics_input = "  Synthetic trimmed title  \r\nSynthetic second line";
            $this->assertSame('Synthetic trimmed title', $clip->public_display_title);
        }
    }

    private function assertHidden(string $html): void
    {
        foreach ([self::FIRST_LINE, self::SECOND_LINE] as $secret) {
            $this->assertStringNotContainsString($secret, $html);
        }
    }

    private function clip(string $title = '', bool $publicLyrics = false, bool $withAudio = true): array
    {
        $owner = User::factory()->create(['is_test' => true, 'is_active' => true]);
        $clip = Clip::create([
            'user_id' => $owner->id, 'title' => $title,
            'lyrics_input' => self::FIRST_LINE."\n".self::SECOND_LINE,
            'lyrics_public' => $publicLyrics, 'language' => 'en', 'script_direction' => 'ltr',
            'status' => 'ready', 'visibility' => 'public', 'moderation_status' => 'active',
            'slug' => 'synthetic-'.Str::uuid(), 'allow_download' => true,
        ]);
        DB::table('clip_features')->insert([
            'id' => (string) Str::uuid(), 'clip_id' => $clip->id,
            'is_blocked' => false, 'featured_at' => now(),
        ]);
        $audio = null;
        if ($withAudio) {
            $key = 'audio/'.$clip->id.'.mp3';
            Storage::disk('public')->put($key, 'synthetic-audio');
            $audio = MediaAsset::create([
                'clip_id' => $clip->id, 'user_id' => $owner->id, 'type' => 'song_audio',
                'storage_disk' => 'public', 'storage_key' => $key, 'mime_type' => 'audio/mpeg',
                'is_primary' => true, 'is_temp' => false, 'lifecycle_status' => 'ready',
            ]);
        }

        return [$clip, $owner, $audio];
    }
}
