<?php

namespace App\Services;

use App\Models\CreditGift;
use App\Models\CreditPackage;
use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Stripe\Checkout\Session;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\Stripe;

class PaymentService
{
    public const ADMIN_FULL_REFUND_KEY_PREFIX = 'shrang-admin-full-refund-v1:';

    public function __construct()
    {
        Stripe::setApiKey(config('services.stripe.secret'));
    }

    private function checkLocation(Request $request): void
    {
        if (app(CheckoutLocation::class)->blocked($request)) {
            throw new \Illuminate\Http\Exceptions\HttpResponseException(
                $request->expectsJson()
                    ? response()->json(['error' => __('checkout.restricted')], 403)
                    : redirect()->route('credits')
            );
        }
    }

    public function createCheckoutSession(User $user, CreditPackage $package, ?Request $request = null): string
    {
        $this->checkLocation($request ?? request());
        // One provider session per open top-up. Gifts and payment intents have their own flows.
        $key = 'checkout:open:'.hash('sha256', $user->id.'|'.$package->id);
        $lock = Cache::lock($key.':creating', 180);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['checkout_attempt' => __('conversion.started')]);
        }
        try {
            $active = Cache::get($key);
            if ($active) {
                $order = PaymentOrder::where('user_id', $user->id)
                    ->where('credit_package_id', $package->id)->find($active['order']);
                if ($order?->status === 'pending' && $order->amount_cents == $package->price_cents
                    && $order->purchased_credits == $package->credits && $order->currency === ($package->currency ?? 'USD')) {
                    // Canceling the browser redirect leaves the hosted session open. Resume it.
                    return Crypt::decryptString($active['url']);
                }
                Cache::forget($key);
            }
            return $this->hostedCheckout($this->createPendingOrder($user, $package, $request), $package, $user, null, $key);
        } finally {
            $lock->release();
        }
    }

    public function createGiftCheckout(User $user, CreditPackage $package, Request $request, array $details): string
    {
        $this->checkLocation($request);
        [$order, $gift] = DB::transaction(function () use ($user, $package, $request, $details): array {
            AccountWriteGuard::lock($user->id);
            $recipient = app(CreditGifts::class)->matchingAccount($details['recipient_email'], lock: true);
            if (CheckoutLocation::restrictedReceiver($recipient)) {
                throw ValidationException::withMessages(['recipient_email' => __('checkout.unavailable')]);
            }
            $day = now('UTC')->startOfDay();
            if (CreditGift::where('buyer_id', $user->id)->where('created_at', '>=', $day)->where('created_at', '<', $day->copy()->addDay())->count() >= 5) {
                throw ValidationException::withMessages(['gift' => __('gifts.limit')]);
            }

            $order = $this->createPendingOrder($user, $package, $request);
            $gift = CreditGift::create($details + [
                'payment_order_id' => $order->id,
                'buyer_id' => $user->id,
                'recipient_email_hash' => CreditGift::emailHash($details['recipient_email']),
            ]);
            $order->update(['stripe_response' => ($order->stripe_response ?? []) + [CreditGift::ORDER_KEY => $gift->id]]);

            return [$order, $gift];
        }, 3);

        return $this->hostedCheckout($order, $package, $user, $gift);
    }

    private function hostedCheckout(PaymentOrder $order, CreditPackage $package, User $user, ?CreditGift $gift = null, ?string $key = null): string
    {
        $metadata = [
            'user_id' => $user->id,
            'credit_package_id' => $package->id,
            'payment_order_id' => $order->id,
        ];
        if ($gift) {
            // Private recipient details stay on Shrang. Stripe receives an opaque gift reference.
            $metadata += [CreditGift::ORDER_KEY => $gift->id, 'gift_locale' => $gift->locale];
        }
        $session = $this->createCheckoutSessionAtProvider([
            'line_items' => [[
                'price_data' => [
                    'currency' => strtolower($package->currency ?? 'usd'),
                    'unit_amount' => $package->price_cents,
                    'product_data' => [
                        'name' => \App\Services\ArabicCount::label('pages.checkout.line_item', ['package' => in_array(app()->getLocale(), ['ar', 'hi'], true) ? $package->displayName() : $package->name, 'credits' => number_format($package->credits)]),
                        'description' => __('pages.checkout.description'),
                    ],
                ],
                'quantity' => 1,
            ]],
            'mode' => 'payment',
            ...($user->email ? ['customer_email' => $user->email] : []),
            'success_url' => $gift ? route('gifts.show', $gift) : route('credits', ['success' => 1, 'order' => $order->id]),
            'cancel_url' => $gift ? route('gifts.create', $package) : route('credits').'?cancelled=1',
            'metadata' => $metadata,
            ...($gift ? ['payment_intent_data' => ['metadata' => $metadata]] : []),
        ]);
        PaymentOrder::whereKey($order->id)->where('status', 'pending')->update([
            'stripe_payment_intent_id' => $session->payment_intent ?? $session->id,
        ]);

        if ($key !== null) {
            $ttl = max(1, (int) ($session->expires_at ?? now()->addDay()->timestamp) - now()->timestamp);
            Cache::put($key, ['order' => $order->id, 'url' => Crypt::encryptString($session->url)], $ttl);
        }

        return $session->url;
    }

    public function createIntent(User $user, CreditPackage $package, ?Request $request = null): array
    {
        $this->checkLocation($request ?? request());
        try {
            $order = $this->createPendingOrder($user, $package, $request);
            $intent = $this->createPaymentIntentAtProvider([
                'amount' => $package->price_cents,
                'currency' => strtolower($package->currency ?? 'usd'),
                'metadata' => [
                    'user_id' => $user->id,
                    'credit_package_id' => $package->id,
                    'payment_order_id' => $order->id,
                ],
            ]);
            $order->update(['stripe_payment_intent_id' => $intent->id]);

            return [
                'client_secret' => $intent->client_secret,
                'order_id' => $order->id,
                'amount_cents' => $package->price_cents,
                'currency' => $package->currency ?? 'USD',
            ];
        } catch (\Exception $e) {
            Log::error('PaymentService createIntent failed', [
                'exception' => $e::class,
                'failure_code' => 'payment_provider_failure',
            ]);
            throw $e;
        }
    }

    protected function createCheckoutSessionAtProvider(array $parameters): object
    {
        return Session::create($parameters);
    }

    protected function createPaymentIntentAtProvider(array $parameters): object
    {
        return PaymentIntent::create($parameters);
    }

    private function createPendingOrder(User $user, CreditPackage $package, ?Request $request): PaymentOrder
    {
        $userAgent = $request?->userAgent();
        $context = array_filter([
            'country' => $request ? app(GeoLiteCountry::class)->forRequest($request) : null,
            'device' => filled($userAgent)
                ? (preg_match('/Mobile|iPad|iPhone|iPod|Android|Tablet|BlackBerry|Opera Mini/i', $userAgent) ? 'mobile' : 'desktop')
                : null,
        ]);
        return PaymentOrder::create([
            'user_id' => $user->id,
            'credit_package_id' => $package->id,
            'amount_cents' => $package->price_cents,
            'currency' => $package->currency ?? 'USD',
            'purchased_credits' => $package->credits,
            'package_name_snapshot' => $package->name,
            'status' => 'pending',
            ...($context === [] ? [] : ['stripe_response' => [PaymentOrder::CHECKOUT_CONTEXT_KEY => $context]]),
        ]);
    }

    protected function createRefundAtProvider(array $parameters, array $options): object
    {
        return Refund::create($parameters, $options);
    }

    public function requestAdminFullRefund(PaymentOrder $payment, string $idempotencyKey): array
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($payment, $idempotencyKey): void {
            $current = PaymentOrder::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($current->user_id !== null) AccountWriteGuard::lock((string) $current->user_id);
            if (isset($current->stripe_response[CreditGift::ORDER_KEY])) {
                $gift = CreditGift::where('payment_order_id', $current->id)->lockForUpdate()->firstOrFail();
                if ($gift->status !== 'pending' || ! in_array($current->refund_status, [null, 'gift_refund_requested'], true)) {
                    throw new \LogicException('Only an unclaimed gift can be refunded here.');
                }
                $current->update(['refund_status' => 'gift_refund_requested']);
            }
            \App\Models\AuditLog::create([
                'actor_type' => 'system', 'action' => 'payment.full_refund_request_started',
                'target_type' => 'payment_order', 'target_id' => $current->id,
                'after' => ['request_id' => $idempotencyKey], 'created_at' => now(),
            ]);
        });
        $refund = $this->createRefundAtProvider(
            ['payment_intent' => $payment->stripe_payment_intent_id],
            ['idempotency_key' => $idempotencyKey],
        );

        return [
            'refund_id' => (string) $refund->id,
            'status' => (string) $refund->status,
        ];
    }
}
