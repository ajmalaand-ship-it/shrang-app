<?php

namespace App\Services;

use App\Models\PaymentOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Admin reporting only. Never use method data to settle an order or to grant credits. */
class StripePaymentMethods
{
    public const METHODS = ['card', 'google_pay', 'apple_pay', 'link', 'pix', 'other'];

    public function fromWebhook(string $type, array $object): void
    {
        if (! in_array($type, [
            'payment_intent.succeeded', 'payment_intent.processing', 'payment_intent.requires_action',
            'payment_intent.payment_failed', 'checkout.session.async_payment_failed',
            'checkout.session.completed', 'charge.succeeded', 'checkout.session.async_payment_succeeded',
        ], true)) {
            return;
        }

        $session = str_starts_with($type, 'checkout.session.');
        $charge = $type === 'charge.succeeded';
        $intent = $session || $charge ? ($object['payment_intent'] ?? null) : $object;
        $id = is_array($intent) ? ($intent['id'] ?? null) : $intent;
        $checkout = $session ? ($object['id'] ?? null) : ($object['payment_details']['order_reference'] ?? null);
        $refs = array_filter([$id, $checkout], fn ($ref) => is_string($ref) && preg_match('/^(pi|cs)_[a-zA-Z0-9_]+$/D', $ref));
        if (! $refs) {
            return;
        }
        $order = PaymentOrder::whereNotNull('user_id')->whereIn('stripe_payment_intent_id', $refs)->whereIn('status', ['paid', 'pending'])->first();
        if (! $order) {
            return;
        }
        $failed = in_array($type, ['payment_intent.payment_failed', 'checkout.session.async_payment_failed'], true);
        $pending = ! $failed && ($type === 'payment_intent.processing' || $type === 'payment_intent.requires_action'
            || ($session && ($object['payment_status'] ?? null) === 'unpaid'));
        if (($pending || $failed) && $order->status !== 'pending') {
            return;
        }

        if ($failed) {
            // The order can still be retried, but the previous attempt is no longer processing.
            $previous = $order->stripe_response['payment_method'] ?? null;
            if (($order->stripe_response['payment_async'] ?? false) && in_array($previous, self::METHODS, true)) {
                $this->store($order, $previous, false);
            }

            return;
        }

        $detail = $charge ? ($object['payment_method_details'] ?? null) : $this->details(is_array($intent) ? $intent : []);
        if (! $detail && is_string($id)) {
            $detail = $this->details($this->retrieve($id));
        }
        if ($method = $this->method($detail)) {
            $async = $pending && ($type === 'payment_intent.processing' || $session || $method === 'pix');
            $this->store($order, $method, $async);
        }
    }

    public function backfill(PaymentOrder $order): bool
    {
        $reference = (string) $order->stripe_payment_intent_id;
        if ($order->status !== 'paid' || isset($order->stripe_response['payment_method'])) {
            return false;
        }
        $intent = $this->retrieve($reference);
        if (($intent['status'] ?? null) !== 'succeeded' || ! ($method = $this->method($this->details($intent)))) {
            return false;
        }

        return $this->store($order, $method, false, backfill: true);
    }

    /** Fetch only the intent attached to this order. Ignore the list of offered checkout methods. */
    public function retrieve(string $reference): array
    {
        if (app()->environment('testing') || ! preg_match('/^(pi|cs)_[a-zA-Z0-9_]+$/D', $reference)) {
            return [];
        }
        $session = str_starts_with($reference, 'cs_');
        $path = $session ? 'checkout/sessions/' : 'payment_intents/';
        $prefix = $session ? 'payment_intent.' : '';
        $response = Http::withToken(config('services.stripe.secret'))->withoutRedirecting()
            ->connectTimeout(3)->timeout(8)->get('https://api.stripe.com/v1/'.$path.$reference, [
                'expand' => [$prefix.'latest_charge', $prefix.'payment_method'],
            ]);
        if (! $response->successful() || $response->json('id') !== $reference) {
            return [];
        }
        $intent = $session ? $response->json('payment_intent') : $response->json();

        return is_array($intent) ? $intent : [];
    }

    private function details(array $intent): ?array
    {
        if (($intent['next_action']['type'] ?? '') === 'pix_display_qr_code') {
            return ['type' => 'pix'];
        }
        $details = $intent['latest_charge']['payment_method_details']
            ?? $intent['charges']['data'][0]['payment_method_details']
            ?? $intent['payment_method_details'] ?? $intent['payment_method'] ?? null;
        if (is_array($details) && ! empty($details['type'])) {
            return $details;
        }

        return null;
    }

    private function method(?array $details): ?string
    {
        $type = $details['type'] ?? null;
        if (! is_string($type) || $type === '') {
            return null;
        }
        $wallet = $details['card']['wallet']['type'] ?? null;
        return match ($type) {
            'card' => match ($wallet) {
                'google_pay', 'apple_pay', 'link' => $wallet,
                null, '' => 'card',
                default => 'other',
            },
            'link', 'pix' => $type,
            default => 'other',
        };
    }

    private function store(PaymentOrder $order, string $method, bool $async, bool $backfill = false): bool
    {
        return DB::transaction(function () use ($order, $method, $async, $backfill) {
            $current = PaymentOrder::whereKey($order->id)->lockForUpdate()->first();
            if (! $current || ! $current->user_id || $current->stripe_payment_intent_id !== $order->stripe_payment_intent_id
                || $current->status !== $order->status
                || ($current->stripe_response['payment_method'] ?? null) !== ($order->stripe_response['payment_method'] ?? null)) {
                return false;
            }
            $metadata = $current->stripe_response ?? [];
            if (! is_array($metadata) || ($backfill && isset($metadata['payment_method']))) {
                return false;
            }
            $metadata['payment_method'] = $method;
            $metadata['payment_async'] = $async;
            DB::table('payment_orders')->where('id', $current->id)->update([
                'stripe_response' => json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);

            return true;
        });
    }
}
