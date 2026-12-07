<?php

namespace Tests\Feature\Media;

use App\Models\Clip;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class MediaOperationsCommandTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rebuildIsolatedMediaSchema();
        $this->useIsolatedMediaDisks();
        config(['temporary.root' => dirname(Storage::disk('media_temp')->path('')).'/runtime-fixture']);
    }

    public function test_orphan_report_identifies_synthetic_mismatch_and_is_read_only(): void
    {
        [$clip, $asset] = $this->asset('private', 'public', 'audio/missing-row-file.mp3');
        Storage::disk('public')->delete($asset->storage_key);
        Storage::disk('public')->put('audio/orphan.mp3', 'orphan');
        $before = MediaAsset::query()->get()->toArray();

        $this->artisan('media:audit')
            ->expectsOutputToContain('mode=READ-ONLY')
            ->expectsOutputToContain('row_missing_file=1')
            ->expectsOutputToContain('file_without_row=1')
            ->expectsOutputToContain('privacy_storage_mismatch=1')
            ->assertSuccessful();

        $this->assertSame($before, MediaAsset::query()->get()->toArray());
        Storage::disk('public')->assertExists('audio/orphan.mp3');
    }

    public function test_temp_cleanup_defaults_to_dry_run_and_apply_avoids_ready_media(): void
    {
        Storage::disk('media_temp')->put('overlays/old.tmp', 'old');
        Storage::disk('media_temp')->put('overlays/ready.tmp', 'ready');
        touch(Storage::disk('media_temp')->path('overlays/old.tmp'), now()->subDays(4)->timestamp);
        touch(Storage::disk('media_temp')->path('overlays/ready.tmp'), now()->subDays(4)->timestamp);
        [$clip, $asset] = $this->asset('private', 'media_temp', 'overlays/ready.tmp');

        $this->artisan('media:cleanup-temp', ['--age-hours' => 48])
            ->expectsOutputToContain('mode=DRY-RUN')->expectsOutputToContain('eligible=1')->expectsOutputToContain('deleted=0')->assertSuccessful();
        Storage::disk('media_temp')->assertExists('overlays/old.tmp');

        if (posix_geteuid() === 0) {
            $this->artisan('media:cleanup-temp', ['--apply' => true, '--age-hours' => 48])
                ->expectsOutputToContain('deleted=1')->assertSuccessful();
            Storage::disk('media_temp')->assertMissing('overlays/old.tmp');
        } else {
            try {
                Artisan::call('media:cleanup-temp', ['--apply' => true, '--age-hours' => 48]);
                $this->fail('A non-root process must not delete temporary media');
            } catch (\RuntimeException $exception) {
                $this->assertSame('Temporary cleanup safety check failed; unsafe files retained.', $exception->getMessage());
            }
            Storage::disk('media_temp')->assertExists('overlays/old.tmp');
        }
        Storage::disk('media_temp')->assertExists('overlays/ready.tmp');
        $this->assertDatabaseHas('media_assets', ['id' => $asset->id]);
    }

    public function test_root_cleanup_plan_is_read_only_and_excludes_ready_media(): void
    {
        Storage::disk('media_temp')->put('overlays/stale.tmp', 'synthetic');
        touch(Storage::disk('media_temp')->path('overlays/stale.tmp'), time() - 7 * 3600);
        [$clip, $asset] = $this->asset('private', 'media_temp', 'overlays/ready.tmp');
        touch(Storage::disk('media_temp')->path('overlays/ready.tmp'), time() - 7 * 3600);
        $before = MediaAsset::query()->get()->toArray();
        Artisan::call('media:cleanup-temp', ['--plan' => true, '--age-hours' => 6]);
        $plan = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['overlays/stale.tmp'], $plan['keys']);
        $this->assertSame($before, MediaAsset::query()->get()->toArray());
        Storage::disk('media_temp')->assertExists('overlays/stale.tmp');
        Storage::disk('media_temp')->assertExists('overlays/ready.tmp');
    }

    private function asset(string $visibility, string $disk, string $key): array
    {
        $user = User::factory()->create();
        $clip = Clip::create([
            'user_id' => $user->id, 'title' => 'Synthetic operations clip', 'status' => 'ready',
            'visibility' => $visibility, 'slug' => 'ops-'.str_replace(['/', '.'], '-', $key), 'allow_download' => true,
        ]);
        if (! Storage::disk($disk)->exists($key)) {
            Storage::disk($disk)->put($key, 'synthetic');
        }
        $asset = MediaAsset::create([
            'clip_id' => $clip->id, 'user_id' => $user->id, 'type' => 'song_audio',
            'storage_disk' => $disk, 'storage_key' => $key, 'mime_type' => 'audio/mpeg',
            'file_size_bytes' => 9, 'is_primary' => true, 'is_temp' => false, 'lifecycle_status' => 'ready',
        ]);

        return [$clip, $asset];
    }
}
