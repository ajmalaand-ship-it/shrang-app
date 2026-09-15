<?php

namespace App\Providers;

use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\ProductAnalytics;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;
use Throwable;

final class ProductAnalyticsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        User::created(fn (User $user) => $this->observe($user, function () use ($user) {
            $this->defer($user, 'account_created', (string) $user->id, 'account:'.$user->id.':created', $user->created_at->toISOString());
        }));
        GenerationJob::updated(fn (GenerationJob $job) => $this->observe($job, function () use ($job) {
            if (! $job->wasChanged('status')) {
                return;
            }
            $type = match (class_basename((string) $job->job_class)) {
                'GenerateSongJob' => 'song',
                'GenerateBedMusicJob' => 'bed',
                'GenerateCoverImageJob' => 'cover',
                'GenerateReelJob' => 'reel',
                default => null,
            };
            $state = match ($job->status) {
                'running' => 'started', 'done' => 'succeeded', 'failed' => 'failed', default => null,
            };
            if (! $type || ! $state || ($state === 'started' && ! in_array($type, ['song', 'bed'], true))) {
                return;
            }
            $time = $state === 'started' ? $job->started_at : $job->completed_at;
            if (! $time) {
                return;
            }
            $properties = ['generation_type' => $type, 'credits_reserved' => (int) $job->credits_reserved];
            if (in_array($job->ai_provider, ['lyria', 'gemini', 'elevenlabs', 'stability', 'ffmpeg', 'local'], true)) {
                $properties['provider'] = $job->ai_provider;
            }
            if ($state !== 'started') {
                $properties['result'] = $state === 'succeeded' ? 'success' : 'failed';
                $properties['credits_used'] = (int) $job->credits_charged;
            }
            if ($state === 'failed') {
                // The stored safe code cannot reliably distinguish provider, storage and queue causes.
                $properties['failure_category'] = 'terminal_generation_failure';
            }
            $clip = $job->clip;
            if ($clip && in_array($clip->language, ['ps', 'fa', 'prs', 'ur', 'ar', 'hi', 'en'], true)) {
                $properties['language'] = $clip->language;
            }
            if ($clip && in_array($clip->visibility, ['public', 'private'], true)) {
                $properties['visibility'] = $clip->visibility;
            }
            $this->defer($job, $type.'_generation_'.$state, (string) $job->user_id,
                'job:'.$job->id.':'.$state, $time->toISOString(), $properties);
        }));
        PaymentOrder::updated(fn (PaymentOrder $order) => $this->observe($order, function () use ($order) {
            if (! $order->wasChanged('status') || $order->status !== 'paid' || ! $order->paid_at || ! $order->user_id) {
                return;
            }
            $this->defer($order, 'credit_purchase_completed', (string) $order->user_id,
                'payment:'.$order->id.':completed', $order->paid_at->toISOString(), [
                    'credits_purchased' => (int) $order->purchased_credits,
                    'amount_cents' => (int) $order->amount_cents,
                    'currency' => strtoupper((string) $order->currency),
                    'package_id' => (string) $order->credit_package_id,
                ]);
        }));
        Clip::created(fn (Clip $clip) => $this->observe($clip, function () use ($clip) {
            if ($clip->visibility === 'public') {
                $time = $clip->created_at->toISOString();
                $this->defer($clip, 'clip_published_public', (string) $clip->user_id,
                    'clip:'.$clip->id.':public:'.$time, $time, ['visibility' => 'public']);
            }
        }));
        Clip::updated(fn (Clip $clip) => $this->observe($clip, function () use ($clip) {
            if ($clip->wasChanged('visibility') && $clip->visibility === 'public') {
                $time = $clip->updated_at->toISOString();
                $this->defer($clip, 'clip_published_public', (string) $clip->user_id,
                    'clip:'.$clip->id.':public:'.$time, $time, ['visibility' => 'public']);
            }
        }));
    }

    private function observe(Model $model, callable $prepare): void
    {
        try {
            if (config('analytics.posthog_token')) {
                $prepare();
            }
        } catch (Throwable) {
            // Includes property extraction and callback registration failures.
        }
    }

    private function defer(Model $model, string $event, string $userId, string $key, string $time, array $properties = []): void
    {
        // Snapshot scalar truth now; nested rollback discards the callback. No network while locks are held.
        $send = static function () use ($event, $userId, $key, $time, $properties): void {
            try {
                app(ProductAnalytics::class)->capture($event, $userId, $key, $time, $properties);
            } catch (Throwable) {
                // Container resolution is also best-effort.
            }
        };
        $connection = $model->getConnection();
        if ($connection->transactionLevel() > 0) {
            $connection->afterCommit($send);
        } else {
            $send();
        }
    }
}
