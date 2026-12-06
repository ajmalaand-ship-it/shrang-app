<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class HelpHelperConversation extends Model
{
    use HasUuids;

    protected $fillable = [
        'day', 'audience', 'viewer', 'question', 'answer', 'status',
        'help_article_id', 'handed_off', 'helpful', 'estimated_microusd',
    ];

    protected $hidden = ['audience', 'viewer', 'question', 'answer'];

    protected $casts = [
        'question' => 'encrypted', 'answer' => 'encrypted',
        'handed_off' => 'bool', 'helpful' => 'bool',
    ];

    public function article(): BelongsTo
    {
        return $this->belongsTo(HelpArticle::class, 'help_article_id');
    }
}
