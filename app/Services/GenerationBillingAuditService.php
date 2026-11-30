<?php

namespace App\Services;

use App\Models\CreditReservation;
use App\Models\CreditTransaction;
use App\Models\GenerationJob;

final class GenerationBillingAuditService
{
    public function audit(array $generationJobIds): array
    {
        return collect($generationJobIds)->map(function (string $id): array {
            $job = GenerationJob::query()->whereKey($id)->first();
            if (! $job) {
                return [
                    'job_ref' => substr(hash('sha256', $id), 0, 12),
                    'found' => false,
                    'classification' => 'unknown/unrecoverable',
                    'manual_review' => true,
                    'recommended_correction' => 'Confirm the exact job identifier; no correction can be inferred.',
                ];
            }
            $reservations = CreditReservation::query()->where('generation_job_id', $id)->get();
            $debits = CreditTransaction::query()->where('reference_id', $id)->where('type', 'debit')->get();
            $reservationStatuses = $reservations->pluck('status')->map(fn ($status): string => (string) $status)->sort()->values()->all();
            $reservationAmount = (int) $reservations->sum('amount');
            $debitAmount = (int) $debits->sum('amount');
            $metadataCharged = (int) ($job->credits_charged ?? 0);
            $metadataReserved = (int) $job->credits_reserved;
            $committed = $reservations->count() === 1 && $reservations->first()->status === 'committed';
            $released = $reservations->count() === 1 && in_array($reservations->first()->status, ['released', 'expired'], true);
            $matchingDebit = $debits->count() === 1 && $debitAmount === (int) ($reservations->first()?->amount ?? -1);

            $classification = 'manual review';
            $manualReview = true;
            $contradiction = 'Reservation, ledger, and job metadata require manual comparison.';
            $recommendation = 'Do not mutate automatically; establish authoritative payment and generation evidence.';
            if ($committed && $matchingDebit) {
                $manualReview = false;
                $classification = 'safe correction';
                $consistent = $metadataReserved === $debitAmount && $metadataCharged === $debitAmount;
                $contradiction = $consistent ? 'none' : 'Job metadata disagrees with the committed reservation and matching debit.';
                $recommendation = $consistent ? 'No correction required.' : 'Synchronize GenerationJob credit metadata to the authoritative debit amount.';
            } elseif ($released && $debits->isEmpty()) {
                $manualReview = false;
                $classification = 'safe correction';
                $contradiction = $metadataCharged > 0 ? 'Released reservation has stale charged metadata but no debit.' : 'none';
                $recommendation = $metadataCharged > 0 ? 'Set charged metadata to zero; preserve released reservation and ledger.' : 'No financial correction required.';
            } elseif ($reservations->isEmpty() && $debits->isEmpty() && app(SongCoverService::class)->isIncluded($job) && $metadataReserved === 0 && $metadataCharged === 0) {
                $classification = 'safe correction'; $manualReview = false;
                $contradiction = 'none'; $recommendation = 'Included automatic cover: no separate reservation, debit or correction required.';
            } elseif ($reservations->isEmpty() && $debits->isEmpty()) {
                $classification = 'unknown/unrecoverable';
                $contradiction = $metadataReserved > 0
                    ? 'Job declares reserved credits without reservation or debit evidence.'
                    : 'No reservation or ledger evidence exists.';
                $recommendation = 'Do not infer a charge, release, or refund; require external/manual evidence.';
            } elseif ($debits->count() > 1) {
                $contradiction = 'Multiple debit ledger entries reference one generation job.';
                $recommendation = 'Manual financial review required; ledger correction must be separately approved.';
            }

            return [
                'job_ref' => substr(hash('sha256', $id), 0, 12),
                'found' => true,
                'reservation_truth' => ['count' => $reservations->count(), 'statuses' => $reservationStatuses, 'amount' => $reservationAmount],
                'ledger_truth' => ['debit_count' => $debits->count(), 'debit_amount' => $debitAmount],
                'job_metadata' => ['credits_reserved' => $metadataReserved, 'credits_charged' => $job->credits_charged === null ? null : $metadataCharged],
                'contradiction' => $contradiction,
                'recommended_correction' => $recommendation,
                'classification' => $classification,
                'manual_review' => $manualReview,
            ];
        })->all();
    }
}
