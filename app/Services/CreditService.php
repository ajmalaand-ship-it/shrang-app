<?php

namespace App\Services;

use App\Models\CreditReservation;
use App\Models\CreditTransaction;
use App\Models\GenerationJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreditService
{
    public function __construct(private readonly AdminSettingsService $settings) {}

    public function spendableBalance(User $user): int
    {
        $held = CreditReservation::where('user_id', $user->id)
            ->where('status', 'held')
            ->where('expires_at', '>', now())
            ->sum('amount');

        return max(0, $user->credit_balance - $held);
    }

    public function checkAndReserve(User $user, string $jobType, string $generationJobId): bool
    {
        $cost = $this->settings->creditCost($jobType);

        return DB::transaction(function () use ($user, $cost, $generationJobId) {
            $freshUser = User::where('id', $user->id)->lockForUpdate()->first();
            $existing = CreditReservation::where('generation_job_id', $generationJobId)
                ->lockForUpdate()
                ->first();
            if ($existing) {
                $matches = $existing->user_id === $freshUser->id
                    && (int) $existing->amount === $cost
                    && in_array($existing->status, ['held', 'committed'], true);
                if ($matches) {
                    GenerationJob::whereKey($generationJobId)->update(['credits_reserved' => $cost]);
                }

                return $matches;
            }
            $held = CreditReservation::where('user_id', $freshUser->id)
                ->where('status', 'held')
                ->where('expires_at', '>', now())
                ->sum('amount');
            $spendable = max(0, $freshUser->credit_balance - $held);
            if ($spendable < $cost) {
                return false;
            }
            CreditReservation::create([
                'user_id' => $freshUser->id,
                'generation_job_id' => $generationJobId,
                'amount' => $cost,
                'status' => 'held',
                'expires_at' => now()->addMinutes(config('credits.reservation_ttl_minutes', 10)),
            ]);
            GenerationJob::whereKey($generationJobId)->update(['credits_reserved' => $cost]);

            return true;
        });
    }

    public function commitReservation(string $generationJobId): int
    {
        return DB::transaction(function () use ($generationJobId): int {
            $reservation = CreditReservation::where('generation_job_id', $generationJobId)
                ->lockForUpdate()
                ->first();
            if (! $reservation) {
                GenerationJob::whereKey($generationJobId)
                    ->where('credits_reserved', 0)
                    ->update(['credits_charged' => 0]);

                return 0;
            }
            $existingDebit = CreditTransaction::where('reference_id', $generationJobId)
                ->where('type', 'debit')
                ->lockForUpdate()
                ->get();
            if ($reservation->status === 'committed') {
                if ($existingDebit->count() !== 1 || (int) $existingDebit->first()->amount !== (int) $reservation->amount) {
                    throw new \RuntimeException('Committed reservation does not match exactly one debit ledger entry.');
                }
                GenerationJob::whereKey($generationJobId)->update([
                    'credits_reserved' => $reservation->amount,
                    'credits_charged' => $reservation->amount,
                ]);

                return (int) $reservation->amount;
            }
            if (in_array($reservation->status, ['released', 'expired'], true)) {
                GenerationJob::whereKey($generationJobId)->update(['credits_charged' => 0]);

                return 0;
            }
            if ($reservation->status !== 'held') {
                throw new \RuntimeException('Reservation is not chargeable from its current state.');
            }
            if ($existingDebit->isNotEmpty()) {
                throw new \RuntimeException('Debit exists before reservation commit.');
            }
            $user = User::where('id', $reservation->user_id)->lockForUpdate()->firstOrFail();
            if ((int) $user->credit_balance < (int) $reservation->amount) {
                throw new \RuntimeException('Reserved credit balance is no longer sufficient.');
            }
            $reservation->update(['status' => 'committed', 'committed_at' => now()]);
            $user->decrement('credit_balance', $reservation->amount);
            $job = GenerationJob::whereKey($generationJobId)->first();
            CreditTransaction::create([
                'user_id' => $reservation->user_id,
                'type' => 'debit',
                'amount' => $reservation->amount,
                'reason' => $this->generationReason((string) ($job?->job_class ?? '')),
                'reference_id' => $generationJobId,
            ]);
            GenerationJob::whereKey($generationJobId)->update([
                'credits_reserved' => $reservation->amount,
                'credits_charged' => $reservation->amount,
            ]);

            return (int) $reservation->amount;
        });
    }

    public function releaseReservation(string $generationJobId): void
    {
        CreditReservation::where('generation_job_id', $generationJobId)
            ->where('status', 'held')
            ->update(['status' => 'released', 'released_at' => now()]);
    }

    public function manualAdjust(User $user, int $amount, string $reason, string $adminId): void
    {
        DB::transaction(function () use ($user, $amount, $reason) {
            $user->increment('credit_balance', $amount);
            CreditTransaction::create([
                'user_id' => $user->id,
                'type' => $amount >= 0 ? 'credit' : 'debit',
                'amount' => abs($amount),
                'reason' => $reason,
            ]);
        });
    }

    public function history(User $user, int $perPage = 20)
    {
        return CreditTransaction::where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }

    private function generationReason(string $jobClass): string
    {
        return match (true) {
            str_ends_with($jobClass, 'GenerateBedMusicJob') => 'bed_music_generation',
            str_ends_with($jobClass, 'GenerateCoverImageJob') => 'cover_generation',
            str_ends_with($jobClass, 'GenerateReelJob') => 'reel_generation',
            default => 'song_generation',
        };
    }
}
