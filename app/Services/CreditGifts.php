<?php

namespace App\Services;

use App\Mail\CreditGiftMail;
use App\Models\CreditGift;
use App\Models\CreditTransaction;
use App\Models\PaymentOrder;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class CreditGifts
{
    // Called in the same transaction that locks and marks the payment order paid.
    public function confirm(PaymentOrder $order): void
    {
        $gift = CreditGift::where('payment_order_id', $order->id)->lockForUpdate()->firstOrFail();
        if ($gift->status !== null) {
            return;
        }

        $gift->update(['status' => 'pending', 'confirmed_at' => now()]);
        $recipient = $this->matchingAccount($gift->recipient_email, lock: true);
        if ($recipient && $recipient->hasVerifiedEmail() && $recipient->is_active && $recipient->deletion_started_at === null) {
            $this->grant($gift, $order, $recipient);
        }
    }

    public function matchingAccount(string $email, bool $lock = false): ?User
    {
        $lookup = User::query();
        // Use the case-insensitive production index, then reject any collation aliases.
        if ($lookup->getConnection()->getDriverName() === 'sqlite') {
            $lookup->whereRaw('LOWER(email) = ?', [mb_strtolower($email)]);
        } else {
            $lookup->where('email', $email);
        }
        if ($lock) {
            $lookup->lockForUpdate();
        }
        $accounts = $lookup->limit(2)->get();

        return $accounts->count() === 1 && hash_equals(CreditGift::emailHash($email), CreditGift::emailHash($accounts->first()->email))
            ? $accounts->first() : null;
    }

    public function awaitsVerification(User $recipient): bool
    {
        return ! $recipient->hasVerifiedEmail() && CreditGift::available()
            && CreditGift::where('recipient_email_hash', CreditGift::emailHash($recipient->email))->where('status', 'pending')->exists();
    }

    public function claim(User $recipient): void
    {
        if (! $recipient->hasVerifiedEmail() || ! $recipient->is_active || ! CreditGift::available()) {
            return;
        }

        $hash = CreditGift::emailHash($recipient->email);
        CreditGift::where('recipient_email_hash', $hash)->where('status', 'pending')
            ->eachById(function (CreditGift $candidate) use ($recipient, $hash): void {
                DB::transaction(function () use ($candidate, $recipient, $hash): void {
                    $order = PaymentOrder::lockForUpdate()->findOrFail($candidate->payment_order_id);
                    $gift = CreditGift::lockForUpdate()->findOrFail($candidate->id);
                    if ($gift->status !== 'pending' || $order->status !== 'paid'
                        || ! in_array($order->refund_status, [null, 'dispute_won'], true)) {
                        return;
                    }

                    $current = User::whereKey($recipient->id)->whereNotNull('email_verified_at')
                        ->where('is_active', true)->whereNull('deletion_started_at')->lockForUpdate()->first();
                    if ($current && hash_equals($hash, CreditGift::emailHash($current->email))) {
                        $this->grant($gift, $order, $current);
                    }
                }, 3);
            });
    }

    private function grant(CreditGift $gift, PaymentOrder $order, User $recipient): void
    {
        if (CheckoutLocation::restrictedReceiver($recipient)) {
            return;
        }

        $recipient->increment('credit_balance', $order->purchased_credits);
        CreditTransaction::create([
            'user_id' => $recipient->id,
            'payment_order_id' => $order->id,
            'type' => 'credit',
            'amount' => $order->purchased_credits,
            'reason' => 'credit_gift',
            'reference_id' => $gift->id,
        ]);
        $gift->update(['recipient_id' => $recipient->id, 'status' => 'claimed']);
    }

    public function takeCards(User $recipient): Collection
    {
        return DB::transaction(function () use ($recipient): Collection {
            $gifts = CreditGift::with('order')->where('recipient_id', $recipient->id)
                ->where('status', 'claimed')->whereNull('seen_at')->lockForUpdate()->get();
            if ($gifts->isNotEmpty()) {
                CreditGift::whereKey($gifts->modelKeys())->update(['seen_at' => now()]);
            }

            return $gifts;
        }, 3);
    }

    public function sendNotification(string $paymentOrderId): void
    {
        DB::transaction(function () use ($paymentOrderId): void {
            $gift = CreditGift::with('order')->where('payment_order_id', $paymentOrderId)->lockForUpdate()->firstOrFail();
            if (! in_array($gift->status, ['pending', 'claimed'], true) || $gift->notified_at !== null || $gift->recipient_email === null) {
                return;
            }

            try {
                if (CheckoutLocation::restrictedReceiver($this->matchingAccount($gift->recipient_email))) {
                    return;
                }
                VitalMail::send('Credit gift', fn () => Mail::to($gift->recipient_email)->locale($gift->locale)->send(new CreditGiftMail($gift)));
            } catch (\Throwable) {
                throw new \RuntimeException('Credit gift email delivery failed.');
            }
            $gift->update(['notified_at' => now()]);
        });
    }
}
