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
}
