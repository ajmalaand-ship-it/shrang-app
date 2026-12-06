<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class FeaturePermissionReview extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['clip_id', 'source', 'invited_at', 'answered_at', 'expired_at'];

    public function clip(): BelongsTo
    {
        return $this->belongsTo(Clip::class);
    }
}
