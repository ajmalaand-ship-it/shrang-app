<?php

namespace App\Services;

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
    public function checkAndReserve(User $user, string $jobType, string $generationJobId, ?int $songLength = null, ?int $overrideCost = null): array
    {
        $existing = \App\Models\CreditReservation::where('generation_job_id',$generationJobId)->where('user_id',$user->id)->whereIn('status',['held','committed'])->first();
        if ($existing) return ['ok'=>true,'cost'=>(int)$existing->amount];
        $cost = $overrideCost ?? ($jobType === 'song' && $songLength !== null
            ? $this->settings->songCreditCost($songLength)
            : $this->settings->creditCost($jobType));
        $spendable = $this->credits->spendableBalance($user);

        if ($spendable < $cost) {
            return [
                'ok' => false,
                'message' => \App\Services\ArabicCount::label('ui.credits_messages.insufficient_credits_you_need_cost_credits_but', ['cost' => $cost, 'balance' => $spendable]),
                'error_code' => 'billing_insufficient_credits',
            ];
        }

        try {
            $reserved = $this->credits->checkAndReserve($user, $jobType, $generationJobId, $cost);
        } catch (\Throwable) {
            return [
                'ok' => false,
                'message' => __('ui.credits_messages.could_not_reserve_credits_please_try_again'),
                'error_code' => 'billing_reservation_error',
            ];
        }

        if (! $reserved) {
            return [
                'ok' => false,
                'message' => __('ui.credits_messages.could_not_reserve_credits_please_try_again'),
                'error_code' => 'billing_reservation_error',
            ];
        }

        return [
            'ok' => true,
            'cost' => $cost,
        ];
    }

    public function completeAfterDurableOutput(string $generationJobId, string $expectedMediaType, array $clipUpdates = []): int
    {
        $coverJob = $expectedMediaType === 'cover_image' ? GenerationJob::findOrFail($generationJobId) : null;
        $managedCover = $coverJob && in_array($coverJob->request_metadata['cover_mode'] ?? '', ['automatic','paid_new'], true);
        $asset = MediaAsset::query()
            ->where('generation_job_id', $generationJobId)
            ->where('type', $expectedMediaType)
            ->where('is_temp', false)
            ->whereIn('lifecycle_status', $managedCover ? ['ready','retired'] : ['ready'])
            ->where('file_size_bytes', '>', 0)
            ->latest()
            ->first();
        if (! $asset || ($asset->lifecycle_status === 'retired' && !($asset->metadata['cover_version'] ?? false)) || ! in_array((string) $asset->storage_disk, [config('media.public_disk'), config('media.private_disk')], true)
            || (string) $asset->storage_key === ''
            || ! Storage::disk($asset->storage_disk)->exists($asset->storage_key)
            || Storage::disk($asset->storage_disk)->size($asset->storage_key) <= 0) {
            throw new \RuntimeException('Durable expected media must exist before billing commit.');
        }

        return DB::transaction(function () use ($generationJobId, $clipUpdates, $expectedMediaType): int {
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
                'progress_stage' => 'done',
                'credits_charged' => $charged,
                'completed_at' => now(),
                ...($expectedMediaType === 'song_audio' ? ['audio_saved_at'=>now()] : []),
            ]);
            if ($job->clip_id && $clipUpdates !== []) {
                Clip::query()->whereKey($job->clip_id)->update($clipUpdates);
            }

            return $charged;
        });
    }
}
