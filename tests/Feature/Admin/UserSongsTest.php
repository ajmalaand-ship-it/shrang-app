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
        config(['app.key' => 'base64:'.base64_encode(str_repeat('u', 32)), 'analytics.posthog_token' => null]);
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
        $this->get('/admin/user-songs/reports')->assertNotFound();
        $this->get('/admin/user-songs')->assertOk()->assertSeeText('User songs')
            ->assertSeeInOrder(['Public newer failure', 'Public older line'])
            ->assertSeeText('The request was refused.')->assertSeeText('Failed')
            ->assertDontSee('provider_rejected')
            ->assertDontSee($team->id)->assertDontSee($sandbox->id)
            ->assertDontSeeText('Do not show this second line')
            ->assertSee($sensitive->id)->assertSeeText('Unlisted private lyrics')->assertSee($preview)
            ->assertDontSee($failedMedia->delivery_url)
            ->assertDontSeeText('Reported (')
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

    private function job(
        User $owner,
        string $lyrics,
        string $status = 'done',
        string $visibility = 'public',
        string $type = GenerateSongJob::class,
        string $language = 'en',
    ): GenerationJob {
        $clip = Clip::create([
            'user_id' => $owner->id, 'title' => 'Synthetic job title', 'slug' => Str::uuid()->toString(),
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
