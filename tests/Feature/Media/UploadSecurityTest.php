<?php

namespace Tests\Feature\Media;

use App\Models\Clip;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\MediaStorageService;
use App\Services\UploadedMediaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Support\BuildsIsolatedMediaSchema;
use Tests\TestCase;

class UploadSecurityTest extends TestCase
{
    use BuildsIsolatedMediaSchema;

    private array $fixturePaths = [];

    protected function tearDown(): void
    {
        foreach ($this->fixturePaths as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    private function upload(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'g1-safe-upload-');
        $this->fixturePaths[] = $path;
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function image(string $name, int $width, int $height): UploadedFile
    {
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        if ($ext === 'webp') {
            return $this->upload($name, file_get_contents(base_path('tests/Fixtures/Media/synthetic.webp')));
        }
        $codec = match ($ext) {
            'png' => 'png', 'webp' => 'libwebp', default => 'mjpeg'
        };
        $process = new Process(['/usr/bin/ffmpeg', '-v', 'error', '-f', 'lavfi', '-i',
            "color=c=black:s={$width}x{$height}", '-frames:v', '1', '-c:v', $codec, '-f', 'image2pipe', 'pipe:1']);
        $process->mustRun();

        return $this->upload($name, $process->getOutput());
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        Http::preventStrayRequests();
        Queue::fake();
        $this->rebuildIsolatedMediaSchema();
        foreach (['public', 'media_private', 'media_temp'] as $disk) {
            Storage::fake($disk);
        }
    }

    public static function dangerousNames(): array
    {
        $names = [];
        foreach (['php', 'phtml', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'php99', 'phar', 'cgi', 'pl', 'shtml', 'asp', 'jsp'] as $extension) {
            $names[$extension] = ['synthetic.'.$extension];
            $names[$extension.' double'] = ['synthetic.'.$extension.'.jpg'];
        }
        $names['upper case'] = ['synthetic.PHP6'];
        $names['media then script'] = ['synthetic.jpg.php6'];

        return $names;
    }

    #[DataProvider('dangerousNames')]
    public function test_cover_rejects_executable_and_double_extension_names(string $name): void
    {
        [$clip, $owner] = $this->clip();
        // Genuine harmless image bytes; never PHP/script payload content.
        $file = $this->upload($name, $this->image('safe.jpg', 16, 16)->getContent());
        $this->actingAs($owner)->post(route('studio.cover.upload', $clip), ['cover_file' => $file])
            ->assertSessionHasErrors('cover_file');
        $this->assertSame(0, MediaAsset::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_php6_regression(): void
    {
        $this->test_cover_rejects_executable_and_double_extension_names('synthetic.php6');
    }

    public static function images(): array
    {
        $rows = [];
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
            foreach (['public', 'private'] as $visibility) {
                $rows[$ext.' '.$visibility] = [$ext, $visibility];
            }
        }

        return $rows;
    }

    #[DataProvider('images')]
    public function test_valid_cover_uses_detected_safe_suffix_and_private_storage(string $ext, string $visibility): void
    {
        [$clip, $owner] = $this->clip($visibility);
        $this->actingAs($owner)->post(route('studio.cover.upload', $clip), [
            'cover_file' => $this->image('synthetic.'.$ext, 16, 16),
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');
        $asset = MediaAsset::sole();
        $disk = 'media_private';
        $this->assertSame($disk, $asset->storage_disk);
        $this->assertStringEndsWith('.'.($ext === 'jpeg' ? 'jpg' : $ext), $asset->storage_key);
        $this->assertStringNotContainsString('synthetic', $asset->storage_key);
        Storage::disk($disk)->assertExists($asset->storage_key);
        $this->assertSame($asset->storage_key, $clip->fresh()->cover_image_key);
        $this->assertTrue($asset->is_primary);
        Queue::assertNothingPushed();
    }

    public function test_safe_client_suffix_is_not_used_as_detected_media_type(): void
    {
        [$clip, $owner] = $this->clip();
        $image = $this->image('safe.png', 16, 16);
        $file = $this->upload('synthetic.jpg', $image->getContent());
        $this->actingAs($owner)->post(route('studio.cover.upload', $clip), ['cover_file' => $file])->assertSessionHas('success');
        $this->assertStringEndsWith('.png', MediaAsset::sole()->storage_key);
    }

    public static function videos(): array
    {
        return [['mp4', 'public'], ['mov', 'public'], ['webm', 'public'], ['mp4', 'private'], ['mov', 'private'], ['webm', 'private']];
    }

    #[DataProvider('videos')]
    public function test_valid_video_remains_supported(string $ext, string $visibility): void
    {
        [$clip, $owner] = $this->clip($visibility);
        $this->actingAs($owner)->post(route('studio.video.upload', $clip), ['video_file' => $this->video($ext)])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $asset = MediaAsset::sole();
        $this->assertStringEndsWith('.'.$ext, $asset->storage_key);
        $this->assertSame('media_private', $asset->storage_disk);
        $this->assertGreaterThan(0, $asset->width);
        $this->assertGreaterThan(0, $asset->duration_seconds);
        Queue::assertNothingPushed();
    }

    public function test_video_rejects_php6_and_dangerous_double_extension(): void
    {
        [$clip, $owner] = $this->clip();
        $content = $this->video('mp4')->getContent();
        foreach (['synthetic.php6', 'synthetic.php6.mp4', 'synthetic.mp4.php6'] as $name) {
            $this->actingAs($owner)->post(route('studio.video.upload', $clip), [
                'video_file' => $this->upload($name, $content),
            ])->assertSessionHasErrors('video_file');
        }
        $this->assertSame(0, MediaAsset::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_invalid_video_and_cover_never_enter_managed_storage(): void
    {
        [$clip, $owner] = $this->clip();
        foreach ([['studio.cover.upload', 'cover_file', 'jpg'], ['studio.video.upload', 'video_file', 'mp4']] as [$route, $field, $ext]) {
            $this->actingAs($owner)->post(route($route, $clip), [
                $field => $this->upload('synthetic.'.$ext, 'harmless invalid media'),
            ])->assertSessionHasErrors($field);
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(0, MediaAsset::count());
    }

    public function test_probe_exception_keeps_prior_video_and_creates_no_file(): void
    {
        [$clip, $owner] = $this->clip();
        $prior = $this->prior($clip, 'uploaded_video');
        $service = Mockery::mock(UploadedMediaService::class, [app(MediaStorageService::class)])->makePartial();
        $service->shouldReceive('videoMetadata')->once()->andThrow(new RuntimeException('Synthetic probe timeout'));
        $this->app->instance(UploadedMediaService::class, $service);
        $this->actingAs($owner)->post(route('studio.video.upload', $clip), ['video_file' => $this->video('mp4')])->assertSessionHas('error');
        $this->assertTrue($prior->fresh()->is_primary);
        $this->assertSame([$prior->storage_key], Storage::disk('public')->allFiles());
    }

    public function test_invalid_video_structure_preserves_prior_media(): void
    {
        [$clip, $owner] = $this->clip();
        $prior = $this->prior($clip, 'uploaded_video');
        $service = Mockery::mock(UploadedMediaService::class, [app(MediaStorageService::class)])->makePartial();
        $service->shouldReceive('videoMetadata')->once()->andReturn(['width' => 0, 'height' => 0, 'duration_seconds' => 0]);
        $this->app->instance(UploadedMediaService::class, $service);
        $this->actingAs($owner)->post(route('studio.video.upload', $clip), ['video_file' => $this->video('mp4')])
            ->assertSessionHasErrors('video_file');
        $this->assertTrue($prior->fresh()->is_primary);
        $this->assertSame([$prior->storage_key], Storage::disk('public')->allFiles());
    }

    public function test_oversized_cover_preserves_prior_media(): void
    {
        [$clip, $owner] = $this->clip();
        $prior = $this->prior($clip, 'cover_image');
        $image = $this->image('safe.jpg', 16, 16)->getContent();
        $this->actingAs($owner)->post(route('studio.cover.upload', $clip), [
            'cover_file' => $this->upload('safe.jpg', $image.str_repeat('x', 5120 * 1024)),
        ])->assertSessionHasErrors('cover_file');
        $this->assertTrue($prior->fresh()->is_primary);
        $this->assertSame([$prior->storage_key], Storage::disk('public')->allFiles());
    }

    public function test_database_failure_rolls_back_replacement_and_removes_new_file(): void
    {
        [$clip, $owner] = $this->clip();
        $prior = $this->prior($clip, 'cover_image');
        $clip->update(['cover_image_key' => $prior->storage_key]);
        MediaAsset::creating(fn () => throw new RuntimeException('Synthetic database failure'));
        try {
            $this->actingAs($owner)->post(route('studio.cover.upload', $clip), [
                'cover_file' => $this->image('safe.jpg', 16, 16),
            ])->assertSessionHas('error');
        } finally {
            MediaAsset::flushEventListeners();
        }
        $this->assertTrue($prior->fresh()->is_primary);
        $this->assertSame('ready', $prior->fresh()->lifecycle_status);
        $this->assertSame($prior->storage_key, $clip->fresh()->cover_image_key);
        $this->assertSame([$prior->storage_key], Storage::disk('public')->allFiles());
        $this->assertSame(1, MediaAsset::count());
    }

    public function test_successful_replacement_retires_only_prior_asset(): void
    {
        [$clip, $owner] = $this->clip();
        $prior = $this->prior($clip, 'cover_image');
        $this->actingAs($owner)->post(route('studio.cover.upload', $clip), [
            'cover_file' => $this->image('safe.png', 16, 16),
        ])->assertSessionHas('success');
        $this->assertFalse($prior->fresh()->is_primary);
        $this->assertSame('retired', $prior->fresh()->lifecycle_status);
        $this->assertSame(1, MediaAsset::where('is_primary', true)->count());
        // The retired file is kept, but off the public disk (Apache serves that disk directly).
        Storage::disk('public')->assertMissing($prior->storage_key);
        Storage::disk('media_private')->assertExists($prior->storage_key);
        $this->assertSame('media_private', $prior->fresh()->storage_disk);
    }

    public function test_upload_authorization_and_disabled_audio_remain(): void
    {
        [$clip, $owner] = $this->clip();
        foreach (['studio.cover.upload', 'studio.video.upload'] as $route) {
            $this->post(route($route, $clip))->assertRedirect(route('login'));
        }
        $other = User::factory()->create(['is_active' => true]);
        foreach (['studio.cover.upload', 'studio.video.upload'] as $route) {
            $this->actingAs($other)->post(route($route, $clip))->assertForbidden();
        }
        $this->actingAs($owner)->post(route('create.upload'), [
            'audio_file' => $this->upload('safe.mp3', 'harmless'),
        ])->assertRedirect(route('create'));
        $this->assertSame(0, MediaAsset::count());
        Queue::assertNothingPushed();
    }

    public function test_contended_upload_does_not_probe_or_replace_and_recovers_after_release(): void
    {
        [$clip, $owner] = $this->clip();
        $prior = $this->prior($clip, 'uploaded_video');
        $lock = \Illuminate\Support\Facades\Cache::lock('media-upload:user:'.$owner->id, 120);
        $this->assertTrue($lock->get());
        $service = Mockery::mock(UploadedMediaService::class, [app(MediaStorageService::class)])->makePartial();
        $service->shouldNotReceive('videoMetadata');
        $this->app->instance(UploadedMediaService::class, $service);
        $this->actingAs($owner)->post(route('studio.video.upload', $clip), ['video_file' => $this->video('mp4')])
            ->assertSessionHasErrors('video_file');
        $this->assertTrue($prior->fresh()->is_primary);
        $this->assertSame(1, MediaAsset::count());
        $this->assertSame([$prior->storage_key], Storage::disk('public')->allFiles());
        $lock->release();
        $this->app->forgetInstance(UploadedMediaService::class);
        $this->actingAs($owner)->post(route('studio.video.upload', $clip), ['video_file' => $this->video('mp4')])
            ->assertSessionHas('success');
        $this->assertSame(1, MediaAsset::where('is_primary', true)->count());
        $this->assertFalse($prior->fresh()->is_primary);
    }

    public function test_two_replacements_keep_one_primary_and_both_retired_files(): void
    {
        [$clip, $owner] = $this->clip();
        $prior = $this->prior($clip, 'cover_image');
        foreach (['png', 'jpg'] as $extension) {
            $this->actingAs($owner)->post(route('studio.cover.upload', $clip), [
                'cover_file' => $this->image('safe.'.$extension, 16, 16),
            ])->assertSessionHas('success');
            $this->assertSame(1, MediaAsset::where('is_primary', true)->count());
        }
        $this->assertSame(2, MediaAsset::where('lifecycle_status', 'retired')->count());
        $primary = MediaAsset::where('is_primary', true)->firstOrFail();
        $this->assertSame($primary->storage_key, $clip->fresh()->cover_image_key);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $disk = Storage::disk('media_private');
        $expected = MediaAsset::pluck('storage_key')->all();
        foreach (\App\Services\CardCover::WIDTHS as $width) {
            $expected[] = \App\Services\CardCover::key($primary, $width);
        }
        $this->assertEqualsCanonicalizing($expected, $disk->allFiles());
    }

    public function test_default_video_limit_is_200_mb_and_rejects_one_byte_more(): void
    {
        [$clip, $owner] = $this->clip();
        $policy = app(\App\Services\UploadPolicy::class);
        $this->assertSame(200, $policy->videoMaxMb());
        $this->assertStringContainsString('200MB', $policy->videoHint());
        $file = $this->video('mp4');
        $handle = fopen($file->getPathname(), 'r+');
        try {
            ftruncate($handle, 200 * 1024 * 1024 + 1);
            clearstatcache();
            $this->actingAs($owner)->post(route('studio.video.upload', $clip), ['video_file' => $file])
                ->assertSessionHasErrors('video_file');
        } finally {
            fclose($handle);
        }
        $this->assertSame(0, MediaAsset::count());
    }

    public function test_configured_video_limit_rejects_before_probe_and_hint_matches(): void
    {
        [$clip, $owner] = $this->clip();
        app(\App\Services\AdminSettingsService::class)->set('upload_video_max_mb', 1);
        $service = Mockery::mock(UploadedMediaService::class, [app(MediaStorageService::class)])->makePartial();
        $service->shouldNotReceive('videoMetadata');
        $this->app->instance(UploadedMediaService::class, $service);
        $bytes = $this->video('mp4')->getContent().str_repeat('x', 1024 * 1024);
        $this->actingAs($owner)->post(route('studio.video.upload', $clip), ['video_file' => $this->upload('safe.mp4', $bytes)])
            ->assertSessionHasErrors('video_file');
        $this->assertSame([], Storage::disk('public')->allFiles());
        $policy = app(\App\Services\UploadPolicy::class);
        $this->assertSame(1, $policy->videoMaxMb());
        app()->setLocale('en');
        $this->assertStringContainsString('1MB', $policy->videoHint());
        app()->setLocale('ps');
        $this->assertStringContainsString('1 MB', $policy->videoHint());
    }

    public function test_upload_throttle_rejects_excess_before_processing(): void
    {
        [$clip, $owner] = $this->clip();
        $this->actingAs($owner);
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('studio.cover.upload', $clip))->assertSessionHasErrors('cover_file');
        }
        $this->post(route('studio.video.upload', $clip))->assertStatus(429);
        \Illuminate\Support\Facades\Route::post('/isolated-unrelated-throttle', fn () => response('', 204))
            ->middleware(['web', 'auth', 'throttle:10,1']);
        $this->post('/isolated-unrelated-throttle')->assertNoContent();
        $this->assertSame(0, MediaAsset::count());
    }

    public function test_failed_cleanup_is_logged_and_visible_to_existing_read_only_audit(): void
    {
        [$clip, $owner] = $this->clip();
        $disk = Storage::disk('media_private');
        $publicDisk = Storage::disk('public');
        $failed = Mockery::mock($disk);
        $failed->shouldReceive('delete')->once()->andReturn(false);
        Storage::shouldReceive('disk')->with('media_private')->andReturn($failed);
        Storage::shouldReceive('disk')->with('public')->andReturn($publicDisk);
        \Illuminate\Support\Facades\Log::shouldReceive('error')->once()->with('Upload cleanup requires review', [
            'clip_id' => $clip->id, 'failure_code' => 'upload_cleanup_failed',
        ]);
        MediaAsset::creating(fn () => throw new RuntimeException('Synthetic database failure'));
        try {
            $this->actingAs($owner)->post(route('studio.cover.upload', $clip), ['cover_file' => $this->image('safe.jpg', 16, 16)])
                ->assertSessionHas('error');
        } finally {
            MediaAsset::flushEventListeners();
        }
        $this->assertSame(0, MediaAsset::count());
        $this->assertCount(1, $disk->allFiles());
        $this->artisan('media:audit')->expectsOutput('mode=READ-ONLY')->expectsOutput('file_without_row=1')->assertSuccessful();
        $lock = \Illuminate\Support\Facades\Cache::lock('media-upload:user:'.$owner->id, 120);
        $this->assertTrue($lock->get());
        $lock->release();
    }

    public function test_excessive_image_pixel_budget_rejects_before_storage(): void
    {
        [$clip, $owner] = $this->clip();
        $prior = $this->prior($clip, 'cover_image');
        // Harmless PNG header advertises 64MP; no large bitmap is allocated.
        $bytes = $this->image('safe.png', 16, 16)->getContent();
        $bytes = substr_replace($bytes, pack('NN', 8000, 8000), 16, 8);
        $bytes = substr_replace($bytes, pack('N', crc32(substr($bytes, 12, 17))), 29, 4);
        $this->actingAs($owner)->post(route('studio.cover.upload', $clip), ['cover_file' => $this->upload('safe.png', $bytes)])
            ->assertSessionHasErrors('cover_file');
        $this->assertTrue($prior->fresh()->is_primary);
        $this->assertSame([$prior->storage_key], Storage::disk('public')->allFiles());
    }

    private function clip(string $visibility = 'public'): array
    {
        $owner = User::factory()->create(['is_active' => true]);
        $clip = Clip::create(['user_id' => $owner->id, 'title' => 'Synthetic upload clip',
            'visibility' => $visibility, 'status' => 'ready', 'moderation_status' => 'active']);

        return [$clip, $owner];
    }

    private function prior(Clip $clip, string $type): MediaAsset
    {
        $key = 'prior/harmless.'.($type === 'cover_image' ? 'jpg' : 'mp4');
        Storage::disk('public')->put($key, 'harmless prior fixture');

        return MediaAsset::create(['clip_id' => $clip->id, 'user_id' => $clip->user_id,
            'type' => $type, 'storage_disk' => 'public', 'storage_key' => $key,
            'is_primary' => true, 'lifecycle_status' => 'ready']);
    }

    private function video(string $ext): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'g1-upload-video-');
        try {
            $process = new Process(['/usr/bin/ffmpeg', '-v', 'error', '-y', '-f', 'lavfi',
                '-i', 'color=c=black:s=16x16:r=1', '-t', '1', '-an', '-c:v',
                $ext === 'webm' ? 'libvpx-vp9' : 'libx264', '-f', $ext, $path]);
            $process->setTimeout(20);
            $process->mustRun();

            return $this->upload('synthetic.'.$ext, file_get_contents($path));
        } finally {
            unlink($path);
        }
    }
}
