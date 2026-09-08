<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CreditTransaction extends Model
{
    use HasUuids;

    const UPDATED_AT = null;

    const CREATED_AT = 'created_at';

    protected $fillable = [
        'user_id', 'deleted_account_reference', 'payment_order_id', 'type',
        'amount', 'reason', 'reference_id',
    ];

    protected $casts = ['created_at' => 'datetime'];

    public function manualAdjustmentAudit(): HasOne
    {
        return $this->hasOne(AuditLog::class, 'target_id')
            ->where('target_type', 'credit_transaction')
            ->where('action', 'credit.manual_adjustment');
    }
}
