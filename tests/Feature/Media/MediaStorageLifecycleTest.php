<?php

namespace Tests\Feature\Media;

use App\Models\Clip;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\MediaStorageService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class MediaStorageLifecycleTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rebuildIsolatedMediaSchema();
        $this->useIsolatedMediaDisks();
    }

    public function test_public_to_private_transition_is_verified_and_idempotent(): void
    {
        [$clip, $asset] = $this->asset('public', 'public', 'audio/toggle.mp3');
        $service = app(MediaStorageService::class);

        $service->transitionVisibility($clip, 'private');
        $asset->refresh();
        $this->assertSame('private', $clip->fresh()->visibility);
        $this->assertSame('media_private', $asset->storage_disk);
        Storage::disk('media_private')->assertExists($asset->storage_key);
        Storage::disk('public')->assertMissing($asset->storage_key);
        $this->assertNotNull($asset->checksum_sha256);

        $service->transitionVisibility($clip->fresh(), 'private');
        $this->assertCount(1, Storage::disk('media_private')->allFiles('audio'));
    }

    public function test_lifecycle_migration_adds_required_source_of_truth_fields(): void
    {
        Schema::drop('media_assets');
        Schema::create('media_assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->bigInteger('file_size_bytes')->default(0);
            $table->boolean('is_temp')->default(false);
        });

        $migration = require database_path('migrations/2026_08_23_000000_harden_media_asset_lifecycle.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumns('media_assets', [
            'lifecycle_status', 'checksum_sha256', 'deletion_error',
        ]));
    }

    public function test_private_to_public_transition_restores_public_physical_storage(): void
    {
        [$clip, $asset] = $this->asset('private', 'media_private', 'covers/toggle.png', 'cover_image');
        $asset->update(['cdn_url' => '/storage/'.$asset->storage_key]);

        app(MediaStorageService::class)->transitionVisibility($clip, 'public');

        $this->assertSame('public', $asset->fresh()->storage_disk);
        Storage::disk('public')->assertExists($asset->storage_key);
        Storage::disk('media_private')->assertMissing($asset->storage_key);
    }

    public function test_missing_source_preserves_original_database_state(): void
    {
        [$clip, $asset] = $this->asset('public', 'public', 'audio/missing.mp3');
        Storage::disk('public')->delete($asset->storage_key);

        try {
            app(MediaStorageService::class)->transitionVisibility($clip, 'private');
            $this->fail('Expected missing source exception.');
        } catch (RuntimeException) {
            $this->assertSame('public', $clip->fresh()->visibility);
            $this->assertSame('public', $asset->fresh()->storage_disk);
        }
    }

    public function test_destination_conflict_preserves_source_and_database_state(): void
    {
        [$clip, $asset] = $this->asset('public', 'public', 'audio/conflict.mp3');
        Storage::disk('media_private')->put($asset->storage_key, 'different-content');

        $this->expectException(RuntimeException::class);
        try {
            app(MediaStorageService::class)->transitionVisibility($clip, 'private');
        } finally {
            Storage::disk('public')->assertExists($asset->storage_key);
            $this->assertSame('public', $asset->fresh()->storage_disk);
        }
    }

    public function test_reconcile_dry_run_writes_nothing_then_apply_and_second_apply_are_safe(): void
    {
        [$clip, $asset] = $this->asset('private', 'public', 'audio/reconcile.mp3');

        $this->artisan('media:reconcile-storage', ['--id' => [$asset->id]])
            ->expectsOutputToContain('mode=DRY-RUN')->expectsOutputToContain('needs_public_to_private_move=1')->assertSuccessful();
        $this->assertSame('public', $asset->fresh()->storage_disk);
        Storage::disk('public')->assertExists($asset->storage_key);

        $this->artisan('media:reconcile-storage', ['--apply' => true, '--id' => [$asset->id]])
            ->expectsOutputToContain('mode=APPLY')->assertSuccessful();
        $this->assertSame('media_private', $asset->fresh()->storage_disk);
        Storage::disk('public')->assertMissing($asset->storage_key);

        $this->artisan('media:reconcile-storage', ['--apply' => true, '--id' => [$asset->id]])
            ->expectsOutputToContain('already_correct=1')->assertSuccessful();
    }

    public function test_clip_asset_deletion_removes_only_owned_file_and_row(): void
    {
        [$clip, $asset] = $this->asset('private', 'media_private', 'audio/delete.mp3');
        Storage::disk('media_private')->put('audio/unrelated.mp3', 'keep');

        $this->assertTrue(app(MediaStorageService::class)->deleteClipAssets($clip));
        $this->assertDatabaseMissing('media_assets', ['id' => $asset->id]);
        Storage::disk('media_private')->assertMissing($asset->storage_key);
        Storage::disk('media_private')->assertExists('audio/unrelated.mp3');
    }

    public function test_deleting_one_shared_reference_preserves_file_for_other_asset(): void
    {
        [$clip, $asset] = $this->asset('private', 'media_private', 'audio/shared.mp3');
        $otherUser = User::factory()->create();
        $otherClip = Clip::create([
            'user_id' => $otherUser->id, 'title' => 'Other synthetic clip', 'status' => 'ready',
            'visibility' => 'private', 'slug' => 'other-shared', 'allow_download' => true,
        ]);
        MediaAsset::create([
            'clip_id' => $otherClip->id, 'user_id' => $otherUser->id, 'type' => 'song_audio',
            'storage_disk' => 'media_private', 'storage_key' => $asset->storage_key,
            'file_size_bytes' => 23, 'is_primary' => true, 'is_temp' => false, 'lifecycle_status' => 'ready',
        ]);

        $this->assertTrue(app(MediaStorageService::class)->deleteAsset($asset));
        Storage::disk('media_private')->assertExists('audio/shared.mp3');
        $this->assertDatabaseHas('media_assets', ['clip_id' => $otherClip->id, 'storage_key' => 'audio/shared.mp3']);
    }

    private function asset(string $visibility, string $disk, string $key, string $type = 'song_audio'): array
    {
        $user = User::factory()->create();
        $clip = Clip::create([
            'user_id' => $user->id, 'title' => 'Synthetic lifecycle clip', 'status' => 'ready',
            'visibility' => $visibility, 'slug' => 'synthetic-'.str_replace(['/', '.'], '-', $key), 'allow_download' => true,
        ]);
        Storage::disk($disk)->put($key, 'synthetic-media-content');
        $asset = MediaAsset::create([
            'clip_id' => $clip->id, 'user_id' => $user->id, 'type' => $type,
            'storage_disk' => $disk, 'storage_key' => $key, 'mime_type' => 'audio/mpeg',
            'file_size_bytes' => 23, 'is_primary' => true, 'is_temp' => false, 'lifecycle_status' => 'ready',
        ]);

        return [$clip, $asset];
    }
}
