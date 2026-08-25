<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LanguageHint extends Model
{
    use HasFactory;

    protected $fillable = [
        'language_code',
        'word',
        'match_mode',
        'replacement_text',
        'source_reference',
        'phoneme_hint',
        'prompt_injection',
        'provider',
        'is_active',
        'review_status',
        'provenance_type',
        'dialect_scope',
        'reviewed_at',
        'reviewed_by',
        'review_note',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
