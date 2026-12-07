<?php

namespace App\Services;

use App\Models\Clip;
use Closure;
use Illuminate\Support\Facades\DB;
final class ShowcasePublication
{
    public function place(Closure $operation): void
    {
        $publish = static function (Clip $clip): void {
            $clip->update(['visibility' => 'public']);
        };

        DB::transaction(fn () => $operation($publish));
    }
}
