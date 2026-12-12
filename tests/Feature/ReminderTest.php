<?php

namespace Tests\Feature;

use App\Jobs\SendReminder;
use App\Mail\ReminderMail;
use App\Models\User;
use App\Services\ReminderAddress;
use App\Services\Reminders;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReminderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        Mail::fake();
        Http::preventStrayRequests();
        $this->travelTo(now('UTC')->setTime(10, 0));
        Schema::dropAllTables();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
        $this->app->instance(ReminderAddress::class, new class extends ReminderAddress
        {
            protected function hasMx(string $domain): bool
            {
                return $domain === 'inbox.test';
            }
        });
    }

    private function user(array $changes = []): User
    {
        return User::factory()->create($changes + ['is_active' => true, 'email' => Str::random(10).'@inbox.test', 'created_at' => now()->subDays(4), 'email_verified_at' => null, 'interface_language' => 'ps', 'preferred_language' => 'ps']);
    }

    public function test_admin_email_and_preferences_smoke(): void
    {
        $admin = $this->user(['preferred_language' => 'en', 'interface_language' => 'en', 'role' => 'admin', 'email_verified_at' => now()]);
        $this->actingAs($admin)->get(route('admin.email'))->assertOk()->assertSee('name="cap"', false);
        $texts = [];
        foreach (Reminders::TYPES as $type) {
            $texts[$type] = __("reminders.$type", [], 'ps');
        }
        $form = ['cap' => 200, 'language' => 'ps', 'texts' => $texts, 'enabled' => ['verify_reminder'], 'sending_enabled' => 1];
        $this->post(route('admin.email.save'), $form)->assertSessionHasErrors('sending_enabled');
        $this->post(route('admin.email.save'), $form + ['preview' => 'first_song'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse((bool) Reminders::settings()->sending_enabled);
        Mail::assertSent(ReminderMail::class, fn ($mail) => $mail->hasTo($admin->email));
        $this->user()->forceFill(['interface_language' => 'ps'])->save();
        $this->artisan('reminders:queue')->assertSuccessful();
        $this->assertNull(Reminders::settings()->cutoff);
        Mail::assertSent(ReminderMail::class, 1);
        $this->post(route('admin.email.save'), $form)->assertSessionHasNoErrors();
        $this->assertTrue((bool) Reminders::settings()->sending_enabled);
        $this->artisan('reminders:queue')->assertSuccessful();
        $this->artisan('reminders:queue')->assertSuccessful();
        $this->assertDatabaseCount('email_sends', 2);
        Mail::assertSent(ReminderMail::class, 2);
        $url = URL::signedRoute('reminders.preferences', ['id' => DB::table('email_sends')->where('type', 'verify_reminder')->value('id')]);
        $mail = Mail::sent(ReminderMail::class)->last();
        $this->assertSame('ps', $mail->contentData['lang']);
        $this->assertTrue($url === $mail->contentData['unsubscribe']);
        $this->assertTrue(str_contains($mail->render(), 'dir="rtl"'));
        Mail::assertSent(ReminderMail::class, fn ($mail) => $mail->contentData['unsubscribe'] === $url && str_contains($mail->render(), 'dir="rtl"') && $mail->headers()->text['List-Unsubscribe'] === '<'.$url.'>');
        $this->get($url)->assertOk()->assertSee(__('reminders.stop', [], 'ps'));
        $this->post($url, ['List-Unsubscribe' => 'One-Click'])->assertOk()->assertSee(__('reminders.off', [], 'ps'));
        $this->get($mail->contentData['stop'])->assertOk()->assertSee(__('reminders.off', [], 'ps'));
        $this->post($url)->assertOk();
        $this->get($url.'x')->assertForbidden();
        $this->assertDatabaseCount('email_suppressions', 2);
    }

    public function test_first_song_cap_and_exclusions(): void
    {
        DB::table('reminder_settings')->update(['sending_enabled' => true]);
        $this->user(['is_test' => true]);
        $this->user(['created_at' => now()->subDays(31)]);
        $this->user(['email' => 'test123@inbox.test']);
        $this->user(['email' => 'someone@invalid.test']);
        $this->user(['created_at' => now()->subHours(23)]);
        $this->user(['last_country' => 'AF']);
        $this->user(['email_verified_at' => now(), 'credit_balance' => 20]);
        $this->artisan('reminders:queue');
        Mail::assertNothingSent();
        $u = $this->user(['email_verified_at' => now(), 'credit_balance' => 20]);
        $u->creditTransactions()->create(['reason' => 'signup_bonus', 'amount' => 20, 'type' => 'credit']);
        DB::table('reminder_settings')->update(['cap' => 1]);
        $this->artisan('reminders:queue');
        $this->assertDatabaseHas('email_sends', ['user_id' => $u->id, 'type' => 'first_song']);
        $this->user();
        $this->artisan('reminders:queue');
        Mail::assertSent(ReminderMail::class, 1);
    }

    public function test_queued_worker_rechecks_consent_identity_and_limits(): void
    {
        DB::table('reminder_settings')->update(['sending_enabled' => true]);
        $u = $this->user();
        Queue::fake();
        $this->artisan('reminders:queue');
        $job = Queue::pushed(SendReminder::class)->first();
        $service = app(Reminders::class);
        DB::table('reminder_settings')->update(['sending_enabled' => false]);
        $job->handle($service);
        Mail::assertNothingSent();
        DB::table('reminder_settings')->update(['sending_enabled' => true]);
        DB::table('email_suppressions')->insert(['identity' => $u->id, 'reason' => 'unsubscribe', 'created_at' => now()]);
        $job->handle($service);
        Mail::assertNothingSent();
        $v = $this->user();
        $job = new SendReminder($v->id, 'verify_reminder', 'signup', Reminders::hash($v->email));
        $job->handle($service);
        $job->handle($service);
        Mail::assertSent(ReminderMail::class, 1);
        $v->forceFill(['email_verified_at' => now(), 'credit_balance' => 20])->save();
        $v->creditTransactions()->create(['reason' => 'signup_bonus', 'amount' => 20, 'type' => 'credit']);
        $next = new SendReminder($v->id, 'first_song', 'signup', Reminders::hash($v->email));
        $this->travel(2)->days();
        $next->handle($service);
        Mail::assertSent(ReminderMail::class, 1);
        $this->travel(1)->day();
        $next->handle($service);
        Mail::assertSent(ReminderMail::class, 2);
    }

    public function test_signed_events_suppress_and_count_once(): void
    {
        DB::table('reminder_settings')->update(['sending_enabled' => true]);
        $u = $this->user();
        $this->artisan('reminders:queue');
        DB::table('email_sends')->update(['provider_id' => 'fixture']);
        $key = random_bytes(32);
        config(['services.resend.webhook_secret' => 'whsec_'.base64_encode($key)]);
        $this->postJson('/webhooks/resend', [])->assertForbidden();
        foreach (['delivered', 'opened', 'opened', 'clicked', 'bounced', 'complained'] as $event) {
            $data = ['type' => 'email.'.$event, 'data' => ['email_id' => 'fixture', 'to' => [$u->email]]];
            $stamp = time();
            $signature = base64_encode(hash_hmac('sha256', "evt.$stamp.".json_encode($data), $key, true));
            $this->postJson('/webhooks/resend', $data, ['svix-id' => 'evt', 'svix-timestamp' => (string) $stamp, 'svix-signature' => 'v1,'.$signature])->assertNoContent();
        }
        $this->assertTrue(Reminders::blocked($u));
        $this->assertDatabaseCount('email_suppressions', 1);
        $this->assertSame(1, DB::table('email_sends')->whereNotNull('opened_at')->whereNotNull('clicked_at')->whereNotNull('bounced_at')->whereNotNull('delivered_at')->count());
    }

    public function test_postal_gate_checkout_cooldown_payment_and_inactivity(): void
    {
        DB::table('reminder_settings')->update(['sending_enabled' => true]);
        $u = $this->user(['credit_balance' => 1, 'email_verified_at' => now()]);
        $settings = DB::table('reminder_settings');
        $settings->update(['enabled' => json_encode(['unfinished_purchase', 'we_miss_you'])]);
        $checkout = function () use ($u) {
            DB::table('payment_orders')->insert(['id' => Str::uuid(), 'user_id' => $u->id, 'amount_cents' => 100, 'stripe_payment_intent_id' => Str::uuid(), 'status' => 'pending', 'created_at' => now()->subDay()]);
        };
        $checkout();
        $this->artisan('reminders:queue');
        Mail::assertNothingSent();
        $settings->update(['address' => '123 Sample Street']);
        $this->artisan('reminders:queue');
        $this->travel(5)->days();
        $checkout();
        $this->artisan('reminders:queue');
        Mail::assertSent(ReminderMail::class, 1);
        $this->travel(9)->days();
        $this->artisan('reminders:queue');
        Mail::assertSent(ReminderMail::class, 2);
        $this->travel(16)->days();
        $checkout();
        DB::table('payment_orders')->where('user_id', $u->id)->update(['paid_at' => now(), 'status' => 'paid']);
        $this->artisan('reminders:queue');
        $this->assertDatabaseHas('email_sends', ['type' => 'we_miss_you']);
        $this->travel(59)->days();
        $this->artisan('reminders:queue');
        Mail::assertSent(ReminderMail::class, 3);
        $this->travel(1)->day();
        $this->artisan('reminders:queue');
        Mail::assertSent(ReminderMail::class, 4);
    }

    public function test_all_locales_have_copy(): void
    {
        foreach (config('interface.locales') as $lang => $profile) {
            $copy = require resource_path("lang/$lang/reminders.php");
            foreach (Reminders::TYPES as $type) {
                $this->assertCount(3,$copy[$type]);
            }
            $this->assertSame(in_array($lang,['ps', 'fa', 'fa-ir', 'ar', 'ur']) ? 'rtl' : 'ltr',$profile['direction']);
        }
    }
}
