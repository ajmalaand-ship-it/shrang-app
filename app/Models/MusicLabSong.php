<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

final class MusicLabSong extends Model
{
    use HasUuids;

    protected $guarded = [];
    protected $hidden = ['source', 'storage_key', 'checksum', 'exposure_key'];
    protected $casts = ['source' => 'encrypted', 'seconds' => 'integer'];

    public function scopeLibrary($query)
    {
        // Private WAV samples have dedicated players outside the song library.
        return $query->where('status', '!=', 'retired')->where(function ($songs) {
            $songs->whereNull('storage_key')->orWhere('storage_key', 'not like', 'admin/music-lab/%.wav');
        })->where(function ($songs) {
            $songs->where('status', '!=', 'pending')->orWhere('title', 'not like', 'Private listening · %');
        });
    }
}
