<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class ClipFeature extends Model
{
    use HasUuids;
    public $timestamps = false;
    protected $fillable = ['clip_id', 'featured_by', 'is_pinned', 'is_blocked', 'sort_order', 'featured_at'];
    protected $casts = ['is_pinned' => 'boolean', 'is_blocked' => 'boolean', 'featured_at' => 'datetime'];
    protected static function booted(): void
    {
        static::saved(function (ClipFeature $feature): void {
            if ($feature->wasRecentlyCreated || $feature->wasChanged('is_blocked')) {
                \Illuminate\Support\Facades\DB::afterCommit(fn () => app(\App\Services\FileRetention::class)->syncExemptions());
            }
        });
        static::deleted(fn () => \Illuminate\Support\Facades\DB::afterCommit(fn () => app(\App\Services\FileRetention::class)->syncExemptions()));
    }
    public static function orderForDiscover(Builder $query): Builder
    {
        return $query->orderByRaw('CASE WHEN clip_features.sort_order IS NULL THEN 0 ELSE 1 END')
            ->orderBy('clip_features.sort_order')
            ->orderByDesc('clip_features.is_pinned')
            ->orderByDesc('clip_features.featured_at')
            ->orderBy('clip_features.clip_id');
    }

    public function clip() { return $this->belongsTo(Clip::class); }
    public function featuredBy() { return $this->belongsTo(User::class, 'featured_by'); }
}
