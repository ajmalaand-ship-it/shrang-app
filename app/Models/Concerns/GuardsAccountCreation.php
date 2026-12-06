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

            if ($clipId = $this->getAttribute('clip_id')) {
                $clip = \App\Models\Clip::find($clipId);
                if ($clip?->filesUnavailable()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['clip' => 'This clip’s files are no longer available.']);
                }
            }

            return parent::performInsert($query);
        });
    }
}
