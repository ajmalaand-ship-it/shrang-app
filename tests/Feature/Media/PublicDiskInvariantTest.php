<?php

namespace Tests\Feature\Media;

use App\Models\Clip;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\MediaStorageService;
use App\Services\OwnerMediaExposureSignal;
use App\Services\PublicMediaExposureScanner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

/**
 * FPM-POOL-01 Plan B: Apache will serve the public disk directly, so that disk may hold only
 * files Laravel would serve to a stranger (public, ready, moderation-active clip; ready asset).
 */
class PublicDiskInvariantTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rebuildIsolatedMediaSchema();
        $this->useIsolatedMediaDisks();
    }

    // T1 — one rule for the disk

    public function test_disk_rule_is_public_only_for_public_and_active_clips(): void
    {
        $storage = app(MediaStorageService::class);

        $this->assertSame('public', $storage->diskFor('public', 'active'));
        $this->assertSame('media_private', $storage->diskFor('public', 'hidden'));
        $this->assertSame('media_private', $storage->diskFor('private', 'active'));
        $this->assertSame('media_private', $storage->diskFor('public', null), 'unknown moderation state fails closed');
        $this->assertSame('media_private', $storage->diskFor(null, 'active'));
    }

    public function test_disk_for_clip_reads_moderation_from_the_database_when_the_model_lacks_it(): void
    {
        $storage = app(MediaStorageService::class);
        [$clip] = $this->clipWithAsset('public', 'active', 'public', 'audio/a.mp3');
        $hidden = $this->clipWithAsset('public', 'hidden', 'media_private', 'audio/b.mp3')[0];

        $partialActive = Clip::query()->select(['id', 'visibility'])->findOrFail($clip->id);
        $partialHidden = Clip::query()->select(['id', 'visibility'])->findOrFail($hidden->id);

        $this->assertSame('public', $storage->diskForClip($partialActive));
        $this->assertSame('media_private', $storage->diskForClip($partialHidden));
    }

    public function test_no_code_still_chooses_a_disk_from_visibility_alone(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $this->assertStringNotContainsString('diskForVisibility', file_get_contents($file->getPathname()), $file->getPathname());
            }
        }
    }

    // T3 — a state change never revives a retired version or puts it on the public disk

    public function test_going_public_keeps_retired_versions_private_and_retired(): void
    {
        [$clip, $live] = $this->clipWithAsset('private', 'active', 'media_private', 'covers/live.png', 'cover_image');
        $old = $this->addAsset($clip, 'media_private', 'covers/old.png', 'cover_image', 'retired', false);
        $live->update(['cdn_url' => '/storage/'.$live->storage_key]);

        app(MediaStorageService::class)->transitionVisibility($clip->fresh(), 'public');

        $this->assertSame('public', $live->fresh()->storage_disk);
        $this->assertSame('media_private', $old->fresh()->storage_disk);
        $this->assertSame('retired', $old->fresh()->lifecycle_status);
        Storage::disk('public')->assertMissing('covers/old.png');
        Storage::disk('media_private')->assertExists('covers/old.png');
    }

    public function test_going_public_while_hidden_by_moderation_keeps_files_private(): void
    {
        [$clip, $asset] = $this->clipWithAsset('private', 'hidden', 'media_private', 'audio/h.mp3');

        app(MediaStorageService::class)->transitionVisibility($clip->fresh(), 'public');

        $this->assertSame('public', $clip->fresh()->visibility);
        $this->assertSame('media_private', $asset->fresh()->storage_disk);
        Storage::disk('public')->assertMissing('audio/h.mp3');
    }

    // T5 — retiring a version takes its file off the public disk (D2: moved, never deleted)

    public function test_retiring_moves_the_old_file_to_the_private_disk_and_keeps_the_new_one(): void
    {
        [$clip, $old] = $this->clipWithAsset('public', 'active', 'public', 'audio/old.mp3');
        Storage::disk('public')->put('audio/new.mp3', 'new-content');

        app(MediaStorageService::class)->retireClipAssets($clip->id, ['song_audio'], 'audio/new.mp3');

        $old->refresh();
        $this->assertSame('retired', $old->lifecycle_status);
        $this->assertFalse($old->is_primary);
        $this->assertSame('media_private', $old->storage_disk);
        Storage::disk('public')->assertMissing('audio/old.mp3');
        Storage::disk('media_private')->assertExists('audio/old.mp3');
        $this->assertSame('synthetic-media-content', Storage::disk('media_private')->get('audio/old.mp3'));
        Storage::disk('public')->assertExists('audio/new.mp3');
    }

    public function test_a_regenerated_cover_that_reuses_its_key_is_not_moved_away_from_the_live_row(): void
    {
        [$clip, $old] = $this->clipWithAsset('public', 'active', 'public', 'covers/same.png', 'cover_image');
        // The job overwrote covers/same.png, retires the old row, then creates the new row with the same key.
        app(MediaStorageService::class)->retireClipAssets($clip->id, ['cover_image'], 'covers/same.png');
        $new = $this->addAsset($clip, 'public', 'covers/same.png', 'cover_image', 'ready', true);

        $this->assertSame('retired', $old->fresh()->lifecycle_status);
        $this->assertSame('public', $old->fresh()->storage_disk);
        $this->assertSame('public', $new->fresh()->storage_disk);
        Storage::disk('public')->assertExists('covers/same.png');
        $this->assertSame([], app(PublicMediaExposureScanner::class)->scan(time() + 7200), 'the shared file is still the live cover');
    }

    public function test_retire_move_applies_after_commit_and_a_rollback_leaves_everything_as_it_was(): void
    {
        [$clip, $old] = $this->clipWithAsset('public', 'active', 'public', 'audio/rolled.mp3');

        try {
            DB::transaction(function () use ($clip): void {
                app(MediaStorageService::class)->retireClipAssets($clip->id, ['song_audio']);
                throw new \RuntimeException('forced rollback');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame('ready', $old->fresh()->lifecycle_status);
        $this->assertSame('public', $old->fresh()->storage_disk);
        Storage::disk('public')->assertExists('audio/rolled.mp3');
        Storage::disk('media_private')->assertMissing('audio/rolled.mp3');
    }

    public function test_a_failed_retire_move_never_fails_the_generation_and_stays_flagged(): void
    {
        [$clip, $old] = $this->clipWithAsset('public', 'active', 'public', 'audio/conflict.mp3');
        Storage::disk('media_private')->put('audio/conflict.mp3', 'a different file already there');
        Log::spy();

        app(MediaStorageService::class)->retireClipAssets($clip->id, ['song_audio']);

        $this->assertSame('retired', $old->fresh()->lifecycle_status);
        $this->assertSame('public', $old->fresh()->storage_disk);
        Storage::disk('public')->assertExists('audio/conflict.mp3');
        Log::shouldHaveReceived('error')->once();
        $found = app(PublicMediaExposureScanner::class)->scan(time() + 7200);
        $this->assertSame([['key' => 'audio/conflict.mp3', 'reason' => 'retired', 'bytes' => 23]], $found);
    }

    public function test_every_retire_point_uses_the_moving_service_call(): void
    {
        foreach (['app/Jobs/GenerateSongJob.php', 'app/Jobs/GenerateBedMusicJob.php', 'app/Jobs/GenerateCoverImageJob.php',
            'app/Jobs/GenerateReelJob.php', 'app/Services/UploadedMediaService.php'] as $path) {
            $source = file_get_contents(base_path($path));
            if ($path === 'app/Jobs/GenerateReelJob.php') {
                $this->assertStringContainsString('keepPreviousReels(', $source);
                $this->assertStringNotContainsString('retireClipAssets(', $source);
            } else {
                $this->assertStringContainsString('retireClipAssets(', $source, $path);
            }
            $this->assertStringNotContainsString("'lifecycle_status' => 'retired'", $source, $path.' still retires without moving the file');
        }
    }

    // T6 — reconcile and audit agree with the new rule

    public function test_audit_and_reconcile_treat_hidden_clips_and_retired_versions_as_correct_when_private(): void
    {
        [$hidden, $hiddenAsset] = $this->clipWithAsset('public', 'hidden', 'media_private', 'audio/hid.mp3');
        $retired = $this->addAsset($hidden, 'media_private', 'audio/ret.mp3', 'song_audio', 'retired', false);

        $this->artisan('media:audit')->expectsOutputToContain('privacy_storage_mismatch=0')->assertSuccessful();
        $storage = app(MediaStorageService::class);
        $this->assertSame('already_correct', $storage->reconcile($hiddenAsset->fresh()->load('clip'), true));
        $this->assertSame('already_correct', $storage->reconcile($retired->fresh()->load('clip'), true));
        $this->assertSame('retired', $retired->fresh()->lifecycle_status);
    }

    public function test_reconcile_apply_moves_a_hidden_clips_public_file_to_private_and_never_back(): void
    {
        [$clip, $asset] = $this->clipWithAsset('public', 'hidden', 'public', 'audio/leak.mp3');
        $storage = app(MediaStorageService::class);

        $this->assertSame('needs_public_to_private_move', $storage->reconcile($asset->load('clip'), false));
        $this->assertSame('needs_public_to_private_move', $storage->reconcile($asset->fresh()->load('clip'), true));

        $this->assertSame('media_private', $asset->fresh()->storage_disk);
        Storage::disk('public')->assertMissing('audio/leak.mp3');
        $this->assertSame('already_correct', $storage->reconcile($asset->fresh()->load('clip'), true));
    }

    // T7 — the audit finds every kind of file Apache must not serve

    public function test_scanner_reports_each_unservable_reason_and_ignores_servable_and_new_files(): void
    {
        $this->clipWithAsset('public', 'active', 'public', 'audio/served.mp3');
        [$private] = $this->clipWithAsset('private', 'active', 'public', 'audio/private-clip.mp3');
        [$hidden] = $this->clipWithAsset('public', 'hidden', 'public', 'covers/hidden.png', 'cover_image');
        [$draft] = $this->clipWithAsset('public', 'active', 'public', 'reels/draft.mp4', 'reel_video', 'draft');
        [$retiredClip] = $this->clipWithAsset('public', 'active', 'public', 'covers/live.png', 'cover_image');
        $this->addAsset($retiredClip, 'public', 'covers/retired.png', 'cover_image', 'retired', false);
        $this->addAsset($retiredClip, 'public', 'covers/failed-delete.png', 'cover_image', 'delete_failed', false);
        Storage::disk('public')->put('audio/orphan.mp3', 'x');
        Storage::disk('public')->put('uploaded-audio/not-served-folder.mp3', 'x'); // vhost never serves this folder
        Storage::disk('media_private')->put('audio/private-disk-only.mp3', 'x');

        $found = collect(app(PublicMediaExposureScanner::class)->scan(time() + 7200))->pluck('reason', 'key')->all();
        ksort($found);

        $this->assertSame([
            'audio/orphan.mp3' => 'orphan',
            'audio/private-clip.mp3' => 'private_clip',
            'covers/failed-delete.png' => 'delete_failed',
            'covers/hidden.png' => 'hidden',
            'covers/retired.png' => 'retired',
            'reels/draft.mp4' => 'clip_not_ready',
        ], $found);
    }

    public function test_scanner_skips_files_younger_than_thirty_minutes_and_is_clean_when_nothing_is_wrong(): void
    {
        Storage::disk('public')->put('audio/fresh-orphan.mp3', 'x');
        $scanner = app(PublicMediaExposureScanner::class);

        $this->assertSame([], $scanner->scan(), 'a file written seconds ago is a job in progress');
        $this->assertCount(1, $scanner->scan(time() + PublicMediaExposureScanner::MIN_AGE_SECONDS + 5));

        Storage::disk('public')->delete('audio/fresh-orphan.mp3');
        $this->assertSame([], $scanner->scan(time() + 7200));
    }

    public function test_media_audit_counts_and_lists_keys_only(): void
    {
        [$clip] = $this->clipWithAsset('private', 'active', 'public', 'audio/leaky.mp3');
        $this->age('public', 'audio/leaky.mp3');

        $this->artisan('media:audit', ['--list' => true])
            ->expectsOutputToContain('public_disk_not_servable=1')
            ->expectsOutputToContain('public_disk_not_servable: audio/leaky.mp3 reason=private_clip')
            ->doesntExpectOutputToContain('Synthetic')
            ->assertSuccessful();
    }

    // T8 — owner alert

    public function test_exposure_alert_is_silent_when_clean_and_names_keys_only_when_not(): void
    {
        $signal = app(OwnerMediaExposureSignal::class);
        $this->assertSame(['media_exposure' => []], $signal->collect());

        [$clip] = $this->clipWithAsset('private', 'active', 'public', 'audio/secret-title-clip.mp3');
        $this->age('public', 'audio/secret-title-clip.mp3');
        for ($i = 1; $i <= 7; $i++) {
            Storage::disk('public')->put("audio/orphan-$i.mp3", 'x');
            $this->age('public', "audio/orphan-$i.mp3");
        }

        $lines = $signal->collect()['media_exposure'];
        $text = implode("\n", $lines);

        $this->assertStringContainsString('8 files on the public media disk should not be public', $lines[0]);
        $this->assertStringContainsString('7 no database record', $lines[0]);
        $this->assertStringContainsString('1 a private clip', $lines[0]);
        $this->assertCount(2 + 5 + 1, $lines, 'summary, explanation, five keys, and a "more" line');
        $this->assertStringContainsString('and 3 more', $text);
        $this->assertStringNotContainsString('Synthetic', $text, 'no clip title is read or sent');
    }

    // T9 — one-time backfill

    public function test_retire_public_dry_run_changes_nothing_and_apply_is_idempotent(): void
    {
        [$clip, $live] = $this->clipWithAsset('public', 'active', 'public', 'covers/shared.png', 'cover_image');
        $sharedRetired = $this->addAsset($clip, 'public', 'covers/shared.png', 'cover_image', 'retired', false);
        $plain = $this->addAsset($clip, 'public', 'audio/plain-retired.mp3', 'song_audio', 'retired', false);
        $manifest = Storage::disk('media_temp')->path('manifest.json');
        Storage::disk('media_temp')->put('manifest.json', '');

        $this->artisan('media:retire-public')
            ->expectsOutputToContain('mode=DRY-RUN')
            ->expectsOutputToContain('would_move=1')
            ->expectsOutputToContain('kept_shared_with_live_file=1')
            ->assertSuccessful();
        $this->assertSame('public', $plain->fresh()->storage_disk);
        Storage::disk('public')->assertExists('audio/plain-retired.mp3');

        $this->artisan('media:retire-public', ['--apply' => true, '--manifest' => $manifest])
            ->expectsOutputToContain('moved=1')->assertSuccessful();
        $this->assertSame('media_private', $plain->fresh()->storage_disk);
        $this->assertSame('retired', $plain->fresh()->lifecycle_status);
        Storage::disk('public')->assertMissing('audio/plain-retired.mp3');
        Storage::disk('media_private')->assertExists('audio/plain-retired.mp3');
        $this->assertSame('public', $sharedRetired->fresh()->storage_disk);
        Storage::disk('public')->assertExists('covers/shared.png');
        $this->assertSame('audio/plain-retired.mp3', json_decode(file_get_contents($manifest), true)[0]['key']);

        $this->artisan('media:retire-public', ['--apply' => true, '--manifest' => $manifest])
            ->expectsOutputToContain('retired_on_public_disk=1')
            ->expectsOutputToContain('kept_shared_with_live_file=1')
            ->assertSuccessful();
        $this->assertSame('media_private', $plain->fresh()->storage_disk);
    }

    public function test_retire_public_rejects_dry_run_with_apply(): void
    {
        $this->artisan('media:retire-public', ['--apply' => true, '--dry-run' => true])->assertFailed();
    }

    private function age(string $disk, string $key): void
    {
        touch(Storage::disk($disk)->path($key), time() - 7200);
    }

    /** @return array{0: Clip, 1: MediaAsset} */
    private function clipWithAsset(string $visibility, string $moderation, string $disk, string $key, string $type = 'song_audio', string $status = 'ready'): array
    {
        $user = User::factory()->create();
        $clip = Clip::create([
            'user_id' => $user->id, 'title' => 'Synthetic exposure clip', 'status' => $status,
            'visibility' => $visibility, 'moderation_status' => $moderation,
            'slug' => 'synthetic-'.str_replace(['/', '.'], '-', $key), 'allow_download' => true,
        ]);

        return [$clip, $this->addAsset($clip, $disk, $key, $type, 'ready', true)];
    }

    private function addAsset(Clip $clip, string $disk, string $key, string $type, string $lifecycle, bool $primary): MediaAsset
    {
        if (! Storage::disk($disk)->exists($key)) {
            Storage::disk($disk)->put($key, 'synthetic-media-content');
        }
        $this->age($disk, $key);

        return MediaAsset::create([
            'clip_id' => $clip->id, 'user_id' => $clip->user_id, 'type' => $type,
            'storage_disk' => $disk, 'storage_key' => $key, 'mime_type' => 'audio/mpeg',
            'file_size_bytes' => 23, 'is_primary' => $primary, 'is_temp' => false, 'lifecycle_status' => $lifecycle,
        ]);
    }
}
