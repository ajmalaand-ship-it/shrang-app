<?php

namespace Tests\Feature;

use App\Mail\ShrangTransactionalMail;
use App\Models\AuditLog;
use App\Models\Clip;
use App\Models\FeaturePermissionReview;
use App\Models\User;
use App\Services\AdminSettingsService;
use App\Services\FeaturePermissionCampaign;
use App\Services\LegalSettings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class FeaturePermissionCampaignTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32))]);
        Http::preventStrayRequests();
        Mail::fake();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
    }

    public function test_backfill_uses_positive_attribution_and_keeps_visibility(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $self = $this->clip($owner);
        $curated = $this->clip($owner);
        $unknown = $this->clip($owner);
        AuditLog::create([
            'actor_id' => $owner->id, 'actor_type' => 'system', 'action' => 'clip.owner_published',
            'target_type' => 'clip', 'target_id' => $self->id, 'before' => ['visibility' => 'private'],
            'after' => ['visibility' => 'public'], 'created_at' => now(),
        ]);
        AuditLog::create([
            'actor_id' => $admin->id, 'actor_type' => 'admin', 'action' => 'POST admin/clips/'.$curated->id.'/publish',
            'created_at' => now(),
        ]);
        $this->artisan('features:review-legacy')->expectsOutput('owner 1')->expectsOutput('admin 1')->expectsOutput('unknown 1')->assertSuccessful();
        $this->assertDatabaseCount('feature_permission_reviews', 0);
        $this->artisan('features:review-legacy --apply')->assertSuccessful();
        $this->artisan('features:review-legacy --apply')->assertSuccessful();
        $this->assertTrue((bool) $self->fresh()->allow_shrang_feature);
        foreach ([$curated, $unknown] as $clip) {
            $this->assertFalse((bool) $clip->fresh()->allow_shrang_feature);
            $this->assertSame('public', $clip->fresh()->visibility);
        }
        $this->assertDatabaseCount('feature_permission_reviews', 3);
        Mail::assertNothingSent();
    }

    public function test_preview_is_read_only_and_links_are_scoped_and_single_use(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $keep = $this->clip($owner);
        $stop = $this->clip($owner);
        $keepReview = FeaturePermissionReview::create(['clip_id' => $keep->id, 'source' => 'admin']);
        $stopReview = FeaturePermissionReview::create(['clip_id' => $stop->id, 'source' => 'unknown']);
        $this->actingAs($owner)->get(route('admin.discover.permission-emails'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.discover.permission-emails'))->assertOk()->assertSee('1 recipient');
        Mail::assertNothingSent();
        \Illuminate\Support\Facades\DB::table('reminder_settings')->update(['cap' => 0]);
        \Illuminate\Support\Facades\Queue::fake();
        $this->post(route('admin.discover.permission-emails.send'), ['confirm_send' => '1'])->assertRedirect();
        Mail::assertSentCount(1);
        $this->assertDatabaseCount('email_sends', 0);
        $mail = Mail::sent(ShrangTransactionalMail::class)->first();
        $songs = collect($mail->templateData['songs'])->keyBy('title');
        $first = $songs[$keep->title]['keep'];
        $second = $songs[$stop->title]['stop'];
        $this->assertSame('support@shrang.com', $mail->replyTo[0]['address']);
        $this->get($first)->assertOk()->assertSee($keep->title);
        $this->assertNull($keepReview->fresh()->answered_at);
        $this->post(str_replace('/keep?', '/stop?', $first))->assertForbidden();
        $this->post(str_replace($keepReview->id, $stopReview->id, $first))->assertForbidden();
        $this->post($first)->assertOk();
        $this->post($songs[$keep->title]['stop'])->assertGone();
        $this->assertTrue((bool) $keep->fresh()->allow_shrang_feature);
        $this->assertSame('public', $stop->fresh()->visibility);
        $this->post($second)->assertOk();
        $this->post($second)->assertGone();
        $this->assertSame('private', $stop->fresh()->visibility);
        $this->assertFalse((bool) $stop->fresh()->allow_shrang_feature);
        app(FeaturePermissionCampaign::class)->sendToOwner($owner->id);
        Mail::assertSentCount(1);
    }

    public function test_expiry_waits_for_activation_and_thirty_days(): void
    {
        $owner = User::factory()->create(['is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $clip = $this->clip($owner);
        FeaturePermissionReview::create(['clip_id' => $clip->id, 'source' => 'unknown']);
        $campaign = app(FeaturePermissionCampaign::class);
        $this->assertNull($campaign->deadline());
        $this->actingAs($admin)->post(route('admin.settings.update'), [
            'key' => LegalSettings::LIVE, 'value' => '1',
        ])->assertRedirect();
        $this->assertSame(now()->addDays(30)->toDateString(), $campaign->deadline()->toDateString());
        $this->travel(29)->days();
        $campaign->expire();
        $this->assertSame('public', $clip->fresh()->visibility);

        $this->travel(2)->days();
        $settings = app(AdminSettingsService::class);
        $settings->set(LegalSettings::LIVE, '0');
        $campaign->expire();
        $this->assertSame('public', $clip->fresh()->visibility);
        $settings->set(LegalSettings::LIVE, '1');
        $campaign->expire();
        $campaign->expire();
        $this->assertSame('private', $clip->fresh()->visibility);
        $this->assertSame(1, AuditLog::where('action', 'feature_permission.expire')->where('target_id', $clip->id)->count());
        Mail::assertNothingSent();
    }

    private function clip(User $owner): Clip
    {
        return Clip::create([
            'user_id' => $owner->id, 'slug' => (string) Str::uuid(), 'title' => 'Test '.Str::random(6),
            'language' => 'en', 'visibility' => 'public', 'status' => 'ready', 'moderation_status' => 'active',
        ]);
    }
}
