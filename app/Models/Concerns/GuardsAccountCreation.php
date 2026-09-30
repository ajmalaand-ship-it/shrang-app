<?php

namespace App\Models\Concerns;

use App\Services\AccountWriteGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

trait GuardsAccountCreation
{
    protected function performInsert(Builder $query)
    {
        return DB::transaction(function () use ($query) {
            AccountWriteGuard::lock((string) $this->user_id);

            return parent::performInsert($query);
        });
    }
}
