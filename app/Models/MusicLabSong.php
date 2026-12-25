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

    public const TRIAL = 'Lyria trial · ';

    public function isLyriaTrial(): bool
    {
        return str_starts_with($this->title, self::TRIAL) && str_ends_with($this->title, $this->id);
    }

    public function trial(): array
    {
        abort_unless($this->isLyriaTrial() && $this->status !== 'retired', 404);

        return json_decode($this->source, true, flags: JSON_THROW_ON_ERROR);
    }

    public function scopeLibrary($query)
    {
        // Private WAV samples have dedicated players outside the song library.
        return $query->where('title', 'not like', self::TRIAL.'%')->where('status', '!=', 'retired')->where(function ($songs) {
            $songs->whereNull('storage_key')->orWhere('storage_key', 'not like', 'admin/music-lab/%.wav');
        })->where(function ($songs) {
            $songs->where('status', '!=', 'pending')->orWhere('title', 'not like', 'Private listening · %');
        });
    }
}
