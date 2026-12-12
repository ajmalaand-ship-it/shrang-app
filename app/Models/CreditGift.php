<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class CreditGift extends Model
{
    use HasUuids;

    public const ORDER_KEY = 'credit_gift_id';

    public const PREFILL = 'gift_recipient_email';

    protected $guarded = ['id'];

    protected $casts = [
        'recipient_email' => 'encrypted',
        'sender_name' => 'encrypted',
        'message' => 'encrypted',
        'confirmed_at' => 'datetime',
    ];

    public const EVERYONE = 'gift_credits_for_everyone';

    public static function showEntryPoints(): bool
    {
        return self::available() && ! app(\App\Services\CheckoutLocation::class)->blocked(request())
            && app(\App\Services\GeoLiteCountry::class)->forRequest(request()) !== 'AF'
            && app(\App\Services\AdminSettingsService::class)->get(self::EVERYONE, false);
    }

    public static function available(): bool
    {
        $attributes = request()->attributes;
        if (! $attributes->has(self::class)) {
            $attributes->set(self::class, Schema::hasTable('credit_gifts'));
        }

        return $attributes->getBoolean(self::class);
    }

    public static function emailHash(string $email): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($email)), config('app.key'));
    }

    public function displaySender(): string
    {
        return $this->sender_name ?? __('gifts.deleted_sender');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class, 'payment_order_id');
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
