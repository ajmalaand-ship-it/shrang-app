<?php

namespace Tests\Feature\Payments;

use App\Mail\CreditGiftMail;
use App\Models\CreditGift;
use App\Models\CreditPackage;
use App\Models\CreditTransaction;
use App\Models\User;
use App\Services\LanguageService;
use App\Services\PaymentService;
use App\Services\TurnstileVerifier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class CreditGiftTest extends TestCase
{
    private const SIGNING_SECRET = 'synthetic-gift-webhook-secret';

    private CreditPackage $package;

    private array $checkout = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertIsolatedTestDatabase();
        config([
            'app.key' => 'base64:'.base64_encode(str_repeat('G', 32)),
            'services.stripe.secret' => '',
            'services.stripe.webhook_secret' => self::SIGNING_SECRET,
        ]);
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        Schema::dropAllTables();
        foreach (glob(database_path('migrations/*.php')) as $migration) {
            if (! str_ends_with($migration, 'add_uploaded_video_to_media_assets_type.php')) {
                (require $migration)->up();
            }
        }
        $this->package = CreditPackage::create(['name' => 'Starter', 'price_cents' => 299, 'currency' => 'USD', 'credits' => 50, 'is_active' => true]);
        $this->app->instance(PaymentService::class, new class(function (array $params): void {
            $this->checkout = $params;
        }) extends PaymentService
        {
            public function __construct(private readonly \Closure $record) {}

            protected function createCheckoutSessionAtProvider(array $parameters): object
            {
                ($this->record)($parameters);

                return (object) ['id' => 'cs_test_'.$parameters['metadata']['payment_order_id'], 'url' => 'https://checkout.example.test/gift'];
            }
        });
    }

    public function test_restricted_receivers_cannot_be_gifted_or_claim_later(): void
    {
        $buyer = $this->account();
        $recipient = $this->account();
        foreach (['signup_country', 'last_country'] as $column) {
            foreach (['IR', 'SY', 'KP', 'CU'] as $country) {
                $recipient->forceFill([$column => $country])->save();
                $this->actingAs($buyer)->post(route('gifts.store', $this->package), [
                    'recipient_email' => strtoupper($recipient->email), 'locale' => 'en',
                ])->assertSessionHasErrors(['recipient_email' => __('checkout.unavailable')]);
            }
            $recipient->forceFill([$column => 'AF'])->save();
        }
        foreach (['signup_restricted_region', 'last_restricted_region'] as $flag) {
            $recipient->forceFill([$flag => true])->save();
            $this->post(route('gifts.store', $this->package), [
                'recipient_email' => $recipient->email, 'locale' => 'en',
            ])->assertSessionHasErrors(['recipient_email' => __('checkout.unavailable')]);
            $recipient->forceFill([$flag => false])->save();
        }
        $this->assertSame([], $this->checkout);
        $this->assertDatabaseCount('payment_orders', 0);
        $gift = $this->start($buyer, $recipient->email);
        $recipient->forceFill(['last_country' => 'IR'])->save();
        $this->succeed($gift, 'evt_test_changed_country')->assertOk();
        app(\App\Services\CreditGifts::class)->claim($recipient);
        $this->assertSame('pending', $gift->fresh()->status);
        $this->actingAs($buyer)->get(route('gifts.show', $gift))->assertOk()
            ->assertSee(__('checkout.unavailable'))->assertDontSee(__('gifts.sent'));
        $this->assertSame(0, (int) $recipient->fresh()->credit_balance);
        Mail::assertNothingSent();
    }

    public function test_guest_still_registers_and_signed_in_checkout_uses_the_account_email(): void
    {
        $this->get('/pricing')->assertOk();
        $this->post(route('pricing.start', $this->package))->assertRedirect(route('register'));
        $this->assertSame([], $this->checkout);

        $buyer = $this->account();
        $this->actingAs($buyer)->post(route('credits.buy'), [
            'package_id' => $this->package->id,
            'customer_email' => 'ignored@example.test',
        ])->assertRedirect();
        $this->assertSame($buyer->email, $this->checkout['customer_email']);
    }

    public function test_credits_history_filters_free_reels_before_the_twenty_row_limit(): void
    {
        $user = $this->account();
        $user->creditTransactions()->create(['type' => 'debit', 'amount' => 3, 'reason' => 'song_generation']);
        $this->travel(1)->minute();
        for ($i = 0; $i < 20; $i++) {
            $user->creditTransactions()->create(['type' => 'debit', 'amount' => 0, 'reason' => 'reel_generation']);
        }

        $this->actingAs($user)->get('/credits')->assertOk()
            ->assertSeeText(__('ui.credit_transaction.reasons.song_generation'))
            ->assertDontSeeText(__('ui.credit_transaction.reasons.reel_generation'));
        $this->assertSame(20, $user->creditTransactions()->where('amount', 0)->count());
        $this->actingAs($this->account(['role' => 'admin']))->get(route('admin.users.show', [$user, 'section' => 'credits']))
            ->assertOk()->assertSeeText('reel_generation');
    }

    public function test_signed_gift_to_existing_account_credits_recipient_and_shows_card_once(): void
    {
        \Illuminate\Support\Facades\DB::table('reminder_settings')->update(['cap' => 0]);
        $buyer = $this->account(['name' => 'Jamie']);
        $recipient = $this->account();
        $gift = $this->start($buyer, $recipient->email, locale: 'ar');
        $this->assertSame($buyer->email, $this->checkout['customer_email']);
        $this->assertNull($gift->status);
        Mail::assertNothingSent();
        $this->assertSame($gift->id, $this->checkout['metadata'][CreditGift::ORDER_KEY]);
        $this->assertSame($this->checkout['metadata'], $this->checkout['payment_intent_data']['metadata']);
        $this->assertStringNotContainsString($recipient->email, json_encode($this->checkout, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Enjoy the songs', json_encode($this->checkout, JSON_THROW_ON_ERROR));

        $this->succeed($gift, 'evt_test_existing_gift')->assertOk();
        $this->assertSame('claimed', $gift->fresh()->status);
        $this->assertSame(50, (int) $recipient->fresh()->credit_balance);
        $this->assertSame(0, (int) $buyer->fresh()->credit_balance);
        $this->get(route('gifts.show', $gift))->assertOk()->assertSee('Gift sent');
        Mail::assertSent(CreditGiftMail::class, fn (CreditGiftMail $mail) => $mail->hasTo($recipient->email) && $mail->locale === 'ar');
        $this->assertDatabaseCount('email_sends', 0);

        $this->actingAs($recipient)->get(route('credits'))->assertOk()->assertDontSee('gift-received-card', false);
        $this->assertNull($gift->fresh()->seen_at);
        $this->actingAs($this->account(['role' => 'admin']))->post(route('admin.settings.update'),
            ['key' => CreditGift::EVERYONE, 'value' => 1])->assertRedirect();
        $this->actingAs($recipient)->get(route('credits'))->assertOk()
            ->assertSee('Jamie has gifted you 50 Shrang credits')->assertSee('Gift from Jamie');
        $this->get(route('credits'))->assertOk()->assertDontSee('gift-received-card', false)->assertSee('Gift from Jamie');

        $admin = $this->account(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.gifts.index'))->assertOk()->assertSee($recipient->email)->assertSee('Claimed');
    }

    public function test_signed_gift_to_a_new_email_waits_for_registration_and_verification(): void
    {
        $buyer = $this->account();
        $email = 'new-gift-recipient@example.test';
        $gift = $this->start($buyer, $email);
        $this->succeed($gift, 'evt_test_pending_gift')->assertOk();
        $this->assertSame('pending', $gift->fresh()->status);
        Mail::assertSent(CreditGiftMail::class, fn (CreditGiftMail $mail) => $mail->hasTo($email) && $mail->locale === 'en');
        $mail = Mail::sent(CreditGiftMail::class)->sole();
        $this->assertStringContainsString('They are not mobile credit.', $mail->render());
        $this->assertStringContainsString('Enjoy the songs', $mail->render());

        Auth::logout();
        $this->get(URL::temporarySignedRoute('gifts.open', now()->addHour(), ['gift' => $gift]))
            ->assertRedirect(route('register'));
        $this->get(route('register'))->assertOk()->assertSee('value="'.$email.'"', false);

        $this->mock(TurnstileVerifier::class)->shouldReceive('passes')->andReturnTrue();
        $this->post(route('register'), ['name' => 'New recipient', 'email' => $email, 'password' => 'SyntheticPassword12',
            'password_confirmation' => 'SyntheticPassword12', 'language' => 'en'])->assertRedirect();
        $recipient = User::where('email', $email)->sole();
        $this->assertFalse($recipient->hasVerifiedEmail());
        $this->assertSame('pending', $gift->fresh()->status);
        $this->assertSame(0, $this->grants($gift));

        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(),
            ['id' => $recipient->id, 'hash' => sha1($email)]))->assertRedirect();
        $this->assertTrue($recipient->fresh()->hasVerifiedEmail());
        $this->assertSame('claimed', $gift->fresh()->status);
        $this->assertSame($recipient->id, $gift->fresh()->recipient_id);
        $this->assertSame(1, $this->grants($gift));
    }

    public function test_repeated_signed_webhooks_grant_and_send_once(): void
    {
        $recipient = $this->account();
        $gift = $this->start($this->account(), $recipient->email);
        foreach (['evt_test_gift_repeat', 'evt_test_gift_repeat', 'evt_test_gift_same_payment'] as $id) {
            $this->succeed($gift, $id)->assertOk();
        }

        $this->assertSame(1, $this->grants($gift));
        $this->assertSame(50, (int) $recipient->fresh()->credit_balance);
        Mail::assertSentCount(1);
    }

    private function fakeGiftRefund(): void
    {
        $this->app->instance(\App\Services\StripeAdjustmentReader::class, new class extends \App\Services\StripeAdjustmentReader {
            public function records(array $filter): iterable
            {
                yield ['refunds', $filter + ['id' => 're_gift', 'status' => 'succeeded', 'amount' => 299,
                    'currency' => 'usd', 'created' => time()]];
            }
        });
    }

    public function test_early_full_refund_prevents_late_gift_grant(): void
    {
        $recipient = $this->account();
        $gift = $this->start($this->account(), $recipient->email);
        $this->fakeGiftRefund();
        $this->stripeEvent('evt_early', 'charge.refunded', [
            'id' => 'ch_early', 'payment_intent' => 'pi_test_'.$gift->id, 'amount_refunded' => 299,
            'metadata' => [CreditGift::ORDER_KEY => $gift->id, 'payment_order_id' => $gift->payment_order_id],
        ])->assertOk();
        $this->succeed($gift, 'evt_gift_delayed')->assertOk();
        $this->assertSame('cancelled', $gift->fresh()->status);
        $this->assertSame('refunded', $gift->order->fresh()->status);
        $this->assertSame(0, $this->grants($gift));
    }

    public function test_refund_of_claimed_gift_preserves_recipient_grant_and_flags_review(): void
    {
        $recipient = $this->account();
        $gift = $this->start($this->account(), $recipient->email);
        $this->succeed($gift, 'evt_gift_paid')->assertOk();
        $this->fakeGiftRefund();
        $this->stripeEvent('evt_claimed', 'refund.created', [
            'id' => 're_gift', 'payment_intent' => 'pi_test_'.$gift->id,
        ])->assertOk();
        $this->assertSame('claimed', $gift->fresh()->status);
        $this->assertSame('manual_review', $gift->order->fresh()->refund_status);
        $this->assertSame('refunded', $gift->order->fresh()->status);
        $this->assertSame(50, (int) $recipient->fresh()->credit_balance);
    }

    public function test_refund_of_unclaimed_gift_prevents_claim_or_cash_out(): void
    {
        $buyer = $this->account();
        $email = 'refunded-gift@example.test';
        $gift = $this->start($buyer, $email);
        $this->succeed($gift, 'evt_test_refunded_gift')->assertOk();
        $this->fakeGiftRefund();
        $this->stripeEvent('evt_test_gift_refund', 'charge.refunded', [
            'id' => 'ch_test_gift_refund', 'payment_intent' => 'pi_test_'.$gift->id, 'amount_refunded' => 299,
        ])->assertOk();

        $recipient = $this->account(['email' => $email]);
        $this->actingAs($recipient)->get(route('credits'))->assertOk()->assertDontSee('gift-received-card', false);
        $this->assertSame('cancelled', $gift->fresh()->status);
        $this->assertSame('refunded', $gift->order->fresh()->status);
        $this->assertSame(0, $this->grants($gift));
        $this->assertSame(0, (int) $buyer->fresh()->credit_balance);
    }

    public function test_limits_and_validation_are_applied_before_stripe(): void
    {
        $route = route('gifts.store', $this->package);
        $this->post($route)->assertRedirect(route('login'));
        $buyer = $this->account();
        $this->actingAs($buyer)->post($route, ['recipient_email' => 'invalid', 'locale' => 'xx', 'message' => str_repeat('x', 201)])
            ->assertSessionHasErrors(['recipient_email', 'locale', 'message']);
        $this->assertDatabaseCount('credit_gifts', 0);

        for ($i = 0; $i < 5; $i++) {
            $this->start($buyer, "limit-$i@example.test");
        }
        $this->post($route, ['recipient_email' => 'sixth@example.test', 'locale' => 'en'])->assertSessionHasErrors('gift');
        $this->assertDatabaseCount('credit_gifts', 5);
    }

    public function test_gift_copy_and_terms_are_available_in_all_interface_languages(): void
    {
        $this->actingAs($this->account(['role' => 'admin']))->post(route('admin.settings.update'),
            ['key' => CreditGift::EVERYONE, 'value' => 1])->assertRedirect();
        $locales = config('interface.locales');
        $this->assertCount(13, $locales);
        $this->assertArrayHasKey('fa-ir', $locales);
        foreach (array_keys($locales) as $locale) {
            if ($locale !== 'en') {
                app(LanguageService::class)->setInterfaceEnabled($locale, true);
            }
            $this->assertFileExists(lang_path($locale.'/gifts.php'));
            $prefix = $locale === 'en' ? '' : '/'.$locale;
            $this->get($prefix.'/pricing')->assertOk()->assertSee(__('gifts.intro', [], $locale))->assertSee(__('gifts.buy', [], $locale));
            $this->get($prefix.'/terms')->assertOk()->assertSee(__('gifts.terms', [], $locale));
        }
    }

    private function account(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['credit_balance' => 0, 'is_active' => true, 'email_verified_at' => now()]);
    }

    private function start(User $buyer, string $email, string $locale = 'en'): CreditGift
    {
        $this->actingAs($buyer)->post(route('gifts.store', $this->package), [
            'recipient_email' => $email, 'message' => 'Enjoy the songs', 'locale' => $locale,
        ])->assertRedirect('https://checkout.example.test/gift');

        return CreditGift::findOrFail($this->checkout['metadata'][CreditGift::ORDER_KEY]);
    }

    private function succeed(CreditGift $gift, string $eventId): TestResponse
    {
        return $this->stripeEvent($eventId, 'payment_intent.succeeded', [
            'id' => 'pi_test_'.$gift->id, 'currency' => 'usd', 'amount_received' => 299,
            'metadata' => [CreditGift::ORDER_KEY => $gift->id, 'payment_order_id' => $gift->payment_order_id],
        ]);
    }

    private function stripeEvent(string $id, string $type, array $object): TestResponse
    {
        $payload = json_encode(['id' => $id, 'type' => $type, 'livemode' => false, 'data' => ['object' => $object]], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', "$timestamp.$payload", self::SIGNING_SECRET);

        return $this->call('POST', '/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $payload);
    }

    private function grants(CreditGift $gift): int
    {
        return CreditTransaction::where('payment_order_id', $gift->payment_order_id)->where('reason', 'credit_gift')->count();
    }
}
