<?php
namespace App\Models;
use App\Services\FailurePresentationService;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class WebhookEvent extends Model
{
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
