<?php

namespace Tests\Feature\Media;

use App\Models\Clip;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\MediaExceptionRepairService;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class MediaExceptionRepairTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rebuildIsolatedMediaSchema();
        $this->useIsolatedMediaDisks();
    }

    public function test_shared_key_dry_run_writes_nothing(): void
    {
        [$asset, $other] = $this->sharedAssets();
        $this->artisan('media:repair-exception', [
            '--action' => 'separate-shared-key', '--asset-id' => $asset->id, '--target-key' => 'covers/separated.png',
        ])->expectsOutputToContain('mode=DRY-RUN')->expectsOutputToContain('result=safe_separate_shared_key')->assertSuccessful();

        $this->assertSame($other->storage_key, $asset->fresh()->storage_key);
        Storage::disk('media_private')->assertMissing('covers/separated.png');
    }

    public function test_separate_key_copy_preserves_shared_source_and_repairs_target(): void
    {
        [$asset, $other] = $this->sharedAssets();
        $this->artisan('media:repair-exception', [
            '--action' => 'separate-shared-key', '--asset-id' => $asset->id, '--target-key' => 'covers/separated.png', '--apply' => true,
        ])->expectsOutputToContain('result=separated_shared_key')->assertSuccessful();

        $this->assertSame('media_private', $asset->fresh()->storage_disk);
        $this->assertSame('covers/separated.png', $asset->fresh()->storage_key);
        $this->assertSame('public', $other->fresh()->storage_disk);
        Storage::disk('public')->assertExists('covers/shared.png');
        Storage::disk('media_private')->assertExists('covers/separated.png');
        $this->assertSame(
            hash_file('sha256', Storage::disk('public')->path('covers/shared.png')),
            hash_file('sha256', Storage::disk('media_private')->path('covers/separated.png')),
        );
    }

    public function test_separate_key_second_apply_is_idempotent(): void
    {
        [$asset] = $this->sharedAssets();
        $service = app(MediaExceptionRepairService::class);
        $this->assertSame('separated_shared_key', $service->separateSharedKey($asset, 'covers/separated.png', true));
        $this->assertSame('already_repaired', $service->separateSharedKey($asset->fresh(), 'covers/separated.png', true));
        $this->assertCount(1, Storage::disk('media_private')->allFiles('covers'));
    }

    public function test_nonshared_or_invalid_target_is_refused(): void
    {
        $asset = $this->asset('private', 'public', 'covers/single.png', 'single-content');
        $this->artisan('media:repair-exception', [
            '--action' => 'separate-shared-key', '--asset-id' => $asset->id, '--target-key' => 'covers/new.png', '--apply' => true,
        ])->expectsOutputToContain('result=refused')->expectsOutputToContain('reason=source_is_not_shared')->assertFailed();
        Storage::disk('public')->assertExists('covers/single.png');
    }

    public function test_missing_file_with_proven_alternate_is_dry_run_safe(): void
    {
        [$missing, $source] = $this->recoverableMissing();
        $this->artisan('media:repair-exception', [
            '--action' => 'restore-from-asset', '--asset-id' => $missing->id, '--source-asset-id' => $source->id,
        ])->expectsOutputToContain('result=safe_restore_from_asset')->assertSuccessful();
        Storage::disk('media_private')->assertMissing($missing->storage_key);
    }

    public function test_missing_file_is_restored_from_checksum_proven_alternate(): void
    {
        [$missing, $source] = $this->recoverableMissing();
        $this->artisan('media:repair-exception', [
            '--action' => 'restore-from-asset', '--asset-id' => $missing->id, '--source-asset-id' => $source->id, '--apply' => true,
        ])->expectsOutputToContain('result=restored_from_asset')->assertSuccessful();
        Storage::disk('media_private')->assertExists($missing->storage_key);
        $this->assertSame('media_private', $missing->fresh()->storage_disk);
    }

    public function test_unrecoverable_missing_file_is_refused(): void
    {
        [$missing, $source] = $this->recoverableMissing();
        $missing->update(['checksum_sha256' => null]);
        $this->artisan('media:repair-exception', [
            '--action' => 'restore-from-asset', '--asset-id' => $missing->id, '--source-asset-id' => $source->id, '--apply' => true,
        ])->expectsOutputToContain('reason=alternate_identity_unproven')->assertFailed();
        Storage::disk('media_private')->assertMissing($missing->storage_key);
    }

    public function test_metadata_only_mismatch_dry_run_writes_nothing(): void
    {
        $asset = $this->asset('private', 'media_private', 'covers/stale.png', 'verified-cover');
        $asset->update(['file_size_bytes' => 1, 'checksum_sha256' => null]);
        $this->artisan('media:repair-exception', ['--action' => 'refresh-metadata', '--asset-id' => $asset->id])
            ->expectsOutputToContain('result=safe_metadata_refresh')->assertSuccessful();
        $this->assertSame(1, $asset->fresh()->file_size_bytes);
        $this->assertNull($asset->fresh()->checksum_sha256);
    }

    public function test_metadata_only_mismatch_is_corrected_and_idempotent(): void
    {
        $asset = $this->asset('private', 'media_private', 'covers/stale.png', 'verified-cover');
        $asset->update(['file_size_bytes' => 1, 'checksum_sha256' => null]);
        $service = app(MediaExceptionRepairService::class);
        $this->assertSame('metadata_refreshed', $service->refreshMetadata($asset, true));
        $this->assertSame(strlen('verified-cover'), $asset->fresh()->file_size_bytes);
        $this->assertNotNull($asset->fresh()->checksum_sha256);
        $this->assertSame('already_correct', $service->refreshMetadata($asset->fresh(), true));
    }

    public function test_real_content_mismatch_is_refused(): void
    {
        $asset = $this->asset('private', 'media_private', 'covers/wrong.png', 'wrong-content');
        $asset->update(['checksum_sha256' => hash('sha256', 'expected-content')]);
        $this->artisan('media:repair-exception', ['--action' => 'refresh-metadata', '--asset-id' => $asset->id, '--apply' => true])
            ->expectsOutputToContain('reason=content_mismatch_refused')->assertFailed();
        $this->assertSame(hash('sha256', 'expected-content'), $asset->fresh()->checksum_sha256);
    }

    public function test_orphan_matching_missing_asset_is_recoverable(): void
    {
        $asset = $this->asset('private', 'media_private', 'audio/missing.mp3', 'same-content');
        Storage::disk('media_private')->delete($asset->storage_key);
        Storage::disk('public')->put('audio/orphan.mp3', 'same-content');
        $this->assertSame('recoverable_missing_asset', app(MediaExceptionRepairService::class)->classifyOrphan('public', 'audio/orphan.mp3'));
    }

    public function test_old_temp_orphan_is_safe_cleanup_classification(): void
    {
        Storage::disk('media_temp')->put('uploads/stale.bin', 'stale');
        touch(Storage::disk('media_temp')->path('uploads/stale.bin'), now()->subDays(4)->timestamp);
        $this->assertSame('temp_stale', app(MediaExceptionRepairService::class)->classifyOrphan('media_temp', 'uploads/stale.bin'));
        Storage::disk('media_temp')->assertExists('uploads/stale.bin');
    }

    public function test_unknown_managed_orphan_is_preserved(): void
    {
        Storage::disk('public')->put('reels/unknown.mp4', 'unknown');
        $this->assertSame('unknown_preserve', app(MediaExceptionRepairService::class)->classifyOrphan('public', 'reels/unknown.mp4'));
        Storage::disk('public')->assertExists('reels/unknown.mp4');
    }

    private function sharedAssets(): array
    {
        $first = $this->asset('private', 'public', 'covers/shared.png', 'shared-cover');
        $other = MediaAsset::create(array_merge($first->only([
            'clip_id', 'user_id', 'type', 'storage_disk', 'storage_key', 'mime_type', 'file_size_bytes', 'checksum_sha256', 'lifecycle_status',
        ]), ['is_primary' => false, 'is_temp' => false]));

        return [$first, $other];
    }

    private function recoverableMissing(): array
    {
        $missing = $this->asset('private', 'media_private', 'audio/missing.mp3', 'identical-audio');
        Storage::disk('media_private')->delete($missing->storage_key);
        $source = $this->asset('private', 'media_private', 'audio/alternate.mp3', 'identical-audio');

        return [$missing, $source];
    }

    private function asset(string $visibility, string $disk, string $key, string $content): MediaAsset
    {
        $user = User::factory()->create();
        $clip = Clip::create([
            'user_id' => $user->id, 'title' => 'Synthetic exception clip', 'status' => 'ready',
            'visibility' => $visibility, 'slug' => 'exception-'.str_replace(['/', '.'], '-', $key).'-'.str()->random(6), 'allow_download' => true,
        ]);
        Storage::disk($disk)->put($key, $content);

        return MediaAsset::create([
            'clip_id' => $clip->id, 'user_id' => $user->id, 'type' => str_starts_with($key, 'covers/') ? 'cover_image' : 'song_audio',
            'storage_disk' => $disk, 'storage_key' => $key, 'mime_type' => str_starts_with($key, 'covers/') ? 'image/png' : 'audio/mpeg',
            'file_size_bytes' => strlen($content), 'checksum_sha256' => hash('sha256', $content),
            'is_primary' => true, 'is_temp' => false, 'lifecycle_status' => 'ready',
        ]);
    }
}
