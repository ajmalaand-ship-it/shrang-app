<?php

namespace App\Services;

use App\Models\Clip;
use Illuminate\Support\Facades\DB;

final class ClipShareService
{
    public function resolve(string $token): Clip
    {
        abort_unless(preg_match('/\A[a-f0-9]{24}\z/', $token), 404);

        return Clip::where('share_token', $token)->whereNull('file_expiry_started_at')->whereNull('files_expired_at')->where('status', 'ready')->where('moderation_status', 'active')
            ->whereHas('user', fn ($q) => $q->where('is_active', true))->firstOrFail();
    }

    public function ownerUrl(Clip $clip): string
    {
        return DB::transaction(function () use ($clip): string {
            $owner = AccountWriteGuard::lock((string) $clip->user_id);
            abort_unless($owner->is_active, 404);
            $clip = Clip::whereKey($clip->id)->lockForUpdate()->firstOrFail();
            abort_unless(! $clip->filesUnavailable() && $clip->status === 'ready' && $clip->moderation_status === 'active', 404);
            if ($clip->visibility === 'public') {
                return route('player.show', $clip->slug);
            }
            if (! $clip->share_token) {
                do {
                    $token = bin2hex(random_bytes(12));
                } while (Clip::where('share_token', $token)->exists());
                $clip->forceFill(['share_token' => $token])->save();
            }

            return route('player.share', ['share_token' => $clip->share_token]);
        });
    }
}
