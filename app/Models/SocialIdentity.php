<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialIdentity extends Model
{
    use \App\Models\Concerns\GuardsAccountCreation;

    use HasUuids;

    protected $fillable = ['user_id', 'provider', 'provider_subject', 'linked_at'];

    protected $hidden = ['provider_subject'];

    protected function casts(): array
    {
        return ['linked_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
