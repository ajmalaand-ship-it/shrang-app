<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentOrder extends Model
{
    use \App\Models\Concerns\GuardsAccountCreation;

    use HasUuids;

    public const CHECKOUT_CONTEXT_KEY = 'checkout_context';

    public const CHECKOUT_OUTCOME_KEY = 'checkout_outcome';

    public const CHECKOUT_EXPIRED_UNPAID = 'expired_unpaid';

    protected $fillable = [
        'user_id', 'credit_package_id',
        'stripe_payment_intent_id', 'amount_cents',
        'currency', 'purchased_credits', 'package_name_snapshot',
        'status', 'stripe_response', 'paid_at',
        'refund_status', 'refund_amount_cents', 'stripe_refund_id',
        'refund_reason', 'refunded_at',
    ];

    protected $casts = [
        'purchased_credits' => 'integer',
        'stripe_response' => 'array',
        'paid_at' => 'datetime',
        'refunded_at' => 'datetime',
    ];

    public function pixStatus(): ?string
    {
        $pix = $this->stripe_response['pix'] ?? null;
        if (! $pix || ! in_array($this->status, ['pending', 'failed'], true)) {
            return null;
        }

        if ($this->status === 'failed') {
            return $this->checkoutNotCompleted() ? 'expired' : 'failed';
        }

        return isset($pix['expires_at']) && $pix['expires_at'] <= now()->timestamp ? 'expired' : 'pix_pending';
    }

    public function checkoutNotCompleted(): bool
    {
        return $this->status === 'failed' && ($this->stripe_response[self::CHECKOUT_OUTCOME_KEY] ?? null) === self::CHECKOUT_EXPIRED_UNPAID;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creditPackage(): BelongsTo
    {
        return $this->belongsTo(CreditPackage::class);
    }
}
