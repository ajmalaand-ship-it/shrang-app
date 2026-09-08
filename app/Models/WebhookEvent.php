<?php
namespace App\Models;
use App\Services\FailurePresentationService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class WebhookEvent extends Model
{
    protected function performInsert(\Illuminate\Database\Eloquent\Builder $query)
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('payment_orders', 'deleted_account_reference')
            || ! \App\Services\DeletedAccountEvidence::orderForPayload((array) $this->payload)) return parent::performInsert($query);
        return \Illuminate\Support\Facades\DB::transaction(function () use ($query) {
            $order = \Illuminate\Support\Facades\Schema::hasColumn('payment_orders', 'deleted_account_reference')
                ? \App\Services\DeletedAccountEvidence::orderForPayload((array) $this->payload, true) : null;
            if ($order && $order->deleted_account_reference !== null) {
                $this->payload = \App\Services\DeletedAccountEvidence::paymentPayload((array) $this->payload);
            }
            return parent::performInsert($query);
        });
    }

    use HasUuids;
    public $timestamps = false;
    const CREATED_AT = "created_at";
    protected $fillable = [
        "source", "event_type", "idempotency_key",
        "payload", "signature_verified", "status",
        "error_message", "processed_at",
    ];
    protected $casts = [
        "payload"            => "array",
        "signature_verified" => "boolean",
        "processed_at"       => "datetime",
        "created_at"         => "datetime",
    ];
    public function setErrorMessageAttribute(mixed $value): void
    {
        $this->attributes['error_message'] = $value === null
            ? null
            : FailurePresentationService::safeFailureCode((string) $value);
    }
}
