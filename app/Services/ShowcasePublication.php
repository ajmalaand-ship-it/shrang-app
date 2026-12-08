<?php

namespace App\Services;

use App\Models\Clip;
use Closure;
use Illuminate\Support\Facades\DB;
final class ShowcasePublication
{
    public function __construct(private readonly FileRetention $retention) {}

    public function place(Closure $operation): void
    {
        $publish = static function (Clip $clip): void {
            $clip->update(['visibility' => 'public']);
        };

        DB::transaction(function () use ($operation, $publish): void {
            $options = $this->retention->options(lock: true);
            $this->retention->syncExemptions($options);
            $operation($publish);
            $this->retention->syncExemptions($options);
        }, 3);
    }
}
