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
        DB::table('reminder_settings')->update(['cap' => 0]);
        \Illuminate\Support\Facades\Queue::fake();
        SendClipExpiryReminder::dispatchDue($retention);
        Mail::assertSentCount(1);
        $this->assertDatabaseCount('email_sends', 0);
        $reminder = new SendClipExpiryReminder($owner->id);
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
        // An older placement may be removed before the first expiry reconciliation.
        $clip->fresh()->forceFill(['file_retention_exempt' => false])->save();
        $this->actingAs($admin)->delete(route('admin.discover.unfeature', $clip))->assertRedirect();
        $retention = app(FileRetention::class);
        $this->assertSame(now()->addDays(90)->toDateString(), $retention->availableUntil($clip->fresh(), ...$retention->view())->toDateString());
        app(ClipExpiryRunner::class)->run();
        Storage::disk('media_private')->assertExists($key);
    }

    public function test_team_showcase_keeps_audio_cover_and_reel_and_grants_at_least_thirty_days_after_removal(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $homepage = app(\App\Services\HomepageContent::class);
        $this->actingAs($admin)->post(route('admin.settings.file-expiry.update'), [
            'enabled' => '1', 'keep_days' => '2', 'reminder_days' => '1',
        ])->assertRedirect(route('admin.settings.index'));
        [$discoverSong, $discoverAudio] = $this->clip($admin, now()->subYear(), 'public');
        [$homepageSong, $homepageAudio] = $this->clip($admin, now()->subYear(), 'public');
        [$homepageHero, $homepageHeroAudio] = $this->clip($admin, now()->subYear(), 'public');
        $files = [];
        foreach ([[$discoverSong, $discoverAudio], [$homepageSong, $homepageAudio], [$homepageHero, $homepageHeroAudio]] as [$clip, $audio]) {
            $this->assertFalse((bool) $clip->allow_shrang_feature);
            $files[$clip->id] = [$audio];
            foreach (['cover_image' => 'png', 'reel_video' => 'mp4'] as $type => $extension) {
                $key = ($type === 'cover_image' ? 'covers/' : 'reels/').$clip->id.'.'.$extension;
                Storage::disk('media_private')->put($key, 'synthetic file');
                $clip->mediaAssets()->create([
                    'user_id' => $admin->id, 'type' => $type, 'storage_disk' => 'media_private',
                    'storage_key' => $key, 'is_primary' => true, 'lifecycle_status' => 'ready',
                ]);
                $files[$clip->id][] = $key;
            }
        }
        ClipFeature::create(['clip_id' => $discoverSong->id, 'featured_by' => $admin->id, 'featured_at' => now()]);
        $homepage->save($homepage::ENGLISH, $homepageHero->id, [$homepageSong->id], $admin->id);

        $this->travel(4)->days();
        $runner = app(ClipExpiryRunner::class);
        $retention = app(FileRetention::class);
        $runner->run();
        foreach ($files as $keys) {
            Storage::disk('media_private')->assertExists($keys);
        }
        foreach ([$discoverSong, $homepageSong, $homepageHero] as $clip) {
            $this->assertNull($clip->fresh()->file_expiry_started_at);
        }
        $this->get(route('dashboard'))->assertOk()->assertSee('Saved while it is on Discover')->assertDontSee('Available until');
        $this->get(route('studio.show', $homepageSong))->assertOk()
            ->assertSee('Listeners can play it on the homepage')->assertSee('Kept safe for as long as it is featured.');

        $homepage->save($homepage::ENGLISH, $homepageHero->id, [$homepageSong->id, $discoverSong->id], $admin->id);
        $this->delete(route('admin.discover.unfeature', $discoverSong))->assertRedirect();
        $this->assertContains($discoverSong->id, $retention->featuredIds());
        Clip::whereKey(array_keys($files))->update(['file_retention_exempt' => false]);
        $homepage->save($homepage::ENGLISH, null, [], $admin->id);
        foreach ([$discoverSong, $homepageSong, $homepageHero] as $clip) {
            $this->assertSame(now()->addDays(30)->toDateTimeString(), $retention->availableUntil($clip->fresh(), ...$retention->view())->toDateTimeString());
        }
        $this->travel(29)->days();
        $this->get(route('studio.show', $homepageSong))->assertOk()
            ->assertSee('Saved until')->assertSee('studio-retention-track--warning', false)
            ->assertSee('Only you can open this page.');
        $runner->run();
        foreach ($files as $keys) {
            Storage::disk('media_private')->assertExists($keys);
        }
        (new SendClipExpiryReminder($admin->id))->handle($retention);
        $this->travel(2)->days();
        $runner->run();
        foreach ($files as $keys) {
            Storage::disk('media_private')->assertMissing($keys);
        }
    }

    public function test_my_clips_renders_the_whole_expiry_label_in_each_interface_language(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-07 12:00:00'));
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->clip($admin, now());
        $this->activate($admin);
        $this->get(route('dashboard'))->assertOk()->assertSee('Available until Mar 7, 2027');
        foreach ([
            'ps' => 'تر 7 مارچ 2027 پورې شته',
            'fa' => 'تا 7 مارچ 2027 در دسترس است',
            'ur' => '7 مارچ 2027 تک دستیاب',
            'ar' => 'متاح حتى 7 مارس 2027',
            'hi' => '7 मार्च 2027 तक उपलब्ध',
        ] as $locale => $label) {
            $this->post("/admin/languages/{$locale}/preview")->assertRedirect();
            $this->get(route('dashboard'))->assertOk()->assertSee($label);
        }
    }

    public function test_repeated_inventory_errors_stop_processing_without_deleting_files(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        [$clip, $key] = $this->clip($owner, now()->subYear());
        $this->activate($admin);
        $this->travel(83)->days();
        (new SendClipExpiryReminder($owner->id))->handle(app(FileRetention::class));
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
        Mail::assertSentCount(1);
    }

    public function test_overdue_files_require_receipt_and_full_notice_even_after_a_missed_day(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        [$clip, $key] = $this->clip($admin, now());
        $this->activate($admin);
        $this->travel(100)->days();
        $runner = app(ClipExpiryRunner::class);
        $runner->run();
        Storage::disk('media_private')->assertExists($key);
        $clip->forceFill(['file_expiry_reminded_at' => now()->subDays(10)])->save();
        $runner->run();
        Storage::disk('media_private')->assertExists($key);
        $job = new SendClipExpiryReminder($admin->id);
        $retention = app(FileRetention::class);
        $fake = Mail::getFacadeRoot();
        $this->app->instance(\App\Services\OwnerAlertState::class, new \App\Services\OwnerAlertState(storage_path('framework/testing/mail-'.Str::uuid())));
        $transport = \Mockery::mock();
        $transport->shouldReceive('send')->once()->withArgs(fn ($mail) => $mail->viewName === 'emails.clip-expiry-reminder')->andReturnNull();
        $transport->shouldReceive('send')->once()->withArgs(fn ($mail) => $mail->viewName === 'emails.owner-alert' && $mail->hasTo($admin->email))->andReturnNull();
        Mail::swap($transport);
        $job->handle($retention);
        $this->assertDatabaseCount('file_expiry_reminders', 0);
        $runner->run();
        Storage::disk('media_private')->assertExists($key);
        Mail::swap($fake);
        $job->handle($retention);
        Mail::assertSentCount(1);
        $until = $clip->fresh()->file_expiry_reminded_at->addDays(7);
        $this->travelTo($until->copy()->subSecond());
        $runner->run();
        Storage::disk('media_private')->assertExists($key);
        $this->travelTo($until);
        $runner->run();
        Storage::disk('media_private')->assertMissing($key);
    }

    public function test_new_media_and_unwarned_resumes_cannot_expire(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        [$clip, $key] = $this->clip($admin, now());
        [$resume, $other] = $this->clip($admin, now());
        $this->activate($admin);
        $this->travel(100)->days();
        $resume->forceFill(['file_expiry_started_at' => now(), 'file_expiry_manifest' => []])->save();
        app(ClipExpiryRunner::class)->run();
        $this->assertNull($resume->fresh()->files_expired_at);
        (new SendClipExpiryReminder($admin->id))->handle(app(FileRetention::class));
        Storage::disk('media_private')->put($key, 'replacement media');
        $this->travel(8)->days();
        app(ClipExpiryRunner::class)->run();
        Storage::disk('media_private')->assertExists($key);
        $this->assertNull($clip->fresh()->file_expiry_reminded_at);
    }

    public function test_acceptance_alone_never_starts_the_deletion_clock(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        [$clip, $key] = $this->clip($admin, now());
        $this->activate($admin);
        $this->travel(100)->days();
        (new SendClipExpiryReminder($admin->id))->handle(app(FileRetention::class));
        $log = \App\Models\AuditLog::where('action', 'clip.expiry_warning_accepted')->firstOrFail();
        $log->update(['after' => array_replace($log->after, ['receipt' => 'fixture', 'sent' => null])]);
        $state = new \App\Services\OwnerAlertState(storage_path('framework/testing/'.Str::uuid()));
        $this->app->instance(\App\Services\OwnerAlertState::class, $state);
        $runner = app(ClipExpiryRunner::class);
        $this->travel(1)->hour();
        $runner->run();
        $this->assertNull($log->fresh()->after['sent']);
        $state->write('mail-reputation.json', ['messages' => ['fixture' => ['email.sent' => now()->timestamp]]]);
        $runner->run();
        $this->assertNotNull($log->fresh()->after['sent']);
        $this->travel(7)->days();
        $runner->run();
        Storage::disk('media_private')->assertExists($key);
        $this->travel(2)->seconds();
        $runner->run();
        Storage::disk('media_private')->assertMissing($key);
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
