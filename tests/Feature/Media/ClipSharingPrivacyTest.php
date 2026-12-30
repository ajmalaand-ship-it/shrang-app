<?php

namespace Tests\Feature\Media;

use App\Actions\CreateClipAction;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\ClipFeature;
use App\Models\MediaAsset;
use App\Models\User;
use App\Jobs\GenerateReelJob;
use App\Models\GenerationJob;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

final class ClipSharingPrivacyTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        $this->rebuildIsolatedMediaSchema();
        $this->useIsolatedMediaDisks();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('s', 32)), 'logging.default' => 'null']);
        Http::preventStrayRequests();
        Bus::fake();
        Schema::table('generation_jobs', function (Blueprint $t): void {
            $t->string('ai_provider')->nullable(); $t->integer('credits_reserved')->default(0);
            $t->json('request_metadata')->nullable();
        });
        Schema::table('clip_features', fn (Blueprint $t) => $t->integer('sort_order')->default(0));
        Schema::create('credit_reservations', function (Blueprint $t): void {
            $t->uuid('id')->primary(); $t->uuid('user_id'); $t->uuid('generation_job_id')->unique();
            $t->integer('amount'); $t->string('status'); $t->timestamp('expires_at')->nullable();
            $t->timestamp('committed_at')->nullable(); $t->timestamp('released_at')->nullable(); $t->timestamps();
        });
        (require database_path('migrations/2026_05_24_133957_create_audit_logs_table.php'))->up();
    }

    private function clip(string $visibility = 'private'): array
    {
        $owner = User::factory()->create(['is_active' => true, 'credit_balance' => 100]);
        $clip = Clip::create(['user_id' => $owner->id, 'title' => 'Synthetic share title', 'slug' => (string) Str::uuid(),
            'language' => 'en', 'status' => 'ready', 'visibility' => $visibility, 'moderation_status' => 'active']);
        return [$clip, $owner];
    }

    private function asset(Clip $clip, string $type = 'song_audio'): MediaAsset
    {
        $disk = $clip->visibility === 'public' ? 'public' : 'media_private';
        $key = 'audio/'.Str::uuid().'.mp3';
        Storage::disk($disk)->put($key, 'synthetic-media-content');
        return MediaAsset::create(['clip_id' => $clip->id, 'user_id' => $clip->user_id, 'type' => $type,
            'storage_disk' => $disk, 'storage_key' => $key, 'mime_type' => $type === 'cover_image' ? 'image/png' : 'audio/mpeg',
            'file_size_bytes' => 23, 'is_temp' => false, 'is_primary' => true, 'lifecycle_status' => 'ready']);
    }

    public function test_playable_song_without_reel_has_one_guest_link_until_withdrawn(): void
    {
        [$clip, $owner] = $this->clip('public');
        $audio = $this->asset($clip);
        $this->placeOnDiscover($clip);
        $clip->update(['allow_download'=>true, 'title'=>'د سهار رڼا']);
        $url = route('player.show', $clip->slug);
        $studio = route('studio.show', $clip);
        foreach (['user', 'admin'] as $role) {
            $owner->forceFill(['role'=>$role, 'is_test'=>true])->save();
            $page = $this->actingAs($owner)->get($studio)->assertOk()
                ->assertSee('data-copy-player="'.$url.'"', false)->assertSee('My songs')
                ->assertDontSee('data-send-file')->assertDontSee('wa.me/')->assertDontSee('Share and download');
            self::assertSame(1, substr_count($page->getContent(), 'data-copy-player='));
            if ($dir = getenv('SHRANG_PLAYBACK_FIXTURE_DIR')) {
                if (! is_dir($dir)) mkdir($dir, 0700, true);
                file_put_contents($dir.'/link-'.$role.'.html', $page->getContent());
            }
            $this->get($url)->assertOk()->assertSee('Back to Studio')->assertSee($studio, false);
            $file = $this->get($audio->download_url)->assertOk()->assertDownload();
            self::assertStringContainsString("filename*=utf-8''".rawurlencode($clip->title.'.mp3'), $file->headers->get('content-disposition'));
            self::assertSame('synthetic-media-content', file_get_contents($file->getFile()->getPathname()));
            auth()->logout();
            $this->get($url)->assertOk()->assertSee('Back to Discover')->assertDontSee('Back to Studio');
        }
        $clip->update(['visibility'=>'private']);
        $this->get($url)->assertNotFound();
        $this->actingAs($owner)->get($studio)->assertOk()->assertDontSee('data-copy-player')->assertDontSee($url, false);
    }

    public function test_studio_and_its_media_are_owner_only_and_old_share_mutations_are_gone(): void
    {
        [$clip, $owner] = $this->clip();
        $audio = $this->asset($clip);
        $this->get(route('studio.show', $clip))->assertRedirect(route('login'));
        $this->get($audio->delivery_url)->assertNotFound();

        [, $other] = $this->clip();
        $this->actingAs($other)->get(route('studio.show', $clip))->assertForbidden();
        $this->get($audio->delivery_url)->assertNotFound();

        $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()
            ->assertSee($audio->delivery_url, false)->assertDontSee('Private songs are kept for 90 days.')
            ->assertDontSee('Copy Link')->assertDontSee('Stop sharing')->assertDontSee('/share-link', false);
        $this->post('/studio/'.$clip->id.'/share-link')->assertNotFound();
        $this->delete('/studio/'.$clip->id.'/share-link')->assertNotFound();
        $this->assertNull($clip->fresh()->share_token);
    }

    public function test_studio_reuses_lyrics_for_the_owner_and_shows_only_saved_music_details(): void
    {
        [$clip, $owner] = $this->clip();
        [, $other] = $this->clip();
        $clip->update(['lyrics_input' => 'Synthetic words to reuse']);
        $audio = $this->asset($clip);
        $reel = $this->asset($clip, 'reel_video');
        $job = GenerationJob::create([
            'user_id' => $owner->id, 'clip_id' => $clip->id,
            'job_class' => GenerateSongJob::class, 'status' => 'done',
            'request_metadata' => ['style' => 'acoustic', 'voice' => 'duet'],
        ]);
        $audio->update(['generation_job_id' => $job->id]);

        $this->actingAs($other)->post(route('studio.reuse-lyrics', $clip))->assertForbidden();
        $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()
            ->assertSee('Acoustic')->assertSee('Duet')->assertSee('#Shrang #EnglishMusic')
            ->assertSee('id="studioReelVideo"', false)->assertDontSee('id="studioAudio"', false)
            ->assertDontSee('data-media-tab', false);
        $this->post(route('studio.reuse-lyrics', $clip))
            ->assertRedirect(route('create', ['lang' => 'en']))
            ->assertSessionHas('_old_input.lyrics', 'Synthetic words to reuse')
            ->assertSessionHas('_old_input.language', 'en')
            ->assertSessionHas('_old_input._progress_step', 3);
        $this->get(route('create', ['lang' => 'en']))->assertOk()
            ->assertSee('data-reuse-back', false)->assertSee(route('studio.show', $clip), false)
            ->assertSee('data-prefill-step="3"', false)->assertSee('Synthetic words to reuse');

        $job->update(['request_metadata' => []]);
        $reel->update(['is_primary' => false]);
        $this->get(route('studio.show', $clip))->assertOk()
            ->assertSee('id="studioAudio"', false)->assertDontSee('id="studioReelVideo"', false)
            ->assertViewHas('songVoice', fn ($value) => $value === null)
            ->assertViewHas('songStyle', fn ($value) => $value === null);
    }

    public function test_private_song_download_uses_a_unicode_name_and_safe_fallback_without_explicit_title(): void
    {
        [$clip,$owner]=$this->clip();
        $clip->update(['title'=>'','lyrics_input'=>"[Verse 1]\nد سهار رڼا",'allow_download'=>true]);
        $file=$this->asset($clip);
        $this->get($file->download_url)->assertNotFound();
        $response=$this->actingAs($owner)->get($file->download_url)->assertOk()->assertDownload();
        $name=$response->headers->get('content-disposition');
        self::assertStringContainsString("filename*=utf-8''".rawurlencode('د سهار رڼا.mp3'),$name);
        self::assertMatchesRegularExpression('/filename="?[\x20-\x7e]+\.mp3"?;/',$name);
    }

    public function test_only_valid_four_allows_multiple_adjacent_lines_and_padding_preserves_repeats(): void
    {
        Bus::fake();
        [$clip,$admin]=$this->clip();
        $admin->update(['role'=>'admin']);
        $clip->update(['lyrics_input'=>"One\nTwo\n\nOne\nTwo",'language'=>'en']);
        $audio=$this->asset($clip);
        $meta=['effective_model'=>'lyria-4','lyria_edit'=>\Illuminate\Support\Facades\Crypt::encrypt(['id'=>'synthetic'])];
        $job=$clip->generationJobs()->create(['user_id'=>$admin->id,'job_class'=>GenerateSongJob::class,
            'status'=>'done','request_metadata'=>$meta]);
        $audio->update(['generation_job_id'=>$job->id,'duration_seconds'=>60]);
        $this->actingAs($admin)->get(route('studio.show',$clip))->assertOk()->assertSee('data-edits',false)
            ->assertSee('data-index="2" data-original="One"',false)->assertSee('data-index="3" data-original="Two"',false)->assertSeeText('Sing again · Free');
        $input=['audio'=>$audio->id,'token'=>(string) Str::uuid(),'index'=>2,'last'=>3,'words'=>"Two\nThree"];
        $url=route('studio.line.sing',$clip);
        $this->post($url,['last'=>2]+$input)->assertStatus(422);
        $this->post($url,$input)->assertRedirect();
        $this->post($url,$input)->assertRedirect();
        Bus::assertDispatchedTimes(\App\Jobs\SingLine::class,1);
        $changes=$clip->generationJobs()->where('job_class',\App\Jobs\SingLine::class)->sole()->request_metadata['studio_change']['lines'];
        self::assertSame([2,3],array_column($changes,'index'));
        self::assertSame("One\nTwo\n\nTwo\nThree",\App\Services\LineChanges::replace($clip->lyrics_input,
            \App\Services\Reels\LyricTiming::lines($clip->lyrics_input),$changes));
        $cues=[];
        for ($i=1;$i<=6;$i++) $cues[$i]=['start'=>3*$i-3,'end'=>3*$i];
        $span=\App\Services\Reels\ClipLyricTiming::span($cues,6,2,3,18);
        self::assertGreaterThanOrEqual(10,$span['end']-$span['start']);
        self::assertLessThanOrEqual(2,$span['first']);
        self::assertGreaterThanOrEqual(3,$span['last']);
        $clip->generationJobs()->where('job_class',\App\Jobs\SingLine::class)->update(['status'=>'failed']);
        $job->update(['request_metadata'=>['effective_model'=>'old']+$meta]);
        $this->get(route('studio.show',$clip))->assertOk()->assertDontSee('data-change-card="fix-line"',false);
        $this->post($url,['token'=>(string)Str::uuid()]+$input)->assertNotFound();
        $job->update(['request_metadata'=>$meta,'completed_at'=>now()->subDays(56)]);
        $this->get(route('studio.show',$clip))->assertOk()->assertDontSee('data-change-card="fix-line"',false);
        $this->assertDatabaseCount('credit_reservations',0);
    }

    public function test_admin_recitation_is_available_for_regeneration_only_with_one_voice(): void
    {
        [$clip, $admin] = $this->clip();
        $admin->update(['role' => 'admin']);
        $clip->update(['language' => 'fa_af', 'lyrics_input' => 'Synthetic words']);
        $this->asset($clip)->update(['duration_seconds' => 60]);
        $this->actingAs($admin)->get(route('studio.show', $clip))->assertOk()->assertSee('value="recitation"', false);
        $url = route('studio.audio.regenerate', $clip);
        $input = ['submission_token' => (string) Str::uuid(), 'style' => 'recitation'];
        $this->post($url, $input + ['voice' => 'choir'])->assertSessionHasErrors('voice');
        Bus::assertNotDispatched(GenerateSongJob::class);
        $this->post($url, $input + ['voice' => 'female'])->assertSessionHasNoErrors();
        Bus::assertDispatched(GenerateSongJob::class, function (GenerateSongJob $song) {
            $params = (new \ReflectionProperty($song, 'params'))->getValue($song);

            return $params['style'] === 'recitation' && $params['voice'] === 'female';
        });
    }

    public function test_retired_recitation_keeps_media_and_reuses_words_with_automatic_style(): void
    {
        [$clip, $owner] = $this->clip('public');
        $clip->update(['language' => 'ps', 'allow_download' => true, 'lyrics_input' => 'Synthetic words to reuse']);
        $this->placeOnDiscover($clip);
        $audio = $this->asset($clip);
        $job = GenerationJob::create([
            'user_id' => $owner->id, 'clip_id' => $clip->id, 'job_class' => GenerateSongJob::class,
            'status' => 'done', 'request_metadata' => ['style' => 'recitation', 'voice' => 'male', 'requested_duration' => 60],
        ]);
        $audio->update(['generation_job_id' => $job->id, 'duration_seconds' => 60]);
        $this->get(route('player.show', $clip->slug))->assertOk()->assertSee('Download MP3')
            ->assertDontSee('recitation')->assertDontSee('Recitation');
        $this->get($audio->delivery_url)->assertOk();
        $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()->assertSee('id="studioAudio"', false)
            ->assertDontSee('recitation')->assertDontSee('Recitation')->assertViewHas('songStyle', null);
        $this->post(route('studio.reuse-lyrics', $clip), ['full_song' => 1])
            ->assertSessionHas('_old_input.style', '')->assertSessionHas('_old_input.voice', 'male');
        $this->post(route('studio.audio.regenerate', $clip), [
            'submission_token' => (string) Str::uuid(), 'style' => 'recitation',
        ])->assertSessionHasErrors('style');
        $this->assertSame('recitation', $job->fresh()->request_metadata['style']);
        Bus::assertNotDispatched(GenerateSongJob::class);
        $this->post(route('studio.audio.regenerate', $clip), [
            'submission_token' => (string) Str::uuid(), 'style' => '',
        ])->assertSessionHasNoErrors()->assertRedirect();
        Bus::assertDispatched(GenerateSongJob::class, function (GenerateSongJob $song) {
            $params = (new \ReflectionProperty($song, 'params'))->getValue($song);

            return $params['is_regeneration'] && $params['style'] === '';
        });
    }

    public function test_old_share_links_and_unplaced_public_slugs_do_not_disclose_media_or_metadata(): void
    {
        [$clip] = $this->clip('public');
        $clip->forceFill(['share_token' => '0123456789abcdef01234567', 'lyrics_input' => 'Synthetic private lyrics'])->save();
        $file = $this->asset($clip);
        foreach ([route('player.share', $clip->share_token), route('player.show', $clip->slug)] as $url) {
            $this->get($url)->assertNotFound()->assertSee('This page or song is no longer available.')
                ->assertSee('Create a song')->assertDontSee($clip->title)->assertDontSee('Synthetic private lyrics')
                ->assertDontSee($file->storage_key)->assertHeader('X-Robots-Tag', 'noindex');
        }
        $this->get(route('media.shared', ['share_token' => $clip->share_token, 'asset' => $file->id]))
            ->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex');
        $this->get($file->delivery_url)->assertNotFound();
        Storage::disk('public')->assertExists($file->storage_key);
        $this->assertSame('0123456789abcdef01234567', $clip->fresh()->share_token);
    }

    public function test_homepage_and_discover_placements_authorize_private_disk_media_until_removed(): void
    {
        (require database_path('migrations/2026_12_06_100000_create_help_center.php'))->up();

        [$clip, $owner] = $this->clip();
        $file = $this->asset($clip);
        $cover = $this->asset($clip, 'cover_image');
        $owner->forceFill(['is_test' => true])->save();
        $clip->forceFill(['visibility' => 'public'])->save();
        $setting = \App\Models\AdminSetting::create(['key' => 'homepage_featured_en', 'cast' => 'json',
            'value' => json_encode(['hero' => null, 'songs' => [$clip->id]])]);
        $url = route('player.show', $clip->slug);
        $this->get($url)->assertOk()->assertSee($file->delivery_url, false)->assertSee($cover->delivery_url, false)
            ->assertDontSee('embed-input', false)->assertDontSee('share-url-input', false);
        $this->get($file->delivery_url, ['Range' => 'bytes=2-8'])->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 2-8/23');
        $this->get($cover->delivery_url)->assertOk();
        $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        $this->assertStringNotContainsString($clip->slug, $this->get(route('sitemap'))->getContent());
        $setting->delete();
        app(\App\Services\AdminSettingsService::class)->flush('homepage_featured_en');
        $this->get($url)->assertNotFound();
        $this->get($file->delivery_url)->assertNotFound();

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $placement = ClipFeature::create(['clip_id' => $clip->id, 'featured_by' => $admin->id, 'featured_at' => now()]);
        $this->get($url)->assertOk();
        $this->get($file->delivery_url)->assertOk();
        $placement->delete();
        $this->get($url)->assertNotFound();
        $this->get($file->delivery_url)->assertNotFound();
        $this->actingAs($owner)->get($file->delivery_url)->assertOk();
        $this->assertSame('media_private', $file->fresh()->storage_disk);
        Storage::disk('public')->assertMissing($file->storage_key);
    }

    public function test_admin_visibility_without_a_placement_cannot_publish_the_player_and_is_audited(): void
    {
        [$clip, $owner] = $this->clip();
        $file = $this->asset($clip);
        $this->actingAs($owner)->post(route('admin.clips.publish', $clip))->assertForbidden();
        $this->patch('/studio/'.$clip->id.'/visibility', ['visibility' => 'public'])->assertNotFound();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->post(route('admin.clips.publish', $clip))->assertForbidden();
        $this->post(route('admin.clips.unpublish', $clip))->assertForbidden();
        $this->assertSame('private', $clip->fresh()->visibility);
        $this->assertSame('media_private', $file->fresh()->storage_disk);
    }

    public function test_pending_and_ready_reels_stay_with_the_source_when_a_new_version_is_requested(): void
    {
        [$clip, $owner] = $this->clip();
        $audio = $this->asset($clip);
        $audio->update(['duration_seconds' => 30]);
        $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()->assertSee('audio-regeneration-open', false);
        $reelJob = GenerationJob::create([
            'user_id' => $owner->id, 'clip_id' => $clip->id, 'job_class' => GenerateReelJob::class, 'status' => 'running',
        ]);
        $this->get(route('studio.show', $clip))->assertOk()->assertSee('id="audio-regeneration-open"', false);
        $reelJob->update(['status' => 'done']);
        $reel = $this->asset($clip, 'reel_video');
        $reel->update(['mime_type' => 'video/mp4']);
        $this->get(route('studio.show', $clip))->assertOk()->assertSee('studioReelVideo')
            ->assertSee('id="audio-regeneration-open"', false);
        $input = ['submission_token'=>(string) Str::uuid(), 'song_length'=>60];
        $this->post(route('studio.audio.regenerate',$clip),$input)->assertSessionHasNoErrors();
        $this->post(route('studio.audio.regenerate',$clip),$input)->assertSessionHasNoErrors();
        $child = Clip::where('ai_metadata->version_source',$clip->id)->sole();
        self::assertSame(2,$child->ai_metadata['version_number']);
        self::assertSame('private',$child->visibility);
        self::assertSame(0,$child->mediaAssets()->count());
        self::assertSame(2,$clip->mediaAssets()->where('is_primary',true)->count());
        $this->get($audio->delivery_url, ['Range' => 'bytes=5-12'])->assertStatus(206);
        $this->get($reel->delivery_url, ['Range' => 'bytes=5-12'])->assertStatus(206)
            ->assertHeader('Content-Type', 'video/mp4')->assertHeader('Content-Range', 'bytes 5-12/23');
        $this->assertSame(1, DB::table('credit_reservations')->count());
        Bus::assertDispatchedTimes(GenerateSongJob::class,1);
    }

    public function test_missing_choice_and_unverified_publication_are_rejected(): void
    {
        $user = User::factory()->create(['is_active' => true, 'credit_balance' => 100]);
        $input = ['submission_token' => (string) Str::uuid(), 'lyrics' => 'Words for a song', 'language' => 'en'];
        $this->actingAs($user)->post(route('create.song'), $input)->assertSessionHasErrors('visibility');
        $user->forceFill(['email_verified_at' => null])->save();
        $this->get(route('create'))->assertSee(__('publication.verify'));
        $this->post(route('create.song'), $input + ['visibility' => 'public'])->assertRedirect();
        self::assertSame(0, Clip::where('user_id', $user->id)->count());
    }

    public function test_public_choice_is_pending_until_completion_and_background_stays_private(): void
    {
        $owner = User::factory()->create(['is_active' => true, 'credit_balance' => 100]);
        foreach (['song', 'bed'] as $kind) {
            $this->actingAs($owner)->post(route('create.'.$kind), ['submission_token' => (string) Str::uuid(),
                'lyrics' => 'Synthetic content', 'language' => 'en', 'visibility' => 'public'])->assertRedirect()->assertSessionHasNoErrors();
        }
        $song = Clip::where('ai_metadata->owner_public', true)->sole();
        self::assertSame('public', app(\App\Services\AdminSongPublication::class)->previousChoice($owner));
        $this->get('/create')->assertSee('class="sh-badge">Public', false)
            ->assertDontSee('value="public" checked', false);
        $updates = app(\App\Services\AdminSongPublication::class)->newSongUpdates($song, $song->generationJobs()->sole(), false);
        self::assertSame('public', $updates['visibility']);
        self::assertSame(2, Clip::where('user_id', $owner->id)->where('visibility', 'private')->count());
        self::assertSame(0, Clip::where('visibility', 'public')->count());
        $result = app(CreateClipAction::class)->execute(['user_id' => $owner->id, 'job_class' => GenerateSongJob::class, 'visibility' => 'public']);
        self::assertSame('private', $result['clip']->visibility);
    }

    public function test_song_choice_is_required_and_studio_get_is_read_only(): void
    {
        [$clip, $owner] = $this->clip();
        foreach (['user', 'admin'] as $role) {
            $owner->update(['role' => $role]);
            $response = $this->actingAs($owner)->get(route('create'))->assertOk();
            self::assertFalse(str_contains($response->getContent(), 'name="legal"'));
            $response->assertSee('name="visibility" required', false)
                ->assertDontSee('value="public" checked', false);
        }
        $response = $this->get(route('studio.show', $clip))->assertOk();
        self::assertFalse(str_contains($response->getContent(), 'name="visibility"'));
        $response->assertDontSee('studio-share-form', false);
        self::assertNull($clip->fresh()->share_token);
    }

    public function test_studio_shows_the_requested_song_length_and_the_actual_uploaded_audio_length(): void
    {
        [$song, $owner] = $this->clip();
        $job = GenerationJob::create([
            'user_id' => $owner->id, 'clip_id' => $song->id, 'job_class' => GenerateSongJob::class,
            'status' => 'done', 'request_metadata' => ['requested_duration' => 60],
        ]);
        $this->asset($song)->update(['generation_job_id' => $job->id, 'duration_seconds' => 42]);

        [$upload] = $this->clip();
        $upload->update(['user_id' => $owner->id]);
        $this->asset($upload, 'uploaded_audio')->update(['duration_seconds' => 161]);
        $this->actingAs($owner)->get(route('studio.show', $song))->assertOk()->assertSee('1 minute');
        $this->get(route('studio.show', $upload))->assertOk()->assertSee('2:41');
    }

    public function test_square_player_keeps_one_audio_element_while_the_cover_arrives(): void
    {
        foreach (['user', 'admin', 'public'] as $role) {
            auth()->logout();
            [$clip, $owner] = $this->clip($role === 'public' ? 'public' : 'private');
            $audio = $this->asset($clip);
            $job = GenerationJob::create([
                'clip_id' => $clip->id, 'user_id' => $owner->id, 'job_class' => GenerateSongJob::class,
                'status' => 'done', 'completed_at' => now(), 'request_metadata' => ['auto_cover_included' => true],
            ]);
            $audio->update(['generation_job_id' => $job->id]);
            $cover = $clip->generationJobs()->create([
                'user_id' => $owner->id, 'status' => 'running', 'parent_generation_job_id' => $job->id,
                'job_class' => \App\Jobs\GenerateCoverImageJob::class, 'request_metadata' => ['cover_mode' => 'automatic'],
            ]);
            if ($role === 'public') {
                $this->placeOnDiscover($clip);
                $url = route('player.show', $clip->slug);
            } else {
                $owner->forceFill(['role' => $role])->save();
                $this->actingAs($owner);
                $url = route('studio.show', $clip);
            }
            $pending = $this->get($url)->assertOk()->assertSee('Your cover is being painted');
            if ($role === 'public') {
                $pending->assertSee('data-public-painting', false)->assertDontSee('data-cover-widget', false);
            }
            $this->asset($clip, 'cover_image');
            $cover->update(['status' => 'done', 'completed_at' => now()]);
            $ready = $this->get($url)->assertOk()->assertDontSee('data-public-painting', false);
            if ($role === 'public') {
                $ready->assertSee('data-public-art', false);
            }
            foreach ([$pending, $ready] as $page) {
                $page->assertSeeInOrder(['song-studio-player song-art', 'id="studioAudio"', 'dir="ltr" data-media-controls="studioAudio"', 'data-seek', 'data-skip="-10"', 'data-play ', 'data-skip="10"', 'studio-hero__title'], false);
                self::assertSame(1, substr_count($page->getContent(), 'id="studioAudio"'));
            }
        }
    }

    public function test_ready_studio_and_showcase_players_use_the_same_seek_controls(): void
    {
        [$private, $owner] = $this->clip();
        $this->asset($private);
        $studio = $this->actingAs($owner)->get(route('studio.show', $private))->assertOk();
        $studio->assertSee('id="studioAudio"', false)->assertSee('data-media-controls="studioAudio"', false)
            ->assertSee('type="range"', false)->assertSee('js/song-studio.js', false);
        auth()->logout();
        [$public] = $this->clip('public');
        $this->asset($public);
        $this->placeOnDiscover($public);
        $player = $this->get(route('player.show', $public->slug))->assertOk();
        $player->assertSee('id="studioAudio"', false)->assertSee('data-media-controls="studioAudio"', false)
            ->assertSee('type="range"', false)->assertSee('js/song-studio.js', false);
        if ($dir = getenv('SHRANG_PLAYBACK_FIXTURE_DIR')) {
            if (! is_dir($dir)) mkdir($dir, 0700, true);
            (new \Symfony\Component\Process\Process(['/usr/bin/ffmpeg', '-y', '-f', 'lavfi',
                '-i', 'sine=frequency=440:duration=6', '-codec:a', 'libmp3lame', $dir.'/audio.mp3']))->mustRun();
            file_put_contents($dir.'/studio.html', $studio->getContent());
            file_put_contents($dir.'/public.html', $player->getContent());
        }
        Http::assertNothingSent();
    }

    public function test_public_player_shows_only_known_music_details_and_respects_download_permission(): void
    {
        [$clip, $owner] = $this->clip('public');
        $clip->update(['allow_download' => false]);
        $this->placeOnDiscover($clip);
        $audio = $this->asset($clip);
        $reel = $this->asset($clip, 'reel_video');
        $job = GenerationJob::create([
            'user_id' => $owner->id, 'clip_id' => $clip->id, 'job_class' => GenerateSongJob::class,
            'status' => 'done', 'request_metadata' => ['style' => 'acoustic', 'voice' => 'duet'],
        ]);
        $audio->update(['generation_job_id' => $job->id, 'duration_seconds' => 90]);

        $url = route('player.show', $clip->slug);
        $this->get($url)->assertOk()->assertSee('Acoustic')->assertSee('Duet')->assertSee('1:30')
            ->assertSee('id="studioReelVideo"', false)->assertDontSee('id="studioAudio"', false)
            ->assertDontSee('Download reel')->assertDontSee('Download MP3');

        $job->update(['request_metadata' => ['style' => 'Private customization text']]);
        $reel->update(['is_primary' => false]);
        $clip->update(['allow_download' => true]);
        $this->actingAs($owner)->get($url)->assertOk()->assertSee('Download MP3')
            ->assertDontSee('Download reel')->assertDontSee('id="studioReelVideo"', false)
            ->assertDontSee('Private customization text')->assertDontSee('data-song-edit', false);
    }

    public function test_additive_migration_preserves_existing_clips_without_backfill(): void
    {
        $migration = require base_path('database/migrations/2026_11_29_060000_add_share_token_to_clips.php');
        $migration->down();
        [$clip] = $this->clip('public'); $slug = $clip->slug;
        $migration->up();
        self::assertNull($clip->fresh()->share_token);
        self::assertSame($slug, $clip->fresh()->slug); self::assertSame('public', $clip->fresh()->visibility);
        self::assertTrue(collect(Schema::getIndexes('clips'))->contains(fn ($i) => $i['unique'] && $i['columns'] === ['share_token']));
        [$another] = $this->clip();
        self::assertNull($another->fresh()->share_token);
    }
}
