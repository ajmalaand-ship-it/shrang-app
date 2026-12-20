<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClipReport extends Model
{
    use HasUuids;

    public const REASONS = ['spam', 'abuse_harmful', 'personal_information', 'copyright_ownership', 'other'];

    public const STATUSES = ['pending', 'in_review', 'resolved', 'dismissed'];

    protected $fillable = ['reporter_user_id', 'reported_clip_id', 'reason', 'details', 'status', 'open_dedupe_key', 'reviewed_by_admin_id', 'reviewed_at', 'resolved_by_admin_id', 'resolved_at', 'decision', 'moderator_note', 'restored_by_admin_id', 'restored_at', 'restore_reason'];

    protected $casts = ['reviewed_at' => 'datetime', 'resolved_at' => 'datetime', 'restored_at' => 'datetime'];

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_user_id');
    }

    public function clip(): BelongsTo
    {
        return $this->belongsTo(Clip::class, 'reported_clip_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_admin_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_admin_id');
    }

    public function restorer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'restored_by_admin_id');
    }
}
