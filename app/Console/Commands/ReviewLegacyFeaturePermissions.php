<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Clip;
use App\Models\ClipFeature;
use App\Models\FeaturePermissionReview;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ReviewLegacyFeaturePermissions extends Command
{
    protected $signature = 'features:review-legacy {--apply : Record attribution and grant proven owner permission}';

    protected $description = 'Classify the existing public and featured clips without changing visibility';

    public function handle(): int
    {
        $counts = ['owner' => 0, 'admin' => 0, 'unknown' => 0];
        $features = ClipFeature::pluck('featured_by', 'clip_id');
        $records = AuditLog::where(function ($query): void {
            $query->where('target_type', 'clip')->orWhere('action', 'like', 'POST admin/clips/%/publish');
        })->latest('created_at')->get(['actor_id', 'actor_type', 'action', 'target_id', 'before', 'after']);
        $events = $records->filter(fn (AuditLog $log) => $log->actor_id
            && ($log->target_id && ($log->after['visibility'] ?? null) === 'public' && ($log->before['visibility'] ?? null) !== 'public'
                || preg_match('~^POST admin/clips/[^/]+/publish$~D', $log->action)))
            ->groupBy(fn (AuditLog $log) => $log->target_id ?: explode('/', $log->action)[2]);

        Clip::where(fn ($query) => $query->where('visibility', 'public')->orWhereIn('id', $features->keys()))->chunkById(100,
            function ($clips) use (&$counts, $events, $features): void {
                foreach ($clips as $clip) {
                    $event = $events->get($clip->id)?->first();
                    $source = match (true) {
                        ($event?->actor_type === 'user' || $event?->action === 'clip.owner_published') && (string) $event->actor_id === (string) $clip->user_id => 'owner',
                        $event?->actor_type === 'admin' || (bool) $features->get($clip->id) => 'admin',
                        default => 'unknown',
                    };
                    if ($this->option('apply')) {
                        DB::transaction(function () use ($clip, &$source): void {
                            $current = Clip::whereKey($clip->id)->lockForUpdate()->firstOrFail();
                            $review = FeaturePermissionReview::firstOrCreate(['clip_id' => $current->id], ['source' => $source]);
                            $source = $review->source;
                            if ($review->wasRecentlyCreated && $source === 'owner') {
                                $current->forceFill(['allow_shrang_feature' => true])->save();
                            }
                        });
                    }
                    $counts[$source]++;
                }
            });

        foreach ($counts as $source => $count) {
            $this->line($source.' '.$count);
        }

        return self::SUCCESS;
    }
}
