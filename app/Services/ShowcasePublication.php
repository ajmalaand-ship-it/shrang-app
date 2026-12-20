<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\DB;

final class ShowcasePublication
{
    public function place(Closure $operation): void
    {
        DB::transaction($operation, 3);
    }
}
