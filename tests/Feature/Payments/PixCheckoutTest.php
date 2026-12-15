<?php

namespace Tests\Feature\Payments;

use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class PixCheckoutTest extends TestCase
{
    private PaymentOrder $order;
    private User $buyer;
    private array $session;
    private array $intent = ['id' => 'pi_pix', 'payment_details' => ['order_reference' => 'cs_test_pix']];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.webhook_secret' => 'fixture', 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        Mail::fake();
        Notification::fake();
        Http::preventStrayRequests();
        Schema::dropAllTables();
        foreach (glob(database_path('migrations/*.php')) as $migration) {
            if (! str_ends_with($migration, 'add_uploaded_video_to_media_assets_type.php')) {
                (require $migration)->up();
            }
        }
        $this->buyer = User::factory()->create(['credit_balance' => 0, 'is_active' => true]);
        $this->order = PaymentOrder::create([
            'user_id' => $this->buyer->id, 'amount_cents' => 299, 'currency' => 'USD',
            'status' => 'pending', 'stripe_payment_intent_id' => 'cs_test_pix', 'purchased_credits' => 50,
        ]);
        $this->session = [
            'id' => 'cs_test_pix', 'payment_intent' => 'pi_pix', 'mode' => 'payment',
            'payment_method_types' => ['card', 'link', 'pix'], 'payment_status' => 'unpaid',
            'amount_total' => 299, 'currency' => 'usd', 'metadata' => ['payment_order_id' => $this->order->id],
        ];
    }

    private function event(string $id, string $type, array $object): void
    {
        $body = json_encode(['id' => $id, 'type' => $type, 'created' => now()->timestamp, 'data' => ['object' => $object]]);
        $t = time();
        $signature = 't='.$t.',v1='.hash_hmac('sha256', "$t.$body", 'fixture');
        $this->call('POST', '/webhooks/stripe', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $body)->assertOk();
        $this->assertDatabaseHas('webhook_events', ['idempotency_key' => $id, 'status' => 'processed']);
    }

    private function pending(): void
    {
        $this->event('evt_qr', 'payment_intent.requires_action', $this->intent + [
            'next_action' => ['pix_display_qr_code' => ['expires_at' => now()->addHour()->timestamp]],
        ]);
        $this->event('evt_complete', 'checkout.session.completed', $this->session);
        self::assertSame('pix_pending', $this->order->refresh()->pixStatus());
        $this->credits(0);
    }

    private function credits(int $expected): void
    {
        self::assertSame($expected, $this->buyer->refresh()->credit_balance);
        $this->assertDatabaseCount('credit_transactions', $expected ? 1 : 0);
    }

    public function test_async_success_and_replays_grant_once(): void
    {
        $this->pending();
        $paid = ['payment_status' => 'paid'] + $this->session;
        $this->event('evt_short', 'checkout.session.async_payment_succeeded', ['amount_total' => 1] + $paid);
        $this->event('evt_unpaid', 'checkout.session.async_payment_succeeded', $this->session);
        $this->credits(0);
        foreach (['evt_async', 'evt_async', 'evt_duplicate'] as $id) {
            $this->event($id, 'checkout.session.async_payment_succeeded', $paid);
            $this->credits(50);
        }
        $this->event('evt_intent', 'payment_intent.succeeded', $this->intent);
        $this->event('evt_late', 'checkout.session.async_payment_failed', $this->session);
        self::assertSame('paid', $this->order->refresh()->status);
        $this->credits(50);
    }

    public function test_intent_first_and_mixed_method_resolution(): void
    {
        $this->mock(PaymentService::class)->shouldReceive('pixIntent')->once()->with('pi_pix')->andReturn(['id' => 'pi_pix']);
        $this->event('evt_complete', 'checkout.session.completed', $this->session);
        self::assertSame('pix_pending', $this->order->refresh()->pixStatus());
        $this->event('evt_paid', 'payment_intent.succeeded', $this->intent);
        $this->event('evt_async', 'checkout.session.async_payment_succeeded', ['payment_status' => 'paid'] + $this->session);
        $this->credits(50);
    }

    public function test_card_with_pix_offered_is_unchanged(): void
    {
        $this->mock(PaymentService::class)->shouldNotReceive('pixIntent');
        $this->event('evt_card', 'checkout.session.completed', ['payment_status' => 'paid'] + $this->session);
        $this->event('evt_abandoned', 'checkout.session.expired', ['payment_intent' => null] + $this->session);
        self::assertNull($this->order->refresh()->pixStatus());
        self::assertSame('pending', $this->order->status);
        $this->event('evt_paid', 'payment_intent.succeeded', $this->intent);
        $this->credits(50);
    }

    public function test_pix_failure_and_retry(): void
    {
        $this->pending();
        $this->event('evt_fail', 'checkout.session.async_payment_failed', $this->session);
        self::assertSame('failed', $this->order->refresh()->status);
        $this->credits(0);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]))
            ->get('/admin/payments')->assertOk()->assertSeeText('Failed');
        $this->event('evt_retry', 'payment_intent.succeeded', $this->intent);
        $this->credits(50);
    }

    public function test_expired_session_updates_admin_without_crediting(): void
    {
        $this->pending();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true]))
            ->get('/admin/payments')->assertOk()->assertSeeText('Pending (Pix)');
        $this->event('evt_expired', 'checkout.session.expired', $this->session);
        self::assertTrue($this->order->refresh()->checkoutNotCompleted());
        $this->get('/admin/payments')->assertOk()->assertSeeText('Expired')->assertDontSeeText('Pending (Pix)');
        $this->credits(0);
    }

    public function test_expired_qr_and_failure_notification(): void
    {
        $this->pending();
        $this->travel(2)->hours();
        self::assertSame('expired', $this->order->pixStatus());
        $this->event('evt_fail', 'payment_intent.payment_failed', $this->intent + [
            'last_payment_error' => ['payment_method' => ['type' => 'pix']],
        ]);
        self::assertTrue($this->order->refresh()->checkoutNotCompleted());
        $this->credits(0);
    }
}
