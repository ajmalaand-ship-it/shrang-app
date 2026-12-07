<?php

namespace Tests\Feature\Media;

use App\Models\Clip;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\PublicMediaExposureScanner;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

/**
 * media:retire-public --superseded: old versions that predate the 2026-08-23 lifecycle migration are
 * still 'ready' but are not primary. They are retired and moved off the public disk, reversibly.
 */
class SupersededRetireTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private string $manifest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rebuildIsolatedMediaSchema();
        $this->useIsolatedMediaDisks();
        Storage::disk('media_temp')->put('manifest.json', '');
        $this->manifest = Storage::disk('media_temp')->path('manifest.json');
    }

    public function test_dry_run_is_the_default_reports_per_clip_and_changes_nothing(): void
    {
        [$clip, $primary, $old] = $this->clipWithOldVersion('covers/new.png', 'covers/old.png');

        $this->artisan('media:retire-public', ['--superseded' => true])
            ->expectsOutputToContain('mode=DRY-RUN')
            ->expectsOutputToContain('superseded_candidates=1')
            ->expectsOutputToContain('superseded_would_retire_and_move=1')
            ->expectsOutputToContain('superseded clip='.substr($clip->id, 0, 8).' type=cover_image row='.substr($old->id, 0, 8).' would_retire_and_move')
            ->assertSuccessful();

        $this->assertSame('ready', $old->fresh()->lifecycle_status);
        $this->assertSame('public', $old->fresh()->storage_disk);
        Storage::disk('public')->assertExists('covers/old.png');
        $this->assertSame('ready', $primary->fresh()->lifecycle_status);
    }

    public function test_without_the_flag_old_ready_versions_are_not_touched(): void
    {
        [, , $old] = $this->clipWithOldVersion('covers/new2.png', 'covers/old2.png');

        $this->artisan('media:retire-public', ['--apply' => true, '--manifest' => $this->manifest])->assertSuccessful();

        $this->assertSame('ready', $old->fresh()->lifecycle_status);
        Storage::disk('public')->assertExists('covers/old2.png');
    }

    public function test_apply_retires_and_moves_the_file_and_writes_a_reversible_manifest(): void
    {
        [, $primary, $old] = $this->clipWithOldVersion('reels/new.mp4', 'reels/old.mp4', 'reel_video');

        $this->artisan('media:retire-public', ['--superseded' => true, '--apply' => true, '--manifest' => $this->manifest])
            ->expectsOutputToContain('superseded_retired_and_moved=1')->assertSuccessful();

        $old->refresh();
        $this->assertSame('retired', $old->lifecycle_status);
        $this->assertSame('media_private', $old->storage_disk);
        $this->assertFalse($old->is_primary);
        Storage::disk('public')->assertMissing('reels/old.mp4');
        Storage::disk('media_private')->assertExists('reels/old.mp4');
        $this->assertSame('public', $primary->fresh()->storage_disk);
        Storage::disk('public')->assertExists('reels/new.mp4');
        $entry = json_decode(file_get_contents($this->manifest), true)[0];
        $this->assertSame($old->id, $entry['asset_id']);
        $this->assertSame('ready', $entry['previous_lifecycle']);
        $this->assertTrue($entry['file_moved']);
        $this->assertSame([], app(PublicMediaExposureScanner::class)->scan(time() + 7200));
    }

    public function test_a_file_shared_with_the_live_primary_stays_and_only_the_row_is_retired(): void
    {
        [, $primary, $old] = $this->clipWithOldVersion('covers/same.png', 'covers/same.png');

        $this->artisan('media:retire-public', ['--superseded' => true, '--apply' => true, '--manifest' => $this->manifest])
            ->expectsOutputToContain('superseded_retired_file_kept_shared=1')->assertSuccessful();

        $this->assertSame('retired', $old->fresh()->lifecycle_status);
        $this->assertSame('public', $old->fresh()->storage_disk);
        $this->assertSame('ready', $primary->fresh()->lifecycle_status);
        $this->assertTrue($primary->fresh()->is_primary);
        Storage::disk('public')->assertExists('covers/same.png');
        $this->assertFalse(json_decode(file_get_contents($this->manifest), true)[0]['file_moved']);
    }

    public function test_a_clips_only_version_is_never_selected(): void
    {
        $user = User::factory()->create();
        $clip = $this->clip($user);
        // not primary but nothing supersedes it (no ready primary of that type) -> must stay
        $lonely = $this->asset($clip, 'audio/lonely.mp3', 'song_audio', 'ready', false);
        // primary of one type does not supersede a different type
        $this->asset($clip, 'covers/c.png', 'cover_image', 'ready', true);

        $this->artisan('media:retire-public', ['--superseded' => true, '--apply' => true, '--manifest' => $this->manifest])
            ->expectsOutputToContain('superseded_candidates=0')->assertSuccessful();

        $this->assertSame('ready', $lonely->fresh()->lifecycle_status);
        Storage::disk('public')->assertExists('audio/lonely.mp3');
    }

    public function test_apply_is_idempotent(): void
    {
        [, , $old] = $this->clipWithOldVersion('reels/n3.mp4', 'reels/o3.mp4', 'reel_video');
        $options = ['--superseded' => true, '--apply' => true, '--manifest' => $this->manifest];
        $this->artisan('media:retire-public', $options)->assertSuccessful();

        $this->artisan('media:retire-public', $options)->expectsOutputToContain('superseded_candidates=0')->assertSuccessful();

        $this->assertSame('media_private', $old->fresh()->storage_disk);
        Storage::disk('media_private')->assertExists('reels/o3.mp4');
    }

    public function test_a_failed_move_leaves_the_row_ready_and_the_file_in_place(): void
    {
        [, , $old] = $this->clipWithOldVersion('reels/n4.mp4', 'reels/o4.mp4', 'reel_video');
        Storage::disk('media_private')->put('reels/o4.mp4', 'a different file already there');

        $this->artisan('media:retire-public', ['--superseded' => true, '--apply' => true, '--manifest' => $this->manifest])
            ->expectsOutputToContain('superseded_failed=1')->assertFailed();

        $this->assertSame('ready', $old->fresh()->lifecycle_status);
        $this->assertSame('public', $old->fresh()->storage_disk);
        Storage::disk('public')->assertExists('reels/o4.mp4');
    }

    public function test_reverse_undoes_the_manifest_including_the_shared_file_row(): void
    {
        [, , $moved] = $this->clipWithOldVersion('reels/n5.mp4', 'reels/o5.mp4', 'reel_video');
        [, , $shared] = $this->clipWithOldVersion('covers/s5.png', 'covers/s5.png');
        $this->artisan('media:retire-public', ['--superseded' => true, '--apply' => true, '--manifest' => $this->manifest])->assertSuccessful();

        $this->artisan('media:retire-public', ['--reverse' => $this->manifest])
            ->expectsOutputToContain('mode=REVERSE-DRY-RUN')->expectsOutputToContain('would_restore=2')->assertSuccessful();
        $this->assertSame('retired', $moved->fresh()->lifecycle_status, 'reverse dry-run changes nothing');

        $this->artisan('media:retire-public', ['--reverse' => $this->manifest, '--apply' => true])
            ->expectsOutputToContain('restored=2')->assertSuccessful();

        $this->assertSame('ready', $moved->fresh()->lifecycle_status);
        $this->assertSame('public', $moved->fresh()->storage_disk);
        Storage::disk('public')->assertExists('reels/o5.mp4');
        Storage::disk('media_private')->assertMissing('reels/o5.mp4');
        $this->assertSame('ready', $shared->fresh()->lifecycle_status);
        $this->artisan('media:retire-public', ['--reverse' => $this->manifest, '--apply' => true])
            ->expectsOutputToContain('already_restored=2')->assertSuccessful();
    }

    public function test_a_retired_old_version_is_no_longer_served(): void
    {
        [$clip, , $old] = $this->clipWithOldVersion('covers/n6.png', 'covers/o6.png');
        $this->placeOnDiscover($clip);
        $this->get('/storage/covers/o6.png')->assertNotFound();
        $this->actingAs($clip->user)->get('/storage/covers/o6.png')->assertOk();

        $this->artisan('media:retire-public', ['--superseded' => true, '--apply' => true, '--manifest' => $this->manifest])->assertSuccessful();

        $this->get('/storage/covers/o6.png')->assertNotFound();
        $this->get('/storage/covers/n6.png')->assertOk();
    }

    private function clip(User $user): Clip
    {
        return Clip::create([
            'user_id' => $user->id, 'title' => 'Synthetic superseded clip', 'status' => 'ready', 'visibility' => 'public',
            'moderation_status' => 'active', 'slug' => 'synthetic-'.bin2hex(random_bytes(6)), 'allow_download' => true,
        ]);
    }

    /** @return array{0: Clip, 1: MediaAsset, 2: MediaAsset} clip, live primary, old ready non-primary */
    private function clipWithOldVersion(string $primaryKey, string $oldKey, string $type = 'cover_image'): array
    {
        $clip = $this->clip(User::factory()->create());
        $old = $this->asset($clip, $oldKey, $type, 'ready', false);
        $primary = $this->asset($clip, $primaryKey, $type, 'ready', true);

        return [$clip, $primary, $old];
    }

    private function asset(Clip $clip, string $key, string $type, string $lifecycle, bool $primary): MediaAsset
    {
        if (! Storage::disk('public')->exists($key)) {
            Storage::disk('public')->put($key, 'synthetic-media-content-'.$key);
        }
        touch(Storage::disk('public')->path($key), time() - 7200);

        return MediaAsset::create([
            'clip_id' => $clip->id, 'user_id' => $clip->user_id, 'type' => $type, 'storage_disk' => 'public', 'storage_key' => $key,
            'mime_type' => str_ends_with($key, '.mp4') ? 'video/mp4' : (str_ends_with($key, '.png') ? 'image/png' : 'audio/mpeg'),
            'file_size_bytes' => 10, 'is_primary' => $primary, 'is_temp' => false, 'lifecycle_status' => $lifecycle,
        ]);
    }
}
