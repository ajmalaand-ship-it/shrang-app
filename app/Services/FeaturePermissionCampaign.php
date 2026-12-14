<?php

namespace App\Services;

use App\Mail\ShrangTransactionalMail;
use App\Models\AdminSetting;
use App\Models\AuditLog;
use App\Models\Clip;
use App\Models\FeaturePermissionReview;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

final class FeaturePermissionCampaign
{
    public const ACTIVATED = 'feature_permission_grace_started_at';

    public function __construct(private readonly MediaStorageService $storage) {}

    public function deadline(): ?Carbon
    {
        $started = AdminSetting::where('key', self::ACTIVATED)->value('value');

        return $started ? Carbon::parse($started)->addDays(30) : null;
    }

    public function pending()
    {
        return FeaturePermissionReview::whereIn('source', ['admin', 'unknown'])
            ->whereNull('invited_at')->whereNull('expired_at')
            ->whereHas('clip', fn ($query) => $query->where('allow_shrang_feature', false)
                ->whereHas('user', fn ($user) => $user->where('is_active', true)->whereNull('deletion_started_at')
                    ->whereNotNull('email')))
            ->with('clip:id,user_id,title,lyrics_input');
    }

    public function sendToOwner(string $userId): void
    {
        $reviews = $this->pending()->whereHas('clip', fn ($query) => $query->where('user_id', $userId))->get();
        if ($reviews->isEmpty()) {
            return;
        }

        [$email, $songs, $locale] = DB::transaction(function () use ($userId, $reviews): array {
            $owner = AccountWriteGuard::lock($userId);
            if (! $owner->is_active || ! $owner->email) {
                return [null, [], 'en'];
            }
            $songs = [];
            foreach ($reviews as $record) {
                $clip = Clip::whereKey($record->clip_id)->lockForUpdate()->first();
                $review = FeaturePermissionReview::whereKey($record->id)->lockForUpdate()->first();
                if (! $clip || ! $review || $review->invited_at || $review->expired_at || $clip->allow_shrang_feature) {
                    continue;
                }
                $review->update(['invited_at' => now()]);
                $songs[] = [
                    'title' => $clip->display_title,
                    'keep' => URL::temporarySignedRoute('feature-permission.answer', now()->addDays(60), ['review' => $review, 'choice' => 'keep']),
                    'stop' => URL::temporarySignedRoute('feature-permission.answer', now()->addDays(60), ['review' => $review, 'choice' => 'stop']),
                ];
            }

            return [$owner->email, $songs, $owner->preferredLocale()];
        });
        if ($songs === []) {
            return;
        }
        try {
            VitalMail::send('Feature permission', fn () => Mail::send((new ShrangTransactionalMail(__('pages.mail.feature_subject'), 'emails.feature-permission', [
                'songs' => $songs,
            ], subjectKey: 'pages.mail.feature_subject'))->locale($locale)->to($email)->replyTo('support@shrang.com', 'Shrang Support')));
        } catch (\Throwable) {
            // A timeout can follow provider acceptance. Preserve the reservation to prevent duplicate invites.
            Log::warning('Feature permission email delivery could not be confirmed.', ['owner_id' => $userId]);
        }
    }

    public function respond(FeaturePermissionReview $review, string $choice): void
    {
        $this->change($review, $choice);
    }

    public function expire(): void
    {
        $deadline = $this->deadline();
        if (! app(LegalSettings::class)->enabled() || ! $deadline || now()->lt($deadline)) {
            return;
        }
        FeaturePermissionReview::whereNull('expired_at')
            ->whereHas('clip', fn ($clip) => $clip->where('visibility', 'public')->where('allow_shrang_feature', false))
            ->eachById(function (FeaturePermissionReview $review): void {
                try {
                    $this->change($review, 'expire');
                } catch (\Throwable) {
                    Log::warning('Feature permission expiry requires retry.', ['clip_id' => $review->clip_id]);
                }
            });
    }

    private function change(FeaturePermissionReview $review, string $choice): void
    {
        $ownerId = (string) $review->clip->user_id;
        $move = null;
        try {
            DB::transaction(function () use ($review, $choice, $ownerId, &$move): void {
                AccountWriteGuard::lock($ownerId);
                $clip = Clip::whereKey($review->clip_id)->lockForUpdate()->firstOrFail();
                $review = FeaturePermissionReview::whereKey($review->id)->lockForUpdate()->firstOrFail();

                if ($choice === 'expire') {
                    $live = AdminSetting::where('key', LegalSettings::LIVE)->lockForUpdate()->value('value');
                    if (! filter_var($live, FILTER_VALIDATE_BOOLEAN) || $review->expired_at
                        || $clip->allow_shrang_feature || $clip->visibility !== 'public') {
                        return;
                    }
                } else {
                    abort_unless($review->invited_at && ! $review->answered_at, 410);
                }

                $changes = ['allow_shrang_feature' => $choice === 'keep'];
                if ($choice !== 'keep') {
                    $changes['visibility'] = 'private';
                }
                $before = $clip->only(['visibility', 'allow_shrang_feature']);
                if ($clip->visibility === 'public' && $choice !== 'keep') {
                    $move = $this->storage->prepareClipMove($clip, $changes);
                    $this->storage->commitPreparedMove($move, $clip, ['visibility' => 'private']);
                    $clip->forceFill(['allow_shrang_feature' => false])->save();
                } else {
                    $clip->forceFill($changes)->save();
                }
                $review->update([$choice === 'expire' ? 'expired_at' : 'answered_at' => now()]);
                AuditLog::create([
                    'actor_id' => $choice === 'expire' ? null : $ownerId,
                    'actor_type' => 'system',
                    'action' => 'feature_permission.'.$choice,
                    'target_type' => 'clip', 'target_id' => $clip->id,
                    'before' => $before, 'after' => $clip->only(['visibility', 'allow_shrang_feature']),
                    'created_at' => now(),
                ]);
            });
        } catch (\Throwable $error) {
            $this->storage->discardPreparedMove($move);
            throw $error;
        }
        if ($move !== null) {
            $this->storage->finishPreparedMove($move);
        }
    }
}
