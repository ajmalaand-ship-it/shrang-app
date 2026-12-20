<?php

namespace Tests\Feature;

use App\Models\Clip;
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
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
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

    public function test_expiry_removes_registered_replicas_and_managed_leftovers(): void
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
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertDontSee(__('studio_design.retention'));
        Mail::assertNothingSent();

        $this->travel(89)->days();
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

    public function test_repeated_inventory_errors_stop_processing_without_deleting_files(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        [$clip, $key] = $this->clip($owner, now()->subYear());
        $this->activate($admin);
        $this->travel(83)->days();
        $asset = $clip->mediaAssets()->firstOrFail();
        $asset->forceFill(['storage_disk' => 'unrecognized-test-disk'])->save();
        $this->travel(8)->days();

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

    public function test_private_window_and_dry_run_match_without_warnings(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true]);
        [$public] = $this->clip($admin, now()->subYear(), 'public');
        [$withdrawn, $key] = $this->clip($owner, now()->subYear(), 'public');
        [$old] = $this->clip($owner, now()->subDays(90));
        [$young] = $this->clip($owner, now()->subDays(89));
        $withdrawn->update(['visibility' => 'private']);
        $runner = app(ClipExpiryRunner::class);
        $runner->run();
        $this->assertNull($old->fresh()->files_expired_at);
        $this->activate($admin);
        $preview = app(\App\Services\FileExpiryPreview::class)->report(true);
        $this->assertSame([$old->id], collect($preview['today'])->pluck('clip.id')->all());
        $this->assertSame([$old->id], $runner->due()->pluck('id')->all());
        $runner->run();
        $this->assertNotNull($old->fresh()->files_expired_at);
        $this->assertNull($young->fresh()->files_expired_at);
        $this->travel(89)->days();
        $runner->run();
        Storage::disk('media_private')->assertExists($key);
        $this->travel(1)->day();
        $runner->run();
        Storage::disk('media_private')->assertMissing($key);
        $this->assertNull($public->fresh()->files_expired_at);
        Mail::assertNothingSent();
    }

    public function test_partial_expiry_recovers_from_manifest_and_keeps_the_title_and_lyrics(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        [$clip, $key] = $this->clip(User::factory()->create(['is_active' => true]), now()->subDays(100));
        $this->activate($admin);
        $files = app(\App\Services\ClipExpiryFiles::class);
        $disks = $files->disks();
        $manifest = $files->manifest($clip, $disks, $files->index($disks));
        $this->assertNotEmpty($manifest);
        $clip->forceFill(['file_expiry_started_at' => now(), 'file_expiry_manifest' => $manifest])->save();
        app(ClipExpiryRunner::class)->run();
        Storage::disk('media_private')->assertMissing($key);
        $this->assertNotNull($clip->fresh()->files_expired_at);
        $this->assertSame($clip->title, $clip->fresh()->title);
        $this->assertSame('Kept lyrics', $clip->fresh()->lyrics_input);
    }

    public function test_only_free_private_songs_expire_and_payment_is_rechecked(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $free = User::factory()->create(['is_active' => true, 'credit_balance' => 200]);
        $buyer = User::factory()->create(['is_active' => true]);
        $gift = User::factory()->create(['is_active' => true]);
        $refunded = User::factory()->create(['is_active' => true]);
        $payment = ['status' => 'paid', 'paid_at' => now(), 'amount_cents' => 500, 'purchased_credits' => 20];
        $order = \App\Models\PaymentOrder::create(['user_id' => $buyer->id, 'refund_amount_cents' => 100] + $payment);
        \App\Models\PaymentOrder::create(['user_id' => $refunded->id, 'refund_amount_cents' => 500] + $payment);
        \App\Models\PaymentOrder::create(['user_id' => $free->id, 'amount_cents' => 0] + $payment);
        \App\Models\CreditGift::create(['payment_order_id' => $order->id, 'buyer_id' => $buyer->id,
            'recipient_id' => $gift->id, 'recipient_email' => $gift->email, 'recipient_email_hash' => hash('sha256', $gift->email),
            'status' => 'pending', 'locale' => 'en', 'confirmed_at' => now()]);
        $this->assertTrue($buyer->isPaidCustomer());
        foreach ([$free, $gift, $refunded, $admin] as $user) {
            $this->assertFalse($user->isPaidCustomer());
        }
        [$kept] = $this->clip($buyer, now()->subYear());
        [$team] = $this->clip($admin, now()->subYear());
        [$unpaid] = $this->clip($free, now()->subYear());
        [$giftOnly] = $this->clip($gift, now()->subYear());
        [$refundedOnly] = $this->clip($refunded, now()->subYear());
        $runner = app(ClipExpiryRunner::class);
        $this->assertFalse(app(FileRetention::class)->options()['enabled']);
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()
            ->assertSee("Delete free users' songs after 90 days")->assertDontSee('id="expiry-enabled" type="checkbox" role="switch" name="enabled" value="1" checked', false);
        $ids = [$unpaid->id, $giftOnly->id, $refundedOnly->id];
        $this->assertEqualsCanonicalizing($ids, $runner->due()->values()->modelKeys());
        $this->assertEqualsCanonicalizing($ids, collect(app(\App\Services\FileExpiryPreview::class)->report(true)['today'])->pluck('clip.id')->all());
        foreach ([[$buyer, $kept], [$free, $unpaid]] as [$user, $clip]) {
            $this->actingAs($user)->get(route('studio.show', $clip))->assertOk()
                ->assertDontSee('studio-saving-card')->assertDontSee(__('studio_design.retention'))
                ->assertDontSee(__('studio_design.kept_until_deleted'));
        }
        \App\Models\PaymentOrder::create(['user_id' => $free->id] + $payment);
        $this->assertNotContains($unpaid->id, $runner->due()->modelKeys());
        $this->assertNotContains($team->id, $runner->due()->modelKeys());
        Mail::assertNothingSent();
    }

    public function test_only_free_private_studio_shows_remaining_days_when_enabled(): void
    {
        $this->freezeSecond();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true]);
        [$private] = $this->clip($owner, now()->subDays(40)->subHour());
        [$public] = $this->clip($owner, now()->subDays(10), 'public');
        $studio = route('studio.show', $private);
        $this->actingAs($owner)->get($studio)->assertOk()->assertDontSee('studio-saving-card');
        $this->activate($admin);
        $this->actingAs($owner)->get($studio)->assertOk()
            ->assertSee('This private song will be deleted in 50 days. Download it or make it public to keep it.');
        $private->forceFill(['file_retention_reset_at' => now()->subDays(5)])->save();
        $this->get($studio)->assertSee('deleted in 85 days');
        $this->get(route('studio.show', $public))->assertOk()
            ->assertDontSee('studio-saving-card')->assertDontSee(__('publication.keep'));

        foreach ([false, true] as $paid) {
            if ($paid) {
                \App\Models\PaymentOrder::create(['user_id' => $owner->id, 'status' => 'paid',
                    'paid_at' => now(), 'amount_cents' => 500, 'purchased_credits' => 20]);
                $this->actingAs($owner->fresh());
                $this->get($studio)->assertOk()->assertDontSee('studio-saving-card')
                    ->assertDontSee(__('studio_design.kept_until_deleted'));
            }
            foreach ([route('dashboard'), route('create')] as $url) {
                $this->get($url)->assertOk()->assertDontSee('This private song will be deleted')
                    ->assertDontSee(__('studio_design.retention'))->assertDontSee(__('publication.keep'))
                    ->assertDontSee(__('studio_design.kept_until_deleted'));
            }
        }
    }

    public function test_countdown_is_localized(): void
    {
        foreach (['en', 'ar', 'de', 'es', 'fa', 'fa-ir', 'fr', 'hi', 'ja', 'ko', 'ps', 'pt', 'ur'] as $locale) {
            $key = 'studio_design.private_countdown';
            $this->assertTrue(app('translator')->hasForLocale($key, $locale));
            $this->assertStringContainsString('37', trans_choice($key, 37, ['days' => 37], $locale));
        }
        $this->assertStringContainsString('in 1 day.', trans_choice($key, 1, ['days' => 1], 'en'));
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
            'enabled' => $value,
        ])->assertRedirect(route('admin.settings.index'));
    }
}
