<?php

namespace Tests\Feature\Admin;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateSongJob;
use App\Models\Clip;
use App\Models\ClipReport;
use App\Models\GenerationJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class UserSongsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('u', 32))]);
        Http::preventStrayRequests();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
        Storage::fake(config('media.public_disk'));
        Storage::fake(config('media.private_disk'));
    }

    public function test_feed_is_admin_only_read_only_newest_first_and_excludes_team_and_test_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['name' => 'Public creator', 'is_active' => true]);
        $test = User::factory()->create(['is_active' => true, 'name' => 'Excluded test account']);
        $test->forceFill(['is_test' => true])->save();
        $team = $this->job($admin, 'Excluded admin creation');
        $sandbox = $this->job($test, 'Excluded test creation');
        $old = $this->job($owner, "Public older line\nDo not show this second line");
        $old->forceFill(['created_at' => now()->subDay()])->save();
        $failed = $this->job($owner, 'Public newer failure', 'failed');
        $failed->update(['error_message' => 'provider_rejected']);
        $sensitive = $this->job($owner, 'Unlisted private lyrics', visibility: 'private');
        $reported = $this->job($owner, 'Public reported line', type: GenerateBedMusicJob::class);
        $media = $sensitive->clip->mediaAssets()->where('type', 'song_audio')->firstOrFail();
        $preview = route('admin.user-songs.preview', ['job' => $sensitive, 'kind' => 'play']);
        $failedMedia = $failed->clip->mediaAssets()->where('type', 'song_audio')->firstOrFail();

        $this->get('/admin/user-songs')->assertRedirect('/login');
        $this->actingAs($owner)->get('/admin/user-songs')->assertForbidden();
        $this->get('/admin/moderation')->assertForbidden();
        $this->get($preview)->assertForbidden();

        $this->actingAs($admin)->get('/admin/moderation')->assertStatus(301)->assertRedirect('/admin/user-songs');
        $this->get('/admin/user-songs/reports')->assertOk()->assertSeeText('Reports')
            ->assertSee('value="personal_information"', false)->assertSeeText(__('publication.personal'));
        $this->get('/admin/user-songs')->assertOk()->assertSeeText('User songs')
            ->assertSeeInOrder(['Public newer failure', 'Public older line'])
            ->assertDontSeeText('The request was refused.')->assertSeeText('Failed')
            ->assertDontSee('provider_rejected')
            ->assertDontSee($team->id)->assertDontSee($sandbox->id)
            ->assertDontSeeText('Do not show this second line')
            ->assertSee($sensitive->id)->assertSeeText('Unlisted private lyrics')->assertSee($preview)
            ->assertDontSee($failedMedia->delivery_url)
            ->assertSeeText('Reported (0)')
            ->assertSee(route('admin.user-songs.show', $old));
        $this->get(route('admin.user-songs.show', $failed))->assertOk()->assertSeeText('The request was refused.');
        $this->get(route('admin.user-songs.show', $old))->assertOk()
            ->assertSee(route('admin.jobs.index', ['search' => $old->id]).'#job-'.$old->id);
        $this->get(route('admin.jobs.index', ['search' => $old->id]))->assertOk()->assertSee('id="job-'.$old->id.'"', false)
            ->assertSeeText('Do not show this second line');
        $this->get('/admin/user-songs?status=done')->assertSeeText('Public older line')->assertDontSeeText('Public newer failure');
        $this->get('/admin/user-songs?status=failed')->assertSeeText('Public newer failure')->assertDontSee('data-preview=', false);
        $this->get('/admin/user-songs?type=bed')->assertSeeText('Public reported line')->assertDontSeeText('Public older line');

        ClipReport::create(['reporter_user_id' => $admin->id, 'reported_clip_id' => $reported->clip_id, 'reason' => 'spam', 'status' => 'pending']);
        $this->get('/admin/user-songs?reported=1')->assertSeeText('Reported (1)')->assertSeeText('Review reports')
            ->assertSeeText('Public reported line')->assertDontSeeText('Public older line');
        $this->get('/admin/user-songs/reports')->assertOk();

        $auditCount = DB::table('audit_logs')->count();
        $this->get($media->delivery_url)->assertNotFound();
        $this->get($preview)->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        $this->head($preview)->assertOk();
        $this->get(route('admin.user-songs.preview', ['job' => $sensitive, 'kind' => 'cover']))->assertOk();
        $sensitive->clip->update(['moderation_status' => 'hidden']);
        $this->get($preview)->assertOk();
        $this->assertDatabaseCount('audit_logs', $auditCount);
        $this->get(route('admin.user-songs.preview', ['job' => $team, 'kind' => 'play']))->assertNotFound();
        $this->assertSame('private', $sensitive->clip->fresh()->visibility);
        $this->assertDatabaseCount('clip_stats', 0);
    }

    public function test_filters_match_creator_or_normalized_lyrics(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['name' => 'Example creator', 'is_active' => true]);
        $job = $this->job($owner, 'مَڼې كـتاب ۀ', visibility: 'private', language: 'ps');
        $this->job(User::factory()->create(['is_active' => true]), 'Unrelated song');

        $this->actingAs($admin)->get('/admin/user-songs?'.http_build_query(['language' => 'ps', 'search' => 'مڼي کتاب ه']))
            ->assertOk()->assertSee($job->id)->assertDontSeeText('Unrelated song');
        $this->get('/admin/user-songs?'.http_build_query(['search' => 'Example creator']))
            ->assertOk()->assertSee($job->id)->assertDontSeeText('Unrelated song');
    }

    public function test_internal_visibility_preserves_files_and_denies_cross_account_requests(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['role' => 'user', 'is_test' => true, 'is_active' => true]);
        $clip = $this->job($owner, 'Other language with enough words for search', language: 'ur')->clip;
        $url = route('studio.admin-song-visibility', $clip);
        $this->actingAs($admin)->patch($url, ['visibility' => 'private'])->assertForbidden();
        $this->actingAs($owner)->patch($url, ['visibility' => 'private'])->assertRedirect();
        foreach ($clip->mediaAssets()->get() as $asset) {
            self::assertSame(config('media.private_disk'), $asset->storage_disk);
            Storage::disk(config('media.public_disk'))->assertMissing($asset->storage_key);
            self::assertSame('synthetic preview bytes', Storage::disk($asset->storage_disk)->get($asset->storage_key));
        }
        $this->patch($url, ['visibility' => 'public'])->assertRedirect();
        $this->get('/player/'.$clip->slug)->assertOk();
        $this->get('/sitemap.xml')->assertSee('/player/'.$clip->slug);
        $this->assertDatabaseHas('audit_logs', ['target_id' => $clip->id, 'action' => 'internal.song.private']);
    }

    public function test_internal_defaults_are_private_and_leave_member_and_regeneration_alone(): void
    {
        $service = app(\App\Services\AdminSongPublication::class);
        foreach ([['role' => 'admin'], ['is_test' => true], ['email' => 'EDITOR@hindara.com'], []] as $fields) {
            $owner = User::factory()->create($fields + ['is_active' => true, 'role' => 'user']);
            $owner->forceFill($fields)->save();
            $job = $this->job($owner, 'Demo');
            $clip = $job->clip;
            $clip->status = 'processing';
            self::assertSame($fields ? ['visibility' => 'private', 'lyrics_public' => false] : [],
                $service->newSongUpdates($clip, $job, false));
            self::assertSame([], $service->newSongUpdates($clip, $job, true));
        }
    }

    public function test_seo_lock_internal_bulk_and_owner_buttons_preserve_other_owners(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $test = User::factory()->create(['role' => 'user', 'is_test' => true, 'is_active' => true]);
        $normal = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $a = $this->job($admin, 'Alpha with enough words for search', visibility: 'private')->clip;
        $b = $this->job($test, 'Bravo with enough words for search', visibility: 'private')->clip;
        $other = $this->job($normal, 'Charlie', visibility: 'private')->clip;
        $url = '/admin/user-songs/bulk';
        $both = ['clips' => [$a->id, $b->id]];
        $this->actingAs($test)->get('/dashboard')->assertOk()->assertSee(route('studio.admin-song-visibility', $b), false);
        $this->actingAs($admin)->get('/admin/user-songs?internal=1')->assertOk()
            ->assertSee('Alpha')->assertSee('Bravo')->assertDontSee('Charlie')->assertSee('data-internal-song', false);
        $this->post($url, ['clips' => [$a->id, $other->id], 'action' => 'public'])->assertForbidden();
        self::assertSame('private', $a->fresh()->visibility);
        $this->post($url, $both + ['action' => 'public'])->assertRedirect()->assertSessionHasNoErrors();
        foreach ([$a, $b] as $song) {
            $this->get('/sitemap.xml')->assertSee('/player/'.$song->slug);
            $this->get('/player/'.$song->slug)->assertOk()->assertHeaderMissing('X-Robots-Tag');
        }
        app(\App\Services\HomepageContent::class)->save('en', null, [$a->id, $b->id], $admin->id);
        $this->post($url, $both + ['action' => 'private'])->assertRedirect()->assertSessionHasNoErrors();
        foreach ([$a, $b] as $song) {
            $this->get('/player/'.$song->slug)->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex');
            $this->get('/sitemap.xml')->assertDontSee('/player/'.$song->slug);
            self::assertFalse($song->feature()->exists());
            self::assertNotNull($song->fresh()->file_retention_reset_at);
            self::assertNotContains($song->id, app(\App\Services\HomepageContent::class)->selection('en')['songs']);
            self::assertSame(2, $song->mediaAssets()->count());
        }
        $this->post($url, $both + ['action' => 'delete'])->assertSessionHasErrors('confirm');
        $this->post($url, $both + ['action' => 'delete', 'confirm' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        self::assertSame(0, Clip::whereKey($both['clips'])->count());
        self::assertSame('private', $other->fresh()->visibility);
    }

    public function test_seo_lock_explicit_publication_moderation_and_rollback(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $job = $this->job($owner, 'A clear melody carries these lines into the morning', visibility: 'private');
        $song = $job->clip;
        $path = '/player/'.$song->slug;
        $toggle = route('studio.admin-song-visibility', $song);
        $action = route('admin.user-songs.publication', $song);
        $media = app(\App\Services\MediaStorageService::class)->deliveryUrl($song->mediaAssets()->where('type', 'song_audio')->first());
        $this->get($path)->assertNotFound();
        $this->get($media)->assertNotFound();
        $this->get('/create')->assertDontSee('name="visibility"', false);
        $this->actingAs($owner)->get('/dashboard')->assertSee($toggle, false);
        $this->patch($toggle, ['visibility' => 'public'])->assertRedirect();
        $this->get(route('studio.show', $song))->assertDontSee(__('publication.keep'));
        auth()->logout();
        $this->get($path)->assertOk()->assertHeaderMissing('X-Robots-Tag')
            ->assertDontSee($owner->email)->assertDontSee($owner->name)->assertSee('Report');
        $this->get($media)->assertOk();
        $this->get('/sitemap.xml')->assertSee($path);
        $this->get('/discover')->assertOk()->assertSee($path);
        $this->get('/')->assertDontSee($path);
        self::assertFalse($song->feature()->exists());
        $song->forceFill(['created_at' => now()->subDays(150)])->save();
        self::assertFalse(app(\App\Services\ClipExpiryRunner::class)->due()->contains('id', $song->id));
        $this->actingAs($admin)->get('/admin/user-songs?publication=indexed')->assertOk()
            ->assertDontSee($action, false)->assertSee(route('admin.user-songs.show', $job));
        $this->get(route('admin.user-songs.show', $job))->assertOk()->assertSee($action, false)->assertSeeText('Force noindex');
        $this->post($action, ['action' => 'block'])->assertRedirect();
        $this->get(route('admin.user-songs.show', $job))->assertOk()->assertSeeText('Allow indexing')->assertSeeText('Noindex');
        $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        $this->post($action, ['action' => 'allow'])->assertRedirect();
        $this->get('/sitemap.xml')->assertSee($path);
        $this->post(route('admin.settings.publication'), ['enabled' => 0])->assertRedirect();
        $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        $this->get('/sitemap.xml')->assertDontSee($path);
        $this->get('/create')->assertDontSee('name="visibility"', false);
        $this->assertSame('public', $song->fresh()->visibility);
        $this->post(route('admin.settings.publication'), ['enabled' => 1])->assertRedirect();
        $this->post($action, ['action' => 'hide'])->assertRedirect();
        $this->get(route('admin.user-songs.show', $job))->assertOk()->assertSeeText('Unhide');
        $this->get($path)->assertNotFound();
        $this->actingAs($owner)->get(route('studio.show', $song))->assertSee(__('publication.removed'));
        $this->patch($toggle, ['visibility' => 'public'])->assertNotFound();
        $this->actingAs($admin)->post($action, ['action' => 'unhide'])->assertRedirect();
        self::assertSame('private', $song->fresh()->visibility);
        $this->actingAs($owner)->patch($toggle, ['visibility' => 'public'])->assertRedirect();
        $this->patch($toggle, ['visibility' => 'private'])->assertRedirect();
        auth()->logout();
        $this->get($path)->assertNotFound();
        $this->get($media)->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee($path);
        $owner->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($owner)->patch($toggle, ['visibility' => 'public'])->assertForbidden();
        self::assertSame('private', $song->fresh()->visibility);
    }

    public function test_public_link_search_gates_and_report_resolution(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $job = $this->job($owner, 'Short', visibility: 'private');
        $song = $job->clip;
        $path = '/player/'.$song->slug;
        $toggle = route('studio.admin-song-visibility', $song);
        $this->actingAs($owner)->patch($toggle, ['visibility' => 'public'])->assertRedirect();
        auth()->logout();
        $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        $song->update(['lyrics_input' => 'A clear melody carries these lines into the morning']);
        $this->get('/sitemap.xml')->assertSee($path);
        $this->post(route('clips.report', $song->slug), ['reason' => 'personal_information'])->assertSessionHasNoErrors();
        $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        $this->get('/discover')->assertDontSee($path);
        $this->actingAs($admin)->post(route('admin.moderation.resolve', $song->reports()->sole()))->assertRedirect();
        $this->get('/sitemap.xml')->assertSee($path);
        $owner->forceFill(['email_verified_at' => null])->save();
        $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        $owner->forceFill(['email_verified_at' => now()])->save();
        $asset = $song->mediaAssets()->where('type', 'song_audio')->first();
        Storage::disk($asset->storage_disk)->delete($asset->storage_key);
        $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
        $this->get('/sitemap.xml')->assertDontSee($path);
    }

    public function test_song_detail_uses_original_input_and_compares_the_saved_writer_draft(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true]);
        $job = $this->job($owner, "[Chorus]\n[Verse 1]\nFirst real line", visibility: 'private');
        $job->clip->update(['title' => '[Chorus]']);
        $url = route('admin.user-songs.show', $job);
        $this->get($url)->assertRedirect('/login');
        $this->actingAs($owner)->get($url)->assertForbidden();
        $this->actingAs($admin)->get('/admin/user-songs')->assertOk()
            ->assertSeeText('First real line')->assertDontSeeText('[Chorus]')->assertSee($url)
            ->assertSee('data-jump="-10"', false)->assertSee('data-jump="10"', false)->assertSee('data-position', false);
        $input = ['lyrics' => "  Original\n\n  line  ", 'creative_direction' => 'Soft piano', 'voice' => 'male'];
        $meta = ['has_writer_source' => false, 'lyrics_sent_to_lyria' => 'مُوسِیقي', 'effective_model' => 'fixture-model',
            'pashto_singing' => ['marking' => ['completeness' => 93]], 'song_outbound_attempts' => [['prompt' => 'private sentinel']]];
        $job->update(['retry_request' => ['input' => $input], 'request_metadata' => $meta, 'credits_charged' => 7]);
        $this->get($url)->assertOk()->assertSeeText(__('user_songs.own'))->assertSee($input['lyrics'])
            ->assertSeeText('Soft piano')->assertSeeText('fixture-model')->assertSeeText('مُوسِیقي')->assertSeeText('93%')
            ->assertSee(route('admin.users.show', $owner))->assertDontSee('private sentinel')->assertDontSee('name="action"', false);
        $input['writer_source'] = ['lyrics' => $input['lyrics'], 'idea' => 'Morning light'];
        $job->update(['retry_request' => ['input' => $input], 'request_metadata' => ['has_writer_source' => true]]);
        $this->get($url)->assertOk()->assertSeeText(__('user_songs.written'))->assertSeeText('Morning light');
        $input['lyrics'] = 'Edited line';
        $job->update(['retry_request' => ['input' => $input]]);
        $this->get($url)->assertOk()->assertSeeText(__('user_songs.mixed'))->assertSeeText('Edited line');
        $this->get($url.'?internal=1')->assertNotFound();
        $job->update(['user_id' => User::factory()->create()->id]);
        $this->get($url)->assertNotFound();
    }

    public function test_song_detail_limits_versions_and_reels_to_the_owner_and_shows_missing_evidence_honestly(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true]);
        $job = $this->job($owner, 'Matching words');
        $other = $this->job($owner, 'Matching words');
        $foreign = $this->job(User::factory()->create(), 'Matching words');
        $reel = GenerationJob::create(['user_id' => $owner->id, 'clip_id' => $job->clip_id,
            'job_class' => \App\Jobs\GenerateReelJob::class, 'status' => 'done']);
        $job->update(['request_metadata' => ['pashto_skipped_for_language' => true, 'style' => 'pop']]);
        $job->clip->update(['title' => 'A real title']);
        ClipReport::create(['reporter_user_id' => $admin->id, 'reported_clip_id' => $job->clip_id, 'reason' => 'spam', 'status' => 'pending']);
        $this->actingAs($admin)->get(route('admin.user-songs.show', $job))->assertOk()
            ->assertSeeText('A real title')->assertSeeText(__('create_smart.skipped'))->assertSeeText('Not recorded')
            ->assertSeeText('Spam')->assertSeeText('Pending')->assertSeeText('Noindex')
            ->assertSee(route('admin.user-songs.show', $reel))->assertSee(route('admin.user-songs.show', $other))
            ->assertDontSee($foreign->id);
    }

    public function test_admin_titles_skip_damaged_headings_and_keep_real_titles_without_editing_songs(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true]);
        $lyrics = "\u{200B}[Intro]\n**[Intro – soft]**\n_(Intro)_\nVerse 1]\n[Chorus\n[بند ۲]First real line\nAnother line";
        $labels = ['Verse]', 'verse 1]', '[Verse 1', 'Chorus]', '[Choru', 'ntro]', '1]', 'Verso ۲]', 'INTRO – soft]', '[Chorus]', ''];
        foreach ($labels as $label) {
            $job = $this->job($owner, $lyrics);
            $job->clip->update(['title' => $label]);
        }
        $real = $this->job($owner, $lyrics);
        $real->clip->update(['title' => 'A verse for you']);
        $inline = $this->job($owner, '[Verse 1]Sunrise [Chorus]Evening');
        $empty = $this->job($owner, "Chorus]\n[Intro]");
        $cards = $this->actingAs($admin)->get('/admin/user-songs')->assertOk()->viewData('cards')->keyBy('id');
        self::assertCount(count($labels), $cards->where('title', 'First real line'));
        self::assertSame('A verse for you', $cards[$real->id]['title']);
        self::assertSame('Sunrise', $cards[$inline->id]['title']);
        self::assertSame(__('ui.media_display.untitled_clip'), $cards[$empty->id]['title']);
        $this->get(route('admin.user-songs.show', $job))->assertOk()->assertSeeText('First real line');
        self::assertSame($lyrics, $job->clip->fresh()->lyrics_input);
        self::assertSame('[Verse 1]', $inline->clip->fresh()->title);
    }

    private function job(
        User $owner,
        string $lyrics,
        string $status = 'done',
        string $visibility = 'public',
        string $type = GenerateSongJob::class,
        string $language = 'en',
    ): GenerationJob {
        $clip = Clip::create([
            'user_id' => $owner->id, 'title' => '[Verse 1]', 'slug' => Str::uuid()->toString(),
            'lyrics_input' => $lyrics, 'language' => $language, 'visibility' => $visibility,
            'status' => 'ready', 'moderation_status' => 'active',
        ]);
        $job = GenerationJob::create([
            'user_id' => $owner->id, 'clip_id' => $clip->id, 'job_class' => $type,
            'status' => $status, 'request_metadata' => ['language' => $language, 'requested_duration' => 30],
        ]);
        foreach (['cover_image', $type === GenerateBedMusicJob::class ? 'bed_audio' : 'song_audio'] as $mediaType) {
            $disk = config($visibility === 'public' ? 'media.public_disk' : 'media.private_disk');
            $key = $job->id.'/'.$mediaType;
            Storage::disk($disk)->put($key, 'synthetic preview bytes');
            $clip->mediaAssets()->create([
                'user_id' => $owner->id, 'generation_job_id' => $job->id, 'type' => $mediaType,
                'storage_disk' => $disk, 'storage_key' => $key, 'is_primary' => true, 'is_temp' => false,
                'lifecycle_status' => 'ready', 'duration_seconds' => 30,
            ]);
        }

        return $job;
    }
}
