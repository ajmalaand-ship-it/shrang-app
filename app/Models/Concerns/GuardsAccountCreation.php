<?php

namespace App\Models\Concerns;

use App\Services\AccountWriteGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait GuardsAccountCreation
{
    protected function performInsert(Builder $query)
    {
        if (! Schema::hasColumn('users', 'deletion_started_at')) {
            return parent::performInsert($query);
        }

        return DB::transaction(function () use ($query) {
            AccountWriteGuard::lock((string) $this->user_id);

            return parent::performInsert($query);
        });
    }
}
