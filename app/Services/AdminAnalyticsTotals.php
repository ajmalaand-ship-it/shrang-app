<?php

namespace App\Services;

use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Models\GenerationJob;
use App\Models\PaymentOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Collection;
use Ramsey\Uuid\Uuid;

final class AdminAnalyticsTotals
{
    public function dashboard(int $days, CarbonImmutable $end, ReportAccounts $accounts): array
    {
        $start = $end->subDays($days);

        return [
            'current' => $this->period($start, $end, $accounts),
            'previous' => $this->period($start->subDays($days), $start, $accounts),
        ];
    }

    public function period(CarbonImmutable $start, CarbonImmutable $end, ReportAccounts $accounts): array
    {
        $jobs = $accounts->apply(GenerationJob::query())->whereIn('status', ['done', 'failed'])
            ->where('completed_at', '>=', $start)->where('completed_at', '<', $end);

        $songs = $this->songOutcomes((clone $jobs)->where('job_class', GenerateSongJob::class)
            ->get(['id', 'user_id', 'clip_id', 'status', 'created_at', 'completed_at', 'retry_request']));

        $other = $jobs->whereIn('job_class', [GenerateBedMusicJob::class, GenerateCoverImageJob::class, GenerateReelJob::class])
            ->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $successful = $songs->sum() + (int) ($other['done'] ?? 0);
        $completed = $songs->count() + (int) $other->sum();

        // paid_at records completion even when a later refund changes the status.
        $purchases = $accounts->apply(PaymentOrder::query())->where('paid_at', '>=', $start)->where('paid_at', '<', $end)
            ->selectRaw('COUNT(*) AS purchases, COALESCE(SUM(purchased_credits), 0) AS credits')
            ->selectRaw('COALESCE(SUM(CASE WHEN UPPER(currency) = ? THEN amount_cents ELSE 0 END), 0) AS cents', ['USD'])
            ->first();
        $cents = (int) $purchases->cents;

        return [
            'accounts' => $accounts->apply(User::query(), 'users.id')->where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
            'successful_songs' => $songs->sum(),
            'failed_songs' => $songs->count() - $songs->sum(),
            'success_rate' => $completed ? number_format(100 * $successful / $completed, 1).'%' : '—',
            'purchases' => (int) $purchases->purchases,
            'amount' => number_format(intdiv($cents, 100), 0, '.', ',').'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT).' USD',
            'credits' => (int) $purchases->credits,
        ];
    }

    private function songOutcomes(Collection $jobs): Collection
    {
        $failedByUser = $jobs->where('status', 'failed')->whereNotNull('clip_id')->groupBy('user_id');
        $retryParents = [];
        foreach ($jobs as $job) {
            $parent = $this->retryParent($job, $failedByUser->get($job->user_id, collect()));
            if ($parent !== null) {
                $retryParents[$job->clip_id] = $parent;
            }
        }

        return $jobs->groupBy(function (GenerationJob $job) use ($retryParents) {
            $song = $job->clip_id ?? $job->id;
            while (isset($retryParents[$song])) {
                $song = $retryParents[$song];
            }

            return $song;
        })->map(fn (Collection $song) => (int) $song->contains('status', 'done'));
    }

    private function retryParent(GenerationJob $job, Collection $failed): ?string
    {
        if ($failed->isEmpty() || $job->clip_id === null || $job->getRawOriginal('retry_request') === null) {
            return null;
        }
        try {
            $replay = $job->retry_request;
        } catch (DecryptException) {
            return null;
        }
        if (($replay['route'] ?? null) !== 'create.song' || ! is_array($replay['input'] ?? null)) {
            return null;
        }

        // Progress retries use a token derived from the failed job. Rebuild the
        // saved submission ID to identify retries that created a fresh clip.
        $input = $replay['input'];
        ksort($input);
        $path = ltrim(route('create.song', absolute: false), '/');
        foreach ($failed as $parent) {
            if ($parent->clip_id === $job->clip_id || $parent->completed_at->gt($job->created_at)) {
                continue;
            }
            $token = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, 'shrang:progress-retry:'.$parent->id);
            $id = (string) Uuid::uuid5(Uuid::NAMESPACE_URL, json_encode([
                (string) $job->user_id, $path, $token, $input,
            ], JSON_THROW_ON_ERROR));
            if ($id === $job->id) {
                return $parent->clip_id;
            }
        }

        return null;
    }

}
