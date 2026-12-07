<?php

namespace App\Services;

use App\Models\Clip;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ShowcasePublication
{
    public function __construct(private readonly MediaStorageService $storage) {}

    public function place(Closure $operation): void
    {
        $moves = [];
        $publish = function (Clip $clip) use (&$moves): void {
            if ($clip->visibility === 'public') {
                return;
            }

            $changes = ['visibility' => 'public'];
            $move = $this->storage->prepareClipMove($clip, $changes);
            $moves[$clip->id] = [$clip->user_id, $move];
            $this->storage->commitPreparedMove($move, $clip, $changes);
        };

        try {
            DB::transaction(fn () => $operation($publish));
        } catch (Throwable $error) {
            foreach ($moves as $id => [, $move]) {
                if (! Clip::whereKey($id)->where('visibility', 'public')->exists()) {
                    $this->storage->discardPreparedMove($move);
                }
            }

            throw $error;
        }

        foreach ($moves as $id => [$owner, $move]) {
            try {
                DB::transaction(function () use ($id, $owner, $move): void {
                    AccountWriteGuard::lock($owner);
                    $clip = Clip::whereKey($id)->lockForUpdate()->first();
                    if ($clip?->visibility === 'public' && $clip->moderation_status === 'active') {
                        $this->storage->finishPreparedMove($move);
                    }
                });
            } catch (Throwable $error) {
                // The placement has committed. Leave any remaining source intact for review.
                report($error);
            }
        }
    }
}
