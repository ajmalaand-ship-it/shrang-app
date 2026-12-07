<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class HelpArticle extends Model
{
    protected $fillable = [
        'help_topic_id', 'title', 'slug', 'body', 'sort_order', 'published',
        'popular', 'locale', 'related_article_ids', 'error_keys',
    ];

    protected $casts = [
        'published' => 'bool', 'popular' => 'bool',
        'related_article_ids' => 'array', 'error_keys' => 'array',
    ];

    public function topic(): BelongsTo
    {
        return $this->belongsTo(HelpTopic::class, 'help_topic_id');
    }

    public function scopePublicIn(Builder $query, string $locale): Builder
    {
        return $query->where('published', true)->where('locale', $locale);
    }

    public function publicUrl(): string
    {
        return \App\Services\InterfaceLinks::route('help.article', ['topic' => $this->topic, 'article' => $this->slug]);
    }
}
