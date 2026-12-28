<?php

namespace Tests\Feature;

use App\Jobs\SendReminder;
use App\Mail\ReminderMail;
use App\Mail\ShrangTransactionalMail;
use App\Models\User;
use App\Notifications\VerifyEmail;
use App\Services\EmailExamples;
use App\Services\ReminderAddress;
use App\Services\ReminderLanguage;
use App\Services\Reminders;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Resend\Exceptions\ErrorException;
use Tests\TestCase;

class ReminderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'mail.from.address' => 'noreply@example.test',
            'mail.marketing.address' => 'hello@example.test',
            'mail.reply_to.address' => 'support@example.test',
        ]);
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        Mail::fake();
        $this->app->instance(\App\Services\OwnerAlertState::class, new \App\Services\OwnerAlertState(storage_path('framework/testing/mail-'.Str::uuid())));
        Http::preventStrayRequests();
        $this->travelTo(now('UTC')->setTime(10, 0));
        Schema::dropAllTables();
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path) !== '2026_06_13_000000_add_uploaded_video_to_media_assets_type.php') {
                (require $path)->up();
            }
        }
        config(['mail.marketing.ready' => true]);
        DB::table('reminder_settings')->update(['address' => 'Sample Street 12', 'enabled' => '["first_song"]']);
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
        return User::factory()->create($changes + ['last_country' => 'GH', 'is_active' => true, 'email' => Str::random(10).'@inbox.test', 'created_at' => now()->subDays(4), 'email_verified_at' => null, 'interface_language' => 'ps', 'preferred_language' => 'ps']);
    }

    public function test_purchase_thanks_only_for_new_paid_grants_even_with_reminders_paused(): void
    {
        DB::table('reminder_settings')->update(['sending_enabled' => false, 'cap' => 0]);
        $buyer = $this->user(['credit_balance' => 5, 'preferred_language' => 'en']);
        $buyer->forceFill(['interface_language' => 'ps'])->save();
        $package = \App\Models\CreditPackage::create(['name' => 'Test', 'credits' => 25, 'price_cents' => 500, 'currency' => 'USD', 'is_active' => true]);
        $order = fn ($status = 'pending') => \App\Models\PaymentOrder::create([
            'user_id' => $buyer->id, 'credit_package_id' => $package->id,
            'stripe_payment_intent_id' => 'pi_'.Str::random(12), 'amount_cents' => 500, 'currency' => 'USD',
            'purchased_credits' => 25, 'package_name_snapshot' => 'Test', 'status' => $status,
        ]);
        $event = function ($order, $type = 'payment_intent.succeeded', $receipt = null) {
            $event = \App\Models\WebhookEvent::create([
                'source' => 'stripe', 'event_type' => $type, 'idempotency_key' => Str::uuid(),
                'payload' => ['type' => $type, 'data' => ['object' => [
                    'id' => $order->stripe_payment_intent_id, 'latest_charge' => ['receipt_url' => $receipt],
                ]]], 'signature_verified' => true, 'status' => 'received', 'created_at' => now(),
            ]);
            (new \App\Jobs\ProcessWebhookJob($event->id))->handle(app(\App\Actions\TopUpCreditsAction::class));
        };
        $buyer->increment('credit_balance', 3);
        $event($order(), 'payment_intent.payment_failed');
        $refunded = $order('paid');
        $refunded->update(['refund_status' => 'refunded', 'refund_amount_cents' => 500]);
        $event($refunded);
        Mail::assertNothingSent();
        $one = $order();
        $event($one);
        $event($one);
        Mail::assertSentCount(1);
        Mail::assertSent(\App\Mail\ShrangTransactionalMail::class, function ($mail) use ($buyer) {
            $html = $mail->render();
            self::assertTrue($mail->hasTo($buyer->email) && $mail->hasReplyTo('support@shrang.com'));
            self::assertStringContainsString(__('purchase.welcome', [], 'ps'), $html);
            self::assertStringContainsString('/ps/help/languages-and-pronunciation/pronunciation-tips', $html);
            self::assertStringContainsString('33', $mail->templateData['fields'][1]);
            self::assertStringContainsString('25', $mail->templateData['fields'][1]);
            self::assertStringNotContainsString(__('purchase.receipt', [], 'ps'), $html);
            return true;
        });
        $event($order(), receipt: 'https://pay.stripe.com/receipts/example');
        Mail::assertSentCount(2);
        $second = Mail::sent(\App\Mail\ShrangTransactionalMail::class)->last()->render();
        self::assertStringNotContainsString(__('purchase.welcome', [], 'ps'), $second);
        self::assertStringContainsString('https://pay.stripe.com/receipts/example', $second);
        \App\Services\MailReputation::suppress($buyer->email, 'bounce', true);
        $event($order());
        Mail::assertSentCount(2);
        self::assertSame(0, DB::table('email_sends')->count());
    }

    public function test_purchase_template_edits_are_local_and_survive_reminder_saves(): void
    {
        $admin = $this->user(['role' => 'admin', 'email_verified_at' => now()]);
        $settings = Reminders::settings();
        $fields = \App\Services\PurchaseThanks::fields($settings, 'en');
        $fields[0] = 'Thanks for buying {credits_added} credits';
        $texts = [];
        foreach (Reminders::TYPES as $type) {
            $texts[$type] = EmailExamples::fields($settings, $type, 'en');
        }
        $form = ['cap' => 50, 'language' => 'en', 'texts' => $texts];
        $this->actingAs($admin)->post(route('admin.email.save'), $form + ['save_purchase' => 1, 'purchase' => $fields])->assertSessionHasNoErrors();
        $this->post(route('admin.email.save'), $form)->assertSessionHasNoErrors();
        foreach (array_keys(config('interface.locales')) as $lang) {
            $sample = EmailExamples::example($admin, Reminders::settings(), 'purchase-thanks', $lang);
            $html = $sample->render();
            self::assertSame(4, substr_count($html, '/help/'));
            self::assertStringContainsString('/help/creating-songs/paste-your-poem', $html);
            self::assertStringContainsString('/help/creating-songs/birthday-song', $html);
            self::assertStringNotContainsString('help.articles.', $html);
            self::assertStringNotContainsString('ui.create.', $html);
            self::assertStringContainsString(e(__('purchase.welcome', [], $lang)), $html);
            self::assertSame($lang === 'en', str_contains($sample->subject, 'Thanks for buying 20 credits'));
        }
    }

    public function test_admin_email_numbers_exclude_tests_and_group_by_sent_date(): void
    {
        $admin = $this->user(['role' => 'admin', 'email_verified_at' => now()]);
        foreach ([0, 2, 9, 34, 0] as $i => $age) {
            $sent = now()->subDays($age);
            DB::table('email_sends')->insert([
                'id' => Str::uuid(), 'user_id' => $admin->id, 'reference' => (string) $i,
                'type' => $i === 4 ? 'preview' : 'first_song',
                'recipient' => Reminders::hash($admin->email),
                'reserved_at' => $sent, 'sent_at' => $sent, 'delivered_at' => $sent,
                'opened_at' => $i === 1 ? null : $sent,
                'clicked_at' => $i > 1 ? $sent : null,
                'unsubscribed_at' => $i === 2 ? now() : null,
            ]);
        }
        $response = $this->actingAs($admin)->get(route('admin.email'))->assertOk();
        $response->assertSee('Shared by the 3 marketing reminders. Unfinished purchase goes first. Vital account emails are never limited.')
            ->assertSee('Sent today 1')->assertSee('Sent today 0');
        $response->assertViewHas('summary', ['today' => 1, 'opened' => '50%', 'clicked' => '0%', 'unsubscribed' => 1]);
        $stats = $response->viewData('stats');
        $this->assertSame(['first_song'], $stats->keys()->all());
        $this->assertSame(2, $stats['first_song']->sent_7);
        $this->assertSame(3, $stats['first_song']->sent_30);
        $this->assertSame(4, $stats['first_song']->sent_all);
        $this->assertSame(1, $stats['first_song']->clicked_30);
        $response->assertSee('Purchase thank-you')->assertSee('data-editor="purchase-thanks"', false);
        $this->assertSame(12, substr_count($response->getContent(), 'class="em-row" type="button" data-select="'));
        Mail::assertNothingSent();
    }

    public function test_admin_email_and_preferences_smoke(): void
    {
        $admin = $this->user(['preferred_language' => 'en', 'interface_language' => 'en', 'role' => 'admin', 'email_verified_at' => now()]);
        $this->actingAs($admin)->get(route('admin.email'))->assertOk()->assertSee('name="cap"', false);
        $texts = [];
        foreach (Reminders::TYPES as $type) {
            $texts[$type] = __("reminders.$type", [], 'ps');
        }
        $form = ['cap' => 200, 'language' => 'ps', 'texts' => $texts, 'enabled' => ['first_song'], 'address' => 'Sample Street 12', 'sending_enabled' => 1];
        $this->post(route('admin.email.save'), $form)->assertSessionHasErrors('sending_enabled');
        $this->post(route('admin.email.save'), $form + ['preview' => 'first_song'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse((bool) Reminders::settings()->sending_enabled);
        Mail::assertSent(ReminderMail::class, fn ($mail) => $mail->hasTo($admin->email));
        $this->user(['email_verified_at' => now()])->forceFill(['interface_language' => 'ps'])->save();
        $this->artisan('reminders:queue')->assertSuccessful();
        $this->assertNull(Reminders::settings()->cutoff);
        Mail::assertSent(ReminderMail::class, 1);
        $this->post(route('admin.email.save'), $form)->assertSessionHasNoErrors();
        $this->assertTrue((bool) Reminders::settings()->sending_enabled);
        $this->artisan('reminders:queue')->assertSuccessful();
        $this->artisan('reminders:queue')->assertSuccessful();
        $this->assertDatabaseCount('email_sends', 2);
        Mail::assertSent(ReminderMail::class, 2);
        $url = URL::signedRoute('reminders.preferences', ['id' => DB::table('email_sends')->where('type', 'first_song')->value('id'), 'lang' => 'ps']);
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

    public function test_guest_can_stop_reminders_from_each_signed_footer(): void
    {
        foreach (Reminders::TYPES as $type) {
            $user = $this->user(['credit_balance' => 20])->forceFill(['interface_language' => 'ps']);
            $user->save();
            $id = (string) Str::uuid();
            DB::table('email_sends')->insert([
                'id' => $id, 'user_id' => $user->id, 'type' => $type, 'reference' => 'signup',
                'recipient' => Reminders::hash($user->email), 'reserved_at' => now(),
            ]);
            $mail = EmailExamples::reminder($user, Reminders::settings(), $type, 'ps', $id, false);
            $this->assertGuest();
            $this->get($mail->contentData['unsubscribe'])->assertOk();
            $this->assertFalse(Reminders::blocked($user));
            $this->assertStringContainsString(e($mail->contentData['stop']), $mail->render());
            $this->get($mail->contentData['stop'])->assertOk()->assertSee(__('reminders.off', [], 'ps'));
            $this->assertTrue(Reminders::blocked($user));
        }
    }

    public function test_first_song_cap_and_exclusions(): void
    {
        DB::table('reminder_settings')->update(['sending_enabled' => true]);
        $this->user(['email_verified_at' => now(), 'is_test' => true]);
        $this->user(['email_verified_at' => now(), 'created_at' => now()->subDays(31)]);
        $this->user(['email_verified_at' => now(), 'email' => 'test123@inbox.test']);
        $this->user(['email_verified_at' => now(), 'email' => 'someone@invalid.test']);
        $this->user(['email_verified_at' => now(), 'created_at' => now()->subHours(23)]);
        $this->user(['email_verified_at' => now(), 'last_country' => 'NZ', 'is_active' => false]);
        $this->user(['email_verified_at' => now(), 'created_at'=>now()->subHours(47)]);
        $this->artisan('reminders:queue');
        Mail::assertNothingSent();
        $this->assertDatabaseHas('email_suppressions', ['identity' => Reminders::hash('someone@invalid.test'), 'reason' => 'failed_mx']);
        $u = $this->user(['email_verified_at' => now(), 'credit_balance' => 20]);
        $u->creditTransactions()->create(['reason' => 'signup_bonus', 'amount' => 20, 'type' => 'credit']);
        DB::table('reminder_settings')->update(['cap' => 1]);
        $this->artisan('reminders:queue');
        $this->assertDatabaseHas('email_sends', ['user_id' => $u->id, 'type' => 'first_song']);
        $this->user();
        $this->artisan('reminders:queue');
        Mail::assertSent(ReminderMail::class, 1);
    }

    public function test_only_confirmed_rate_rejection_frees_a_slot_without_reselecting_the_recipient(): void
    {
        DB::table('reminder_settings')->update(['sending_enabled' => true, 'cap' => 100]);
        $service = app(Reminders::class);
        \Illuminate\Support\Sleep::fake();
        $transport = \Mockery::mock();
        Mail::swap($transport);
        $transport->shouldReceive('mailer')->andReturnSelf();
        $transport->shouldReceive('to')->andReturnSelf();
        $transport->shouldReceive('send')->once()->andThrow(new ErrorException(['message' => 'limited', 'name' => 'rate_limit_exceeded']));
        $transport->shouldReceive('send')->once()->andThrow(new \RuntimeException('unknown'));
        foreach ([100, 99] as $slots) {
            $user = $this->user(['email_verified_at' => now()]);
            $job = new SendReminder($user->id, 'first_song', 'signup', Reminders::hash($user->email));
            try {
                $job->handle($service);
                self::fail('Expected a transport failure');
            } catch (\RuntimeException $error) {
                self::assertSame('Reminder transport failed', $error->getMessage());
            }
            self::assertSame($slots, $service->remainingSlots(Reminders::settings(), now())[0]);
            self::assertNull($service->reserve($job));
        }
        \Illuminate\Support\Sleep::assertSleptTimes(2);
        \Illuminate\Support\Sleep::fake(false);
    }

    public function test_queued_worker_rechecks_consent_identity_and_limits(): void
    {
        DB::table('reminder_settings')->update(['sending_enabled' => true]);
        $u = $this->user(['email_verified_at' => now()]);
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
        $v = $this->user(['email_verified_at' => now()]);
        $job = new SendReminder($v->id, 'first_song', 'signup', Reminders::hash($v->email));
        $job->handle($service);
        $job->handle($service);
        Mail::assertSent(ReminderMail::class, 1);
        $v->forceFill(['email_verified_at' => now(), 'credit_balance' => 20])->save();
        $v->creditTransactions()->create(['reason' => 'signup_bonus', 'amount' => 20, 'type' => 'credit']);
        DB::table('reminder_settings')->update(['enabled' => json_encode(Reminders::TYPES)]);
        $v->forceFill(['created_at' => now()->subDays(45), 'email_verified_at' => now()->subDays(44)])->save();
        $next = new SendReminder($v->id, 'we_miss_you', 'away', Reminders::hash($v->email));
        $this->travel(2)->days();
        $next->handle($service);
        Mail::assertSent(ReminderMail::class, 1);
        $this->travel(1)->day();
        $next->handle($service);
        Mail::assertSent(ReminderMail::class, 2);
    }

    public function test_signed_hard_or_two_distinct_transient_bounces_stop_transport_only_to_that_address(): void
    {
        $key = random_bytes(32);
        config(['services.resend.webhook_secret' => 'whsec_'.base64_encode($key)]);
        $event = function ($email, $kind, $type = 'email.bounced', $suffix = '') use ($key) {
            $data = ['type' => $type, 'data' => ['email_id' => 'fixture-'.$kind.$suffix, 'to' => (array) $email, 'bounce' => ['type' => $kind]]];
            $stamp = time();
            $signature = base64_encode(hash_hmac('sha256', "evt.$stamp.".json_encode($data), $key, true));
            $this->postJson('/webhooks/resend', $data, ['svix-id' => 'evt', 'svix-timestamp' => (string) $stamp, 'svix-signature' => 'v1,'.$signature])->assertNoContent();
        };
        $bad = 'dead@inbox.test';
        $good = 'good@inbox.test';
        $event($good, 'Transient');
        $event($good, 'Temporary');
        $event($good, 'Permanent', 'email.delivery_delayed');
        $event([$good, $bad], 'Permanent');
        $this->assertSame(0, \App\Services\MailReputation::countUndeliverable());
        $event(strtoupper($bad), 'Permanent');
        $event($bad, 'Permanent');
        $event($bad, 'Transient');
        $this->assertSame(1, \App\Services\MailReputation::countUndeliverable());
        $this->assertTrue(\App\Services\MailReputation::undeliverable($bad));
        $this->assertFalse(\App\Services\MailReputation::undeliverable($good));
        $transport = new \Illuminate\Mail\Transport\ArrayTransport;
        $mailer = new \Illuminate\Mail\Mailer('array', app('view'), $transport, app('events'));
        $mailer->raw('fixture', fn ($m) => $m->from('sender@inbox.test')->to($bad));
        $this->assertCount(0, $transport->messages());
        $mailer->raw('fixture', fn ($m) => $m->from('sender@inbox.test')->to([$bad, $good])->cc($bad)->bcc($bad));
        $envelope = $transport->messages()->sole()->getEnvelope();
        $this->assertSame([$good], array_map(fn ($a) => $a->getAddress(), $envelope->getRecipients()));
        $this->actingAs($this->user(['role'=>'admin','email_verified_at'=>now()]))->get(route('admin.email'))
            ->assertOk()->assertSee('Undeliverable addresses')->assertSee('dir="ltr">1</bdi>', false);

        $user = $this->user(['email' => $good]);
        $event($good, 'Transient'); // Same message, retried webhook.
        self::assertFalse(\App\Services\MailReputation::undeliverable($good));
        $mailer->raw('fixture', fn ($m) => $m->from('sender@inbox.test')->to($good));
        self::assertCount(2, $transport->messages());
        $event(strtoupper($good), 'Transient', 'email.bounced', '-second');
        self::assertTrue(\App\Services\MailReputation::undeliverable($good));
        $mailer->raw('fixture', fn ($m) => $m->from('sender@inbox.test')->to($good));
        self::assertCount(2, $transport->messages());
        \Illuminate\Support\Facades\Notification::fake();
        $user->sendPasswordResetNotification('fixture');
        $this->actingAs($user)->post(route('verification.send'))->assertRedirect(route('verification.notice'));
        \Illuminate\Support\Facades\Notification::assertNothingSent();
        $user->markEmailAsVerified();
        $this->get(route('account'))->assertOk()->assertSee('#account-email', false);
    }

    public function test_welcome_requires_a_committed_verification_and_a_deliverable_current_address(): void
    {
        $user = $this->user();
        $user->forceFill(['signup_bonus_status' => 'pending'])->save();
        $service = app(\App\Services\SignupBonusService::class);
        $service->grant($user);
        Mail::assertNothingSent();
        DB::beginTransaction();
        try {
            $user->markEmailAsVerified();
            $service->grant($user);
            Mail::assertNothingSent();
        } finally {
            DB::rollBack();
        }
        self::assertNull($user->fresh()->email_verified_at);
        Mail::assertNothingSent();

        $user->refresh()->markEmailAsVerified();
        \App\Services\MailReputation::suppress($user->email, 'email.bounced', true);
        $service->grant($user);
        Mail::assertNothingSent();
        $mail = new \App\Mail\WelcomeMail($user, 0);
        $user->fresh()->forceFill(['email' => 'replacement@inbox.test', 'email_verified_at' => null])->save();
        self::assertNull($mail->send(app('mailer')));
    }

    public function test_signup_checks_domain_without_rejecting_real_implicit_mx_or_temporary_dns_failure(): void
    {
        $resolver = new class extends ReminderAddress
        {
            protected function records(string $domain, int $type): array|false
            {
                return match ($domain) {
                    'mailable.test' => [['target' => 'mx.mailable.test.']],
                    'slow.test' => false,
                    'direct.test' => $type === DNS_MX ? [] : [['ip' => '192.0.2.1']],
                    'null.test' => [['target' => '.']],
                    default => [],
                };
            }
        };
        foreach (['mailable.test', 'slow.test', 'direct.test'] as $host) {
            self::assertSame($host === 'direct.test', $resolver->checkSignup('a@'.$host, '192.0.2.2'));
        }
        foreach (['null.test', 'missing.test'] as $host) {
            try {
                $resolver->checkDomain('a@'.$host);
                self::fail('Missing mail-domain warning');
            } catch (\Illuminate\Validation\ValidationException $error) {
                self::assertSame([__('reminders.invalid_domain')], $error->errors()['email']);
            }
        }
        $this->get(route('register'))->assertOk()->assertSee('Did you mean')
            ->assertSee(['gim.com', 'gmial.com', 'gmai.com', 'hotmial.com', 'yaho.com', 'outlok.com']);
    }

    public function test_implicit_mx_warns_on_screen_and_allows_confirmation(): void
    {
        $this->app->instance(ReminderAddress::class, new class extends ReminderAddress
        {
            protected function records(string $domain, int $type): array|false
            {
                return $type === DNS_MX ? [] : [['ip' => '192.0.2.1']];
            }
        });
        $this->mock(\App\Services\TurnstileVerifier::class)->shouldReceive('passes')->once()->andReturn(true);
        \Illuminate\Support\Facades\Notification::fake();
        DB::table('admin_settings')->updateOrInsert(['key' => 'email_verification_enabled'],
            ['value' => '1', 'cast' => 'bool', 'label' => 'Verify']);
        $this->post(route('register.store'), [
            'name' => 'Example', 'email' => 'signup@direct.test',
            'password' => 'test-only-pass', 'password_confirmation' => 'test-only-pass',
        ])->assertSessionHasNoErrors()->assertRedirect(route('verification.notice'))->assertSessionHas('warning');
        $this->get(route('verification.notice'))->assertOk()->assertSeeText(__('reminders.invalid_domain'));
        \Illuminate\Support\Facades\Notification::assertSentTo(User::sole(), VerifyEmail::class);
        Mail::assertNothingSent();
    }

    public function test_unverified_accounts_never_receive_inactivity_or_checkout_campaigns(): void
    {
        DB::table('reminder_settings')->update(['sending_enabled' => true, 'address' => 'Example Street',
            'enabled' => json_encode(['unfinished_purchase', 'we_miss_you'])]);
        $this->user(['created_at' => now()->subDays(45), 'credit_balance' => 10]);
        $buyer = $this->user();
        DB::table('payment_orders')->insert(['id' => Str::uuid(), 'user_id' => $buyer->id, 'amount_cents' => 100,
            'stripe_payment_intent_id' => Str::uuid(), 'status' => 'pending', 'created_at' => now()->subDays(2)]);
        $this->artisan('reminders:queue')->assertSuccessful();
        Mail::assertNothingSent();
        $this->assertDatabaseCount('email_sends', 0);
    }

    public function test_dead_unverified_login_and_resend_recover_using_only_the_new_address(): void
    {
        $user = $this->user(['password'=>bcrypt('example-password')]);
        \App\Services\MailReputation::suppress($user->email, 'email.bounced', true);
        \Illuminate\Support\Facades\Notification::fake();
        $this->post(route('login.store'), ['email'=>$user->email, 'password'=>'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post(route('login.store'), ['email'=>$user->email, 'password'=>'example-password'])->assertRedirect(route('verification.notice'));
        $this->post(route('verification.send'))->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk()->assertSee('name="corrected_email"', false);
        app(\App\Services\LanguageService::class)->setInterfaceEnabled('ps', true);
        $this->get(route('verification.notice'), ['X-Confirmation-Status' => '1'])
            ->assertNoContent()->assertHeader('X-Correct-Address', '1');
        $this->get(route('verification.notice'))->assertSee(__('confirmation.missing', [], 'ps'));
        $other = $this->user();
        $this->post(route('verification.send'), ['corrected_email'=>$other->email])->assertSessionHasErrors('corrected_email');
        \Illuminate\Support\Facades\Notification::assertNothingSent();
        $this->post(route('verification.send'), ['corrected_email'=>'fixed@inbox.test', 'name'=>'not allowed'])->assertSessionHas('success');
        $this->assertSame('fixed@inbox.test', $user->fresh()->email);
        $this->assertSame($user->name, $user->fresh()->name);
        $this->assertNull($user->fresh()->email_verified_at);
        \Illuminate\Support\Facades\Notification::assertSentTo($user, VerifyEmail::class,
            fn ($notice,$channels,$recipient) => $recipient->email === 'fixed@inbox.test');
        $this->post(route('verification.send'), ['corrected_email'=>'second@inbox.test']);
        $this->assertSame('fixed@inbox.test', $user->fresh()->email);
        foreach (array_keys(config('interface.locales')) as $locale) {
            $this->assertTrue(\Illuminate\Support\Facades\Lang::hasForLocale('reminders.undeliverable', $locale));
            $this->assertTrue(\Illuminate\Support\Facades\Lang::hasForLocale('reminders.corrected_email', $locale));
        }
    }

    public function test_restricted_password_login_can_correct_without_gaining_a_session(): void
    {
        $user = $this->user(['password'=>bcrypt('example-password')]);
        \App\Services\MailReputation::suppress($user->email, 'email.bounced', true);
        \Illuminate\Support\Facades\Notification::fake();
        foreach (['email_verification_enabled'=>true,'email_verification_allow_existing_login'=>false,
            'email_verification_activated_at'=>now()->subDay()->toIso8601String()] as $key=>$setting) {
            cache()->put('admin_setting:'.$key, $setting);
        }
        $credentials = ['email'=>$user->email,'password'=>'example-password'];
        $this->from('/login')->post('/login', $credentials)->assertSessionHas('correct_address');
        $this->assertGuest();
        $this->get('/login')->assertOk()->assertSee('name="corrected_email"', false);
        $this->from('/login')->post('/login', $credentials + ['corrected_email'=>'fixed@inbox.test'])->assertSessionHas('success');
        $this->assertGuest();
        $this->assertSame('fixed@inbox.test', $user->fresh()->email);
        \Illuminate\Support\Facades\Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_signed_events_suppress_and_count_once(): void
    {
        DB::table('reminder_settings')->update(['sending_enabled' => true]);
        $u = $this->user(['email_verified_at' => now()]);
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
        $settings->update(['address' => null, 'enabled' => json_encode(['unfinished_purchase', 'we_miss_you'])]);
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
        $paid = $this->user(['email_verified_at' => now()]);
        DB::table('payment_orders')->insert(['id' => Str::uuid(), 'user_id' => $paid->id, 'amount_cents' => 100, 'stripe_payment_intent_id' => Str::uuid(), 'status' => 'paid', 'paid_at' => now(), 'created_at' => now()->subDay()]);
        $this->artisan('reminders:queue');
        $this->assertDatabaseMissing('email_sends', ['user_id' => $paid->id]);
        $this->travel(9)->days();
        $this->artisan('reminders:queue');
        // A second checkout never earns a second reminder.
        Mail::assertSent(ReminderMail::class, 1);
        $this->travel(21)->days();
        $this->artisan('reminders:queue');
        $this->assertDatabaseHas('email_sends', ['type' => 'we_miss_you','user_id'=>$u->id]);
        Mail::assertSent(ReminderMail::class, 2);
    }

    public function test_signup_domain_and_shared_ip_checks(): void
    {
        $this->mock(\App\Services\TurnstileVerifier::class)->shouldReceive('passes')->andReturn(true);
        foreach (['invalid.test', 'Mailinator.com', 'sub.yopmail.com'] as $domain) {
            $this->post(route('register.store'), [
                'name' => 'Signup', 'email' => 'person@'.$domain,
                'password' => 'Test-pass-23', 'password_confirmation' => 'Test-pass-23',
            ])->assertSessionHasErrors(['email' => __('reminders.invalid_domain')]);
        }
        $this->assertDatabaseCount('users', 0);
        $addresses = new class extends ReminderAddress
        {
            protected function hasMx(string $domain): bool
            {
                return true;
            }
        };
        foreach (['gmail.com', 'outlook.com', 'yahoo.com', 'hotmail.com', 'icloud.com', 'live.com'] as $domain) {
            $addresses->checkSignup('person@'.$domain, '192.0.2.1');
        }
        $addresses->checkSignup('other@gmail.com', '192.0.2.2');
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $addresses->checkSignup('other@gmail.com', '192.0.2.1');
    }

    public function test_marketing_reputation_pauses_only_above_threshold_and_on_any_complaint(): void
    {
        $owner = $this->user(['role' => 'admin']);
        $guard = app(\App\Services\MailReputation::class);
        DB::table('reminder_settings')->update(['sending_enabled' => true]);
        for ($i = 0; $i < 100; $i++) {
            $guard->record("message-$i", 'email.sent', null, 'Shrang <hello@example.test>');
        }
        foreach ([1, 2, 3, 3] as $i) {
            $guard->record("message-$i", 'email.bounced');
        }
        $this->assertTrue((bool) Reminders::settings()->sending_enabled);
        $this->assertSame(['value' => '3.00%', 'color' => 'amber'], $guard->metrics()['bounce_rate']);
        Mail::assertNothingQueued();
        $guard->record('message-4', 'email.bounced');
        $guard->record('message-4', 'email.bounced');
        $this->assertFalse((bool) Reminders::settings()->sending_enabled);
        Mail::assertSent(ShrangTransactionalMail::class, 1);
        Mail::assertSent(ShrangTransactionalMail::class, fn ($mail) => $mail->hasTo($owner->email));
        $this->travel(8)->days();
        $this->assertFalse($guard->unsafe());
        $this->assertFalse((bool) Reminders::settings()->sending_enabled);
        DB::table('reminder_settings')->update(['sending_enabled' => true]);
        $guard->record('other', 'email.complained', null, 'Shrang <hello@example.test>');
        $guard->record('other', 'email.sent');
        $guard->record('other', 'email.complained');
        $this->assertSame('red', $guard->metrics()['complaint_rate']['color']);
        $this->assertFalse((bool) Reminders::settings()->sending_enabled);
        Mail::assertSent(ShrangTransactionalMail::class, 2);
    }

    public function test_worker_enforces_rolling_signup_limit(): void
    {
        $this->assertSame(50, (int) Reminders::settings()->cap);
        DB::table('reminder_settings')->update(['sending_enabled' => true]);
        $u = $this->user(['email_verified_at' => now(), 'created_at' => now()->subDays(30)]);
        Queue::fake();
        $this->artisan('reminders:queue');
        Queue::assertPushed(SendReminder::class, 1);
        $this->travel(1)->second();
        Queue::pushed(SendReminder::class)->first()->handle(app(Reminders::class));
        Mail::assertNothingSent();
    }

    public function test_all_locales_have_copy(): void
    {
        foreach (config('interface.locales') as $lang => $profile) {
            $copy = require resource_path("lang/$lang/reminders.php");
            foreach (Reminders::TYPES as $type) {
                $this->assertCount(3, $copy[$type]);
            }
            $this->assertSame(in_array($lang, ['ps', 'fa', 'fa-ir', 'ar', 'ur']) ? 'rtl' : 'ltr', $profile['direction']);
        }
    }

    public function test_reminder_signs_for_current_address_at_send_time_after_original_expired(): void
    {
        config(['auth.verification.expire' => 60]);
        $u = $this->user();
        DB::table('reminder_settings')->update(['sending_enabled' => true, 'cutoff' => now()->subDays(30)]);
        $original = (new VerifyEmail)->toMail($u)->templateData['actionUrl'];
        $job = new SendReminder($u->id, 'verify_reminder', 'signup', Reminders::hash($u->email));
        $this->travel(1)->day();
        $this->assertFalse(URL::hasValidSignature(Request::create($original)));
        $job->handle(app(Reminders::class));
        Mail::assertNothingSent();
        $mail = EmailExamples::reminder($u, Reminders::settings(), 'verify_reminder', 'ps', (string) Str::uuid(), false);
        $action = $mail->contentData['action'];
        $request = Request::create($action);
        $this->assertTrue(URL::hasValidSignature($request));
        $this->assertSame(now()->addHour()->timestamp, (int) $request->query('expires'));
        $this->assertSame('email/verify/'.$u->id.'/'.sha1($u->email), $request->path());
        $this->assertSame(2, substr_count($mail->render(), 'href="'.e($action).'"'));
        $this->assertStringNotContainsString('20 free credits', $mail->render());
        $this->travel(61)->minutes();
        $this->assertFalse(URL::hasValidSignature($request));
    }

    public function test_one_multiline_address_serves_all_public_pages_without_changing_reminders(): void
    {
        $admin = $this->user(['role' => 'admin', 'email_verified_at' => now()]);
        $this->actingAs($admin)->get(route('admin.email'))->assertOk()->assertSee('Postal address')
            ->assertSee('name="address" rows="4"', false);
        $before = Reminders::settings();
        $address = "Shrang\n10 Sample Blvd\nSuite 100 #123\nTest City, VA 00000";
        $texts = [];
        foreach (Reminders::TYPES as $type) {
            $texts[$type] = __("reminders.$type", [], 'en');
        }
        $this->post(route('admin.email.save'), [
            'cap' => $before->cap, 'enabled' => $before->enabled, 'texts' => $texts,
            'language' => 'en', 'address' => $address,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $saved = Reminders::settings();
        $this->assertSame($address, $saved->address);
        $this->assertSame($before->cap, $saved->cap);
        $this->assertSame($before->enabled, $saved->enabled);
        $this->assertFalse((bool) $saved->sending_enabled);
        $this->assertEmpty(array_intersect(['unfinished_purchase', 'we_miss_you'], $saved->enabled));
        $this->app['auth']->forgetGuards();

        foreach (array_keys(config('interface.locales')) as $lang) {
            if ($lang !== 'en') {
                app(\App\Services\LanguageService::class)->setInterfaceEnabled($lang, true);
            }
            foreach ([false, true] as $live) {
                app(\App\Services\AdminSettingsService::class)->set(\App\Services\LegalSettings::LIVE, (int) $live);
                foreach (['terms', 'privacy', 'support'] as $page) {
                    $html = $this->get(\App\Services\InterfaceLinks::route($page, locale: $lang))
                        ->assertOk()->assertSee(__('reminders.address', [], $lang))
                        ->assertSee('data-postal-address dir="ltr"', false)
                        ->assertSee(nl2br(e($address), false), false)->getContent();
                    $this->assertSame(1, substr_count($html, 'Suite 100 #123'));
                }
            }
        }
        Mail::assertNothingSent();
    }

    public function test_every_user_template_is_localized_and_personalized(): void
    {
        $admin = $this->user(['role' => 'admin', 'name' => 'Sam <Test>']);
        $address = "Shrang\n10 Sample Blvd\nSuite 100 #123\nTest <City>, VA 00000";
        DB::table('reminder_settings')->where('id', 1)->update(['address' => $address]);
        $s = Reminders::settings();
        foreach (config('interface.locales') as $lang => $profile) {
            foreach ([...Reminders::TYPES, ...array_keys(EmailExamples::ACCOUNT)] as $type) {
                $mail = EmailExamples::example($admin, $s, $type, $lang, (string) Str::uuid());
                $html = $mail->render();
                if ($type === 'verify-email') {
                    $this->assertStringNotContainsString('data-postal-address', $html);
                    $this->assertStringNotContainsString('shrang.com</a>', $html);
                    $this->assertStringContainsString(__('confirmation.ignore', [], $lang), $html);
                } else {
                    $this->assertSame(1, substr_count($html, 'data-postal-address dir="ltr"'));
                    $this->assertSame(1, substr_count($html, nl2br(e($address), false)));
                    $this->assertStringNotContainsString('<City>', $html);
                    $this->assertLessThan(strpos($html, 'data-postal-address'), strpos($html, 'shrang.com</a>'));
                }
                $this->assertStringContainsString('lang="'.$lang.'" dir="'.$profile['direction'].'"', $html);
                $this->assertStringContainsString('alt="Shrang"', $html);
                $this->assertStringContainsString($profile['brand'], $html);
                $this->assertSame($type !== 'verify-email', str_contains($html, e(__('pages.mail.mail_signature', [], $lang))));
                $this->assertStringNotContainsString('<Test>', $html);
                $this->assertStringNotContainsString('{name}', $html);
                $this->assertStringNotContainsString('{credits}', $html);
                $this->assertSame(in_array($type, Reminders::TYPES), str_contains($html, '/email/preferences/'));
                $this->assertSame(in_array($type, Reminders::TYPES), str_contains($html, 'data-reminder-links'));
                if (in_array($type, Reminders::TYPES)) {
                    $this->assertSame(1, substr_count($html, 'data-mail-button'));
                    $this->assertGreaterThan(strpos($html, 'data-postal-address'), strpos($html, 'data-reminder-links'));
                    $footer = explode('</p>', explode('data-reminder-links', $html)[1])[0];
                    $this->assertStringContainsString('font-size:12px', $footer);
                    $this->assertStringContainsString('text-align:center', $footer);
                    $this->assertStringContainsString('white-space:nowrap', $footer);
                    $this->assertDoesNotMatchRegularExpression('/background|padding|<br|<button/i', $footer);
                    $this->assertSame(2, substr_count($footer, '<a '));
                    $this->assertStringContainsString(e($mail->contentData['stop']), $footer);
                    $this->assertStringContainsString(e($mail->contentData['unsubscribe']), $footer);
                    $this->assertStringContainsString(e(__('reminders.stop', [], $lang)), $footer);
                    $this->assertStringContainsString('·', $footer);
                    $this->assertStringContainsString(e(__('reminders.footer_settings', [], $lang)), $footer);
                    $this->assertSame('<'.$mail->contentData['unsubscribe'].'>', $mail->headers()->text['List-Unsubscribe']);
                    $this->assertSame('List-Unsubscribe=One-Click', $mail->headers()->text['List-Unsubscribe-Post']);
                    $fields = EmailExamples::fields($s, $type, $lang);
                    [$title,$body] = EmailExamples::personalize($fields, $type, $lang, '', 47);
                    $this->assertStringStartsWith(__('reminders.anonymous', [], $lang), $body);
                    $this->assertStringNotContainsString('{name}', $title);
                    if ($type === 'we_miss_you') {
                        $this->assertStringContainsString('47', $body);
                    }
                }
            }
        }
    }

    public function test_admin_test_status_is_private_and_accounts_use_sample_data(): void
    {
        $admin = $this->user(['role' => 'admin', 'email_verified_at' => now()]);
        $this->actingAs($admin);
        $texts = [];
        foreach (Reminders::TYPES as $type) {
            $texts[$type] = __("reminders.$type", [], 'en');
        }
        $response = $this->post(route('admin.email.save'), ['cap' => 200, 'language' => 'en', 'texts' => $texts, 'preview' => 'reset-password']);
        $response->assertSessionHasNoErrors();
        parse_str(parse_url($response->headers->get('Location'), PHP_URL_QUERY), $parts);
        $url = route('admin.email.result', $parts['test']);
        $this->getJson($url)->assertOk()->assertJson(['ok' => true, 'message' => 'Sent to '.$admin->email]);
        Mail::assertSent(ShrangTransactionalMail::class, fn ($m) => $m->hasTo($admin->email) && ! str_contains($m->render(), '/reset-password/'));
        $this->actingAs($this->user(['role' => 'admin', 'email_verified_at' => now()]))->getJson($url)->assertNotFound();
        $this->actingAs($admin);
        $failed = new SendReminder($admin->id, 'welcome', $parts['test'], Reminders::hash($admin->email), true, 'en');
        $failed->failed(new ErrorException(['message' => 'private details', 'name' => 'rate_limit_exceeded']));
        $this->getJson($url)->assertJson(['ok' => false])->assertSee('rate_limit_exceeded')->assertDontSee('private details');
        $this->assertFalse((bool) Reminders::settings()->sending_enabled);
    }

    public function test_newest_first_within_type_including_overnight_and_after_cutoff(): void
    {
        $this->travelTo(now()->setTime(19,0));
        DB::table('reminder_settings')->update(['sending_enabled'=>true,'cap'=>1]);
        $old=$this->user(['email_verified_at' => now(), 'created_at'=>now()->subDays(29),'last_country'=>'GB']);
        $next=$this->user(['email_verified_at' => now(), 'last_country'=>'GB']);
        $new=$this->user(['email_verified_at' => now(), 'created_at'=>now()->subHours(49),'last_country'=>'JP']);
        $this->artisan('reminders:queue');
        $this->assertDatabaseHas('email_sends',['user_id'=>$new->id,'type'=>'first_song']);
        $this->assertDatabaseMissing('email_sends',['user_id'=>$old->id]);
        $this->assertSame(2,app(Reminders::class)->report(true)['first_song']['eligible']);
        DB::table('email_suppressions')->insert(['identity'=>Reminders::hash($old->email),'reason'=>'email.suppressed','created_at'=>now()]);
        $this->assertSame(1,app(Reminders::class)->report(true)['first_song']['eligible']);
        DB::table('reminder_settings')->update(['cutoff'=>now()->subDays(31),'cap'=>200]);
        $this->artisan('reminders:queue');
        Mail::assertSent(ReminderMail::class, 2);
        $this->assertDatabaseHas('email_sends', ['user_id' => $next->id]);
        $this->assertArrayNotHasKey('hours', app(Reminders::class)->report()['first_song']['skipped']);
    }

    private function waitingBuyer(): void
    {
        $buyer = $this->user(['created_at' => now()->subDays(40), 'email_verified_at' => now()]);
        DB::table('payment_orders')->insert(['id' => Str::uuid(), 'user_id' => $buyer->id, 'amount_cents' => 100,
            'stripe_payment_intent_id' => Str::uuid(), 'status' => 'pending', 'created_at' => now()->subDay()]);
    }

    public function test_stalled_alert_respects_both_limits_but_not_a_missed_scan(): void
    {
        Queue::fake();
        $this->user(['role' => 'admin']);
        $this->user(['email_verified_at' => now()]);
        $this->user(['created_at' => now()->subDays(45), 'email_verified_at' => now()->subDays(44), 'credit_balance' => 10]);
        $this->waitingBuyer();
        DB::table('reminder_settings')->update(['sending_enabled' => true, 'cutoff' => now()->subDays(2),
            'cap' => 1, 'enabled' => json_encode(Reminders::TYPES)]);
        $health = app(\App\Services\ReminderHealth::class);
        $this->artisan('reminders:queue')->assertSuccessful();
        $job = Queue::pushed(SendReminder::class)->sole();
        $this->assertSame('unfinished_purchase', $job->type);
        $job->handle(app(Reminders::class));
        $health->check();
        Mail::assertNotSent(ShrangTransactionalMail::class);

        DB::table('reminder_settings')->update(['cap' => 10, 'enabled' => json_encode(['we_miss_you'])]);
        DB::table('admin_settings')->updateOrInsert(['key' => Reminders::MISS_YOU_CAP_KEY], ['value' => '0', 'cast' => 'int', 'label' => 'Limit']);
        $this->artisan('reminders:queue')->assertSuccessful();
        $health->check();
        Mail::assertNotSent(ShrangTransactionalMail::class);

        $this->travel(1)->hour();
        $health->check();
        Mail::assertSent(ShrangTransactionalMail::class, 1);
    }

    public function test_scheduler_age_and_stalled_alert(): void
    {
        $this->artisan('reminders:monitor')->assertSuccessful();
        $this->artisan('scheduler:health')->assertSuccessful();
        $this->travel(601)->seconds();
        $this->artisan('scheduler:health')->assertFailed();
        $this->user(['role'=>'admin']);
        $this->user(['email_verified_at' => now()]);
        DB::table('reminder_settings')->update(['sending_enabled'=>true,'cutoff'=>now()->subDays(2)]);
        Queue::fake();
        $this->artisan('reminders:queue')->assertSuccessful();
        app(\App\Services\ReminderHealth::class)->check();
        app(\App\Services\ReminderHealth::class)->check();
        Mail::assertSent(ShrangTransactionalMail::class,1);
    }

    public function test_location_priority_and_persistence(): void
    {
        $location=app(\App\Services\ReminderLocation::class);
        $user=$this->user(['last_country'=>null]);
        $this->assertSame('Asia/Kabul',$location->resolve($user));
        $this->assertSame('language',json_decode($user->fresh()->reminder_location_guess,true)['source']);
        $this->assertNull($user->fresh()->last_country);
        $user->forceFill(['last_country'=>'IR'])->save();
        $this->assertSame('Asia/Tehran',$location->resolve($user));
        $buyer=$this->user(['last_country'=>null]);
        DB::table('payment_orders')->insert(['id'=>Str::uuid(),'user_id'=>$buyer->id,'amount_cents'=>100,'status'=>'pending','created_at'=>now(),'stripe_response'=>json_encode(['checkout_context'=>['country'=>'SA']])]);
        $this->assertSame('Asia/Riyadh',$location->resolve($buyer));
    }

    public function test_reminder_language_prefers_interface_then_latest_completed_song_then_country(): void
    {
        $user = $this->user(['email_verified_at' => now(), 'last_country' => null, 'main_song_language' => 'ar']);
        $user->forceFill(['interface_language' => null, 'reminder_location_guess' => json_encode(['country' => 'PK'])])->save();
        $this->assertSame('ur', ReminderLanguage::forUser($user));
        $user->last_country = 'AF';
        $this->assertSame('ps', ReminderLanguage::forUser($user));
        $user->last_country = 'US';
        $this->assertSame('en', ReminderLanguage::forUser($user));

        foreach (['fa_af', 'fa_ir', 'ar'] as $index => $language) {
            $clip = (string) Str::uuid();
            DB::table('clips')->insert(['id' => $clip, 'slug' => $clip, 'title' => 'Sample', 'language' => $language, 'user_id' => $user->id]);
            DB::table('generation_jobs')->insert([
                'id' => Str::uuid(), 'clip_id' => $clip, 'user_id' => $user->id,
                'job_class' => \App\Jobs\GenerateSongJob::class, 'status' => $index === 2 ? 'failed' : 'done',
                'completed_at' => now()->subDays(3 - $index),
            ]);
            $this->assertSame($index === 0 ? 'fa' : 'fa-ir', ReminderLanguage::forUser($user));
        }
        $user->interface_language = 'unknown';
        $this->assertSame('fa-ir', ReminderLanguage::forUser($user));
        $user->interface_language = 'en';
        $this->assertSame('fa-ir', ReminderLanguage::forUser($user));
        $user->country_checked_on = now()->toDateString();
        $this->assertSame('en', ReminderLanguage::forUser($user));
        $user->forceFill(['interface_language' => 'ur', 'last_country' => 'GH'])->save();
        $user->forceFill(['created_at' => now()->subDays(45), 'email_verified_at' => now()->subDays(44), 'country_checked_on' => null, 'credit_balance' => 10])->save();
        DB::table('generation_jobs')->where('user_id', $user->id)->update(['created_at' => now()->subDays(40), 'completed_at' => now()->subDays(40)]);
        DB::table('reminder_settings')->update(['enabled' => json_encode(['we_miss_you'])]);
        DB::table('reminder_settings')->update(['sending_enabled' => true]);
        $this->travelTo(now()->setTime(10, 0));
        $this->artisan('reminders:queue');
        Mail::assertSent(ReminderMail::class, fn ($mail) => $mail->contentData['lang'] === 'ur'
            && str_contains($mail->contentData['unsubscribe'], 'lang=ur'));
    }

    public function test_legacy_english_is_not_evidence_of_site_use(): void
    {
        $user = $this->user(['preferred_language' => 'en', 'interface_language' => 'en', 'last_country' => null]);
        foreach (['AF' => 'ps', 'PK' => 'ur', 'IR' => 'fa-ir', 'AE' => 'ar', 'IN' => 'hi', 'US' => 'en'] as $country => $expected) {
            $user->reminder_location_guess = json_encode(['country' => $country]);
            $this->assertSame($expected, ReminderLanguage::forUser($user));
        }
        $user->last_country = 'PK';
        $user->signup_interface_language = 'en';
        $this->assertSame('en', ReminderLanguage::forUser($user));
        $user->signup_interface_language = null;
        $user->country_checked_on = now()->toDateString();
        $this->assertSame('en', ReminderLanguage::forUser($user));
        $user->interface_language = 'fa';
        $this->assertSame('fa', ReminderLanguage::forUser($user));
        $this->assertSame('en', $user->fresh()->interface_language);
    }

    public function test_away_limit_resets_at_utc_midnight_and_leaves_room_for_new_users(): void
    {
        $this->travelTo(now('UTC')->setTime(23, 50));
        DB::table('reminder_settings')->update(['sending_enabled' => true, 'cap' => 300,
            'address' => '123 Sample Street', 'enabled' => json_encode(Reminders::TYPES)]);
        $away = collect();
        for ($i = 0; $i < 21; $i++) {
            $away->push($this->user(['created_at' => now()->subDays(45), 'email_verified_at' => now()->subDays(44), 'credit_balance' => 10]));
        }
        Queue::fake();
        $service = app(Reminders::class);
        $service->schedule();
        $jobs = Queue::pushed(SendReminder::class);
        $this->assertCount(20, $jobs);
        foreach ($jobs as $job) {
            $job->handle($service);
        }
        $extra = $away->first(fn ($user) => ! $jobs->pluck('user')->contains($user->id));
        $late = new SendReminder($extra->id, 'we_miss_you', 'away', Reminders::hash($extra->email));
        $late->handle($service);
        Mail::assertSent(ReminderMail::class, 20);
        $this->assertSame(20, DB::table('email_sends')->where('type', 'we_miss_you')->count());

        $this->user(['email_verified_at' => now()]);
        $this->user(['email_verified_at' => now()]);
        Queue::fake();
        $service->schedule();
        $new = Queue::pushed(SendReminder::class);
        $this->assertSame(['first_song', 'first_song'], $new->pluck('type')->all());
        foreach ($new as $job) {
            $job->handle($service);
        }
        Mail::assertSent(ReminderMail::class, 22);
        $this->assertSame(300, (int) Reminders::settings()->cap);
        $this->travel(10)->minutes();
        $late->handle($service);
        Mail::assertSent(ReminderMail::class, 23);
    }

    public function test_admin_saves_away_limit_independently_of_daily_limit(): void
    {
        $admin = $this->user(['role' => 'admin', 'email_verified_at' => now()]);
        $this->actingAs($admin)->get(route('admin.email'))->assertOk()
            ->assertSeeText('Max per day:')->assertSee('name="we_miss_you_cap" value="20"', false);
        $texts = [];
        foreach (Reminders::TYPES as $type) {
            $texts[$type] = __("reminders.$type", [], 'en');
        }
        $form = ['cap' => 300, 'language' => 'en', 'texts' => $texts];
        $this->post(route('admin.email.save'), $form + ['we_miss_you_cap' => 21])->assertSessionHasErrors('we_miss_you_cap');
        $this->post(route('admin.email.save'), $form + ['we_miss_you_cap' => 7])->assertSessionHasNoErrors();
        $this->assertSame(7, Reminders::settings()->we_miss_you_cap);
        $this->assertSame(300, (int) Reminders::settings()->cap);
        $this->get(route('admin.email'))->assertOk()->assertSee('name="we_miss_you_cap" value="7"', false);
        Mail::assertNothingSent();
    }

    public function test_priority_and_shared_cap_survive_repeated_scans_and_duplicate_jobs(): void
    {
        $this->travelTo(now()->setTime(2, 0));
        DB::table('reminder_settings')->update(['sending_enabled' => true, 'cap' => 5,
            'address' => '123 Sample Street', 'enabled' => json_encode(Reminders::TYPES)]);
        $this->user(['email_verified_at' => now(), 'created_at' => now()->subDays(29)]);
        $this->user(['email_verified_at' => now()]);
        $this->waitingBuyer();
        for ($i = 0; $i < 20; $i++) {
            $away = $this->user(['created_at' => now()->subDays(45), 'email_verified_at' => now()->subDays(44), 'credit_balance' => 10]);
        }
        Queue::fake();
        $service = app(Reminders::class);
        $this->artisan('reminders:queue')->assertSuccessful();
        $this->artisan('reminders:queue')->assertSuccessful();
        $jobs = Queue::pushed(SendReminder::class);
        $this->assertSame(['unfinished_purchase', 'first_song', 'first_song', 'we_miss_you', 'we_miss_you'], $jobs->take(5)->pluck('type')->all());
        foreach ($jobs as $job) {
            $job->handle($service);
        }
        (new SendReminder($away->id, 'we_miss_you', 'away', Reminders::hash($away->email)))->handle($service);
        $service->schedule();
        Mail::assertSent(ReminderMail::class, 5);
        $this->assertDatabaseCount('email_sends', 5);
        $this->assertSame(5, DB::table('email_sends')->distinct()->count('user_id'));
    }

    public function test_vital_mail_ignores_full_cap_and_unsubscribe_and_never_uses_a_slot(): void
    {
        $user = $this->user();
        DB::table('reminder_settings')->update(['cap' => 1]);
        DB::table('email_sends')->insert(['id' => Str::uuid(), 'user_id' => $user->id, 'reference' => 'signup',
            'recipient' => Reminders::hash($user->email), 'type' => 'verify_reminder', 'reserved_at' => now(), 'sent_at' => now()]);
        DB::table('email_suppressions')->insert(['identity' => $user->id, 'reason' => 'unsubscribe', 'created_at' => now()]);
        $this->travelTo(now()->setTime(23, 0));
        Queue::fake();
        $notifications = [];
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Notifications\Events\NotificationSent::class,
            function ($event) use (&$notifications) {
                $notifications[] = $event->notification::class;
            });
        $user->sendEmailVerificationNotification();
        $user->sendPasswordResetNotification(Str::random(32));
        $user->notify(new \App\Notifications\ConfirmGoogleLogin('123456'));
        Mail::to($user)->send(new \App\Mail\WelcomeMail($user, 0));
        Mail::to($user)->send(new \App\Mail\AccountDeletedMail);
        Mail::to($user)->send(new \App\Mail\CreditGiftMail(new \App\Models\CreditGift));
        foreach (['support-confirmation', 'support-owner', 'owner-alert'] as $view) {
            \App\Services\VitalMail::send($view, fn () => Mail::to($user)->send(new ShrangTransactionalMail('Test', 'emails.'.$view)));
        }
        $this->assertSame([VerifyEmail::class, \App\Notifications\ResetPassword::class, \App\Notifications\ConfirmGoogleLogin::class], $notifications);
        Mail::assertSentCount(6);
        Mail::assertNothingQueued();
        Queue::assertNothingPushed();
        $this->assertDatabaseCount('email_sends', 1);
    }

    public function test_failed_vital_mail_alerts_owner_once_per_type_per_hour(): void
    {
        $owner = $this->user(['role' => 'admin']);
        foreach (['Welcome', 'Welcome', 'Credit gift'] as $type) {
            try {
                \App\Services\VitalMail::send($type, fn () => throw new \RuntimeException('Synthetic failure'));
                $this->fail('Expected transport error');
            } catch (\RuntimeException $e) {
                $this->assertSame('Synthetic failure', $e->getMessage());
            }
        }
        Mail::assertSent(ShrangTransactionalMail::class, 2);
        Mail::assertSent(ShrangTransactionalMail::class, fn ($mail) => $mail->hasTo($owner->email) && $mail->viewName === 'emails.owner-alert');
        $this->travel(1)->hour();
        \App\Services\VitalMail::alert('Welcome');
        Mail::assertSent(ShrangTransactionalMail::class, 3);
    }

    public function test_sender_gate_and_google_eligibility_with_late_suppressions(): void
    {
        DB::table('reminder_settings')->update(['sending_enabled' => true, 'enabled' => json_encode(Reminders::TYPES)]);
        $google = $this->user(['email_verified_at' => now()]);
        DB::table('social_identities')->insert(['id' => Str::uuid(), 'user_id' => $google->id, 'provider' => 'google',
            'provider_subject' => 'fixture', 'linked_at' => now()]);
        $unverified = $this->user();
        $users = collect(range(1, 6))->map(fn () => $this->user(['email_verified_at' => now()]));
        Queue::fake();
        $service = app(Reminders::class);
        config(['mail.marketing.ready' => false]);
        $service->schedule();
        Queue::assertNothingPushed();
        $admin = $this->user(['role' => 'admin', 'email_verified_at' => now()]);
        $this->actingAs($admin)->get(route('admin.email'))->assertOk()->assertSee('The marketing sender is off')
            ->assertSee('Marketing bounces')->assertSee('All email bounces')->assertSee('Reminders are paused');
        foreach (Reminders::TYPES as $type) {
            $texts[$type] = __("reminders.$type", [], 'en');
        }
        $form = ['texts' => $texts, 'language' => 'en', 'address' => 'Test Street 10', 'cap' => 100,
            'enabled' => Reminders::TYPES];
        $this->post(route('admin.email.save'), $form + ['sending_enabled' => 1])->assertSessionHasErrors('sending_enabled');
        $this->post(route('admin.email.save'), $form + ['preview' => 'first_song'])->assertSessionHasErrors('sending_enabled');
        $this->post(route('admin.email.save'), $form + ['preview' => 'verify_reminder'])->assertSessionHasErrors('preview');
        Queue::assertNothingPushed();
        (new SendReminder($admin->id, 'first_song', 'test', Reminders::hash($admin->email), true))->handle($service);
        config(['mail.marketing.ready' => true]);
        $service->schedule();
        $jobs = Queue::pushed(SendReminder::class);
        self::assertCount(7, $jobs);
        self::assertFalse($jobs->pluck('user')->contains($unverified->id));
        config(['mail.marketing.ready' => false]);
        $jobs->each(fn ($job) => $job->handle($service));
        Mail::assertNothingSent();
        $this->assertDatabaseCount('email_sends', 0);
        config(['mail.marketing.ready' => true]);
        \App\Services\MailReputation::suppress($users[0]->email, 'email.bounced', true);
        \App\Services\MailReputation::suppress($users[1]->email, 'email.bounced', false, 'inbox-full');
        \App\Services\MailReputation::suppress($users[2]->email, 'email.complained', false);
        \App\Services\MailReputation::suppress($users[3]->email, 'unsubscribe', false);
        DB::table('social_identities')->insert(['id' => Str::uuid(), 'user_id' => $users[4]->id, 'provider' => 'google',
            'provider_subject' => 'previous-address', 'linked_at' => now()]);
        $users[4]->forceFill(['email_verified_at' => null])->save();
        $jobs->each(fn ($job) => $job->handle($service));
        Mail::assertSent(ReminderMail::class, 2);
        foreach ([$google, $users[5]] as $user) {
            Mail::assertSent(ReminderMail::class, fn ($m) => $m->hasTo($user->email));
        }
        self::assertFalse(\App\Services\MailReputation::undeliverable($users[1]->email));
        $this->post(route('admin.email.save'), $form)->assertSessionHasNoErrors();
        self::assertSame(['first_song', 'unfinished_purchase', 'we_miss_you'], json_decode(DB::table('reminder_settings')->value('enabled'), true));
        self::assertSame(100, (int) Reminders::settings()->cap);
    }

    public function test_array_transport_rechecks_recipient_and_marketing_envelope(): void
    {
        $mailer = (new \Illuminate\Mail\MailManager($this->app))->mailer('array');
        $user = $this->user(['email_verified_at' => now()]);
        DB::table('reminder_settings')->update(['sending_enabled' => true]);
        $job = new SendReminder($user->id, 'first_song', 'signup', Reminders::hash($user->email));
        [$user, $settings, $id] = app(Reminders::class)->reserve($job);
        $send = fn () => $mailer->to($user->email)->send(EmailExamples::reminder($user, $settings, 'first_song', 'en', $id, false));
        config(['mail.marketing.ready' => false]);
        self::assertNull($send());
        config(['mail.marketing.ready' => true, 'mail.marketing.address' => 'noreply@example.test']);
        self::assertNull($send());
        config(['mail.marketing.address' => 'hello@example.test']);
        $message = $send()->getOriginalMessage();
        self::assertSame('hello@example.test', $message->getFrom()[0]->getAddress());
        self::assertSame('support@example.test', $message->getReplyTo()[0]->getAddress());
        self::assertStringContainsString('Sample Street 12', $message->getHtmlBody());
        self::assertTrue($message->getHeaders()->has('List-Unsubscribe'));
        self::assertSame('List-Unsubscribe=One-Click', $message->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString());
        \App\Services\MailReputation::suppress($user->email, 'email.bounced', false, 'full');
        self::assertNull($send());
        DB::table('reminder_settings')->update(['sending_enabled' => false]);
        $vital = $mailer->to($user->email)->send((new VerifyEmail)->toMail($user));
        self::assertSame(\App\Mail\AccountMessage::sender(), $vital->getOriginalMessage()->getFrom()[0]->getAddress());
    }

    public function test_signed_sender_separation_and_three_distinct_marketing_bounces(): void
    {
        $this->user(['role' => 'admin']);
        DB::table('reminder_settings')->update(['sending_enabled' => true]);
        $key = random_bytes(32);
        config(['services.resend.webhook_secret' => 'whsec_'.base64_encode($key)]);
        $event = function ($id, $from, $type = 'email.bounced') use ($key) {
            $data = ['type' => $type, 'data' => ['email_id' => $id, 'from' => $from, 'to' => ['sample@inbox.test']]];
            $stamp = time();
            $signature = base64_encode(hash_hmac('sha256', "evt.$stamp.".json_encode($data), $key, true));
            $this->postJson('/webhooks/resend', $data, ['svix-id' => 'evt', 'svix-timestamp' => (string) $stamp, 'svix-signature' => 'v1,'.$signature])->assertNoContent();
        };
        foreach (range(1, 5) as $id) {
            $event("old-$id", 'support@example.test');
            $event("vital-$id", 'noreply@example.test');
        }
        $event('vital', 'noreply@example.test', 'email.complained');
        $guard = app(\App\Services\MailReputation::class);
        self::assertSame('—', $guard->metrics()['bounce_rate']['value']);
        self::assertSame('90.91%', $guard->metrics()['all_bounces']['value']);
        foreach ([1, 2, 2] as $id) {
            $event("new-$id", 'Shrang <hello@example.test>');
        }
        self::assertFalse($guard->unsafe());
        self::assertTrue((bool) Reminders::settings()->sending_enabled);
        $event('new-3', 'hello@example.test');
        self::assertTrue($guard->unsafe());
        self::assertFalse((bool) Reminders::settings()->sending_enabled);
    }
}
