<?php

namespace Tests\Feature;

use App\Jobs\SendClipExpiryReminder;
use App\Mail\ShrangTransactionalMail;
use App\Models\Clip;
use App\Models\ClipFeature;
use App\Models\User;
use App\Services\ClipExpiryRunner;
use App\Services\FileRetention;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ClipFileExpiryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32)), 'analytics.posthog_token' => null]);
        Http::preventStrayRequests();
        Mail::fake();
        foreach (['media_private', 'public', 'media_temp', 'local'] as $disk) {
            Storage::fake($disk);
        }
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
    }

    public function test_off_and_dry_run_preserve_files_and_activation_grants_full_period(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        [$old, $key] = $this->clip($owner, now()->subDays(200));
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertDontSee('Available until');
        app(ClipExpiryRunner::class)->run();
        (new SendClipExpiryReminder($owner->id))->handle(app(FileRetention::class));
        $this->actingAs($admin)->get(route('admin.settings.file-expiry.preview', ['today' => 1]))
            ->assertOk()->assertSee('File expiry is off');
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'clip.files_expired')->count());
        Storage::disk('media_private')->assertExists($key);

        $activated = now();
        $this->activate($admin);
        $this->travel(5)->days();
        [$new] = $this->clip($owner, now());
        $retention = app(FileRetention::class);
        $view = $retention->view();
        $this->assertSame($activated->copy()->addDays(90)->toDateString(), $retention->availableUntil($old, ...$view)->toDateString());
        $this->assertSame(now()->addDays(90)->toDateString(), $retention->availableUntil($new, ...$view)->toDateString());
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('Available until');

        $this->travel(90)->days();
        $this->actingAs($admin)->get(route('admin.settings.file-expiry.preview', ['today' => 1]))->assertOk()->assertSee($old->id);
        Storage::disk('media_private')->assertExists($key);
        $this->assertNull($old->fresh()->files_expired_at);
        $this->activate($admin, '0');
        app(ClipExpiryRunner::class)->run();
        Storage::disk('media_private')->assertExists($key);
        Mail::assertNothingSent();
    }

    public function test_reminder_is_grouped_and_expiry_removes_registered_replicas_and_managed_leftovers(): void
    {
        $owner = User::factory()->create(['is_active' => true, 'name' => 'Fixture']);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        [$clip, $key] = $this->clip($owner, now()->subDay());
        [$other, $otherKey] = $this->clip($owner, now()->subDay());
        Storage::disk('public')->put($key, 'replica');
        Storage::disk('media_temp')->put('reels/'.$clip->id.'-render.mp4', 'temp clip file');
        Storage::disk('local')->put('uploaded-audio/'.$clip->id.'.wav', 'source audio');
        Storage::disk('media_temp')->put('overlays/unrelated.png', 'other clip');

        $this->activate($admin);
        $this->travel(83)->days();
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('Deleted in 7 days')->assertSee('Download');
        $retention = app(FileRetention::class);
        $reminder = new SendClipExpiryReminder($owner->id);
        $reminder->handle($retention);
        $reminder->handle($retention);
        Mail::assertSentCount(1);
        $mail = Mail::sent(ShrangTransactionalMail::class)->first();
        $this->assertSame('Your Shrang songs will be deleted in 7 days', $mail->subjectLine);
        $this->assertCount(2, $mail->templateData['titles']);
        $this->assertSame('support@shrang.com', $mail->replyTo[0]['address']);

        $this->travel(8)->days();
        $runner = app(ClipExpiryRunner::class);
        $runner->run();
        $runner->run();
        Storage::disk('media_private')->assertMissing($key);
        Storage::disk('media_private')->assertMissing($otherKey);
        Storage::disk('public')->assertMissing($key);
        Storage::disk('local')->assertMissing('uploaded-audio/'.$clip->id.'.wav');
        Storage::disk('media_temp')->assertMissing('reels/'.$clip->id.'-render.mp4');
        Storage::disk('media_temp')->assertExists('overlays/unrelated.png');
        $this->assertNotNull($clip->fresh()->files_expired_at);
        $this->assertDatabaseCount('clips', 2);
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'clip.files_expired')->count());
        $this->actingAs($owner)->get(route('studio.show', $clip))->assertOk()
            ->assertSee('Expired — files deleted')->assertSee('Kept lyrics')->assertDontSee('<audio', false)->assertDontSee('Download');
        $this->post(route('studio.audio.regenerate', $clip))->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertSee('Expired — files deleted');
    }

    public function test_featured_permission_exempts_until_feature_ends(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        [$clip, $key] = $this->clip($owner, now()->subYear(), 'public');
        $clip->forceFill(['allow_shrang_feature' => true])->save();
        ClipFeature::create(['clip_id' => $clip->id, 'featured_by' => $admin->id, 'featured_at' => now()]);
        $this->activate($admin);
        $this->travel(95)->days();
        app(ClipExpiryRunner::class)->run();
        Storage::disk('media_private')->assertExists($key);
        $this->actingAs($admin)->delete(route('admin.discover.unfeature', $clip))->assertRedirect();
        $retention = app(FileRetention::class);
        $this->assertSame(now()->addDays(90)->toDateString(), $retention->availableUntil($clip->fresh(), ...$retention->view())->toDateString());
        app(ClipExpiryRunner::class)->run();
        Storage::disk('media_private')->assertExists($key);
    }

    public function test_repeated_inventory_errors_stop_processing_without_deleting_files(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        [$clip, $key] = $this->clip($owner, now()->subYear());
        $asset = $clip->mediaAssets()->firstOrFail();
        $asset->forceFill(['storage_disk' => 'unrecognized-test-disk'])->save();
        $this->activate($admin);
        $this->travel(91)->days();

        $runner = app(ClipExpiryRunner::class);
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $runner->run();
        }
        $retention = app(FileRetention::class);
        $this->assertTrue($retention->state()['stopped']);
        $asset->forceFill(['storage_disk' => 'media_private'])->save();
        $runner->run();
        Storage::disk('media_private')->assertExists($key);
        $this->assertNull($clip->fresh()->files_expired_at);
        Mail::assertNothingSent();
    }

    private function clip(User $user, $created, string $visibility = 'private'): array
    {
        $clip = Clip::create([
            'user_id' => $user->id, 'slug' => (string) Str::uuid(), 'title' => 'Clip '.Str::random(6), 'lyrics_input' => 'Kept lyrics',
            'language' => 'en', 'visibility' => $visibility, 'status' => 'ready', 'moderation_status' => 'active', 'allow_download' => true,
        ]);
        $clip->forceFill(['created_at' => $created])->save();
        $key = 'audio/'.$clip->id.'.mp3';
        Storage::disk('media_private')->put($key, 'audio test');
        $clip->mediaAssets()->create([
            'user_id' => $user->id, 'type' => 'song_audio', 'storage_disk' => 'media_private',
            'storage_key' => $key, 'is_primary' => true, 'lifecycle_status' => 'ready',
        ]);

        return [$clip, $key];
    }

    private function activate(User $admin, string $value = '1'): void
    {
        $this->actingAs($admin)->post(route('admin.settings.file-expiry.update'), [
            'enabled' => $value, 'keep_days' => '90', 'reminder_days' => '7',
        ])->assertRedirect(route('admin.settings.index'));
    }
}
