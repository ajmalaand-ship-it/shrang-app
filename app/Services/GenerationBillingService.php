<?php

namespace App\Services;

use App\Models\AiUsageLog;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class GenerationBillingService
{
    public function __construct(
        private readonly AdminSettingsService $settings,
        private readonly CreditService $credits,
    ) {}

    /**
     * Check spendable balance and reserve credits for a generation action.
     *
     * Returns ['ok' => true, 'cost' => int] on success.
     * Returns ['ok' => false, 'message' => string] on failure.
     */
    public function checkAndReserve(User $user, string $jobType, string $generationJobId): array
    {
        $cap = $this->settings->dailySpendCap();
        $todaySpend = AiUsageLog::whereDate('created_at', today())->sum('provider_cost_usd');
        if ($cap > 0 && $todaySpend >= $cap) {
            return [
                'ok' => false,
                'message' => "Daily AI spend cap of ${$cap} reached. Generations are paused until tomorrow.",
            ];
        }

        $cost = $this->settings->creditCost($jobType);
        $spendable = $this->credits->spendableBalance($user);

        if ($spendable < $cost) {
            return [
                'ok' => false,
                'message' => "Insufficient credits. You need {$cost} credits but have {$spendable}.",
            ];
        }

        $reserved = $this->credits->checkAndReserve($user, $jobType, $generationJobId);

        if (! $reserved) {
            return [
                'ok' => false,
                'message' => 'Could not reserve credits. Please try again.',
            ];
        }

        return [
            'ok' => true,
            'cost' => $cost,
        ];
    }

    public function completeAfterDurableOutput(string $generationJobId, string $expectedMediaType, array $clipUpdates = []): int
    {
        $asset = MediaAsset::query()
            ->where('generation_job_id', $generationJobId)
            ->where('type', $expectedMediaType)
            ->where('is_temp', false)
            ->where('lifecycle_status', 'ready')
            ->where('file_size_bytes', '>', 0)
            ->latest()
            ->first();
        if (! $asset || ! in_array((string) $asset->storage_disk, [config('media.public_disk'), config('media.private_disk')], true)
            || (string) $asset->storage_key === ''
            || ! Storage::disk($asset->storage_disk)->exists($asset->storage_key)
            || Storage::disk($asset->storage_disk)->size($asset->storage_key) <= 0) {
            throw new \RuntimeException('Durable expected media must exist before billing commit.');
        }

        return DB::transaction(function () use ($generationJobId, $clipUpdates): int {
            $job = GenerationJob::query()->whereKey($generationJobId)->lockForUpdate()->firstOrFail();
            if ($job->status === 'done') {
                return $this->credits->commitReservation($generationJobId);
            }
            if (! in_array($job->status, ['pending', 'running'], true)) {
                throw new \RuntimeException('Only active generation jobs can complete billing.');
            }
            $charged = $this->credits->commitReservation($generationJobId);
            $job->update([
                'status' => 'done',
                'progress_pct' => 100,
                'credits_charged' => $charged,
                'completed_at' => now(),
            ]);
            if ($job->clip_id && $clipUpdates !== []) {
                Clip::query()->whereKey($job->clip_id)->update($clipUpdates);
            }

            return $charged;
        });
    }
}
