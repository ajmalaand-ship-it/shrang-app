<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\CreditReservation;
use App\Models\CreditTransaction;
use App\Models\GenerationJob;
use App\Models\MediaAsset;

final class StaleGenerationDryRunService
{
    public function classify(GenerationJob $job): array
    {
        $clip = $job->clip_id ? Clip::find($job->clip_id) : null;
        $expectedType = $this->expectedMediaType((string) $job->job_class);
        $assets = $clip
            ? MediaAsset::query()->where('clip_id', $clip->id)->where('type', $expectedType)->get()
            : collect();
        $durableAssets = $assets->filter(fn (MediaAsset $asset): bool => ! $asset->is_temp
            && (string) $asset->storage_key !== ''
            && (int) $asset->file_size_bytes > 0
        );
        $reservations = CreditReservation::query()->where('generation_job_id', $job->id)->get();
        $debits = CreditTransaction::query()
            ->where('reference_id', $job->id)
            ->where('type', 'debit')
            ->get();

        $billing = $this->billingEvidence($job, $reservations, $debits, $durableAssets->isNotEmpty());
        $active = in_array($job->status, ['pending', 'running'], true);
        $hasDurableOutput = $durableAssets->isNotEmpty();
        $releasedWithoutDebit = $reservations->count() === 1
            && $reservations->first()->status === 'released'
            && $debits->isEmpty();

        $classifications = [];
        if (! $clip) {
            $classifications[] = 'orphan job';
        }
        if ($active && $hasDurableOutput) {
            $classifications[] = 'media-exists-but-status-stale';
        }
        if ($active && ! $hasDurableOutput && $clip?->status === 'processing') {
            $classifications[] = 'maybe recoverable';
        }
        if ($active && ! $hasDurableOutput && $clip?->status === 'failed' && $releasedWithoutDebit && ! $billing['risk']) {
            $classifications[] = 'safe terminal failure';
        }
        if ($billing['risk']) {
            $classifications[] = 'billing-risk';
        }

        $manual = ! in_array('safe terminal failure', $classifications, true)
            && ($active || ! $clip || $billing['risk']);
        if ($manual) {
            $classifications[] = 'needs manual review';
        }
        if ($classifications === []) {
            $classifications[] = 'needs manual review';
        }

        [$action, $reason, $automaticSafe, $decision] = $this->proposal(
            $job,
            $clip,
            $classifications,
            $hasDurableOutput,
        );

        return [
            'job_id' => $job->id,
            'age_hours' => $job->created_at ? $job->created_at->diffInHours(now()) : null,
            'current_job_state' => $job->status,
            'clip_state' => $clip?->status ?? 'missing',
            'media_evidence' => [
                'expected_type' => $expectedType,
                'matching_assets' => $assets->count(),
                'durable_assets' => $durableAssets->count(),
                'durable_output' => $hasDurableOutput,
            ],
            'billing_evidence' => $billing['summary'],
            'billing_risk_reasons' => $billing['reasons'],
            'classifications' => array_values(array_unique($classifications)),
            'proposed_reconciliation_action' => $action,
            'reason' => $reason,
            'automatic_write_safe' => $automaticSafe,
            'decision' => $decision,
        ];
    }

    private function expectedMediaType(string $jobClass): string
    {
        return match (true) {
            str_ends_with($jobClass, 'GenerateReelJob') => 'reel_video',
            str_ends_with($jobClass, 'GenerateBedMusicJob') => 'bed_audio',
            default => 'song_audio',
        };
    }

    private function billingEvidence(GenerationJob $job, $reservations, $debits, bool $hasDurableOutput): array
    {
        $reasons = [];
        $reservationAmount = (int) $reservations->sum('amount');
        $debitAmount = (int) $debits->sum('amount');
        $statuses = $reservations->pluck('status')->unique()->values()->all();

        if ($reservations->count() > 1) {
            $reasons[] = 'multiple_reservations';
        }
        if ($debits->count() > 1) {
            $reasons[] = 'duplicate_debit';
        }
        if ($reservations->isEmpty() && $debits->isNotEmpty()) {
            $reasons[] = 'debit_without_reservation';
        }
        if ($reservations->where('status', 'released')->isNotEmpty() && $debits->isNotEmpty()) {
            $reasons[] = 'released_with_debit';
        }
        if ($reservations->where('status', 'committed')->isNotEmpty() && $debits->isEmpty()) {
            $reasons[] = 'committed_without_debit';
        }
        if ($reservations->where('status', 'committed')->isNotEmpty() && $debitAmount !== $reservationAmount) {
            $reasons[] = 'committed_amount_mismatch';
        }
        if ((int) ($job->credits_charged ?? 0) > 0 && (int) $job->credits_charged !== $debitAmount) {
            $reasons[] = 'declared_charge_mismatch';
        }
        if (! $hasDurableOutput && $debits->isNotEmpty()) {
            $reasons[] = 'debited_without_durable_output';
        }

        $summary = [
            'reservation_count' => $reservations->count(),
            'reservation_statuses' => $statuses,
            'reservation_amount' => $reservationAmount,
            'debit_count' => $debits->count(),
            'debit_amount' => $debitAmount,
            'job_credits_reserved' => (int) $job->credits_reserved,
            'job_credits_charged' => $job->credits_charged === null ? null : (int) $job->credits_charged,
            'state' => $this->billingState($reservations, $debits, $reservationAmount, $debitAmount),
        ];

        return ['summary' => $summary, 'risk' => $reasons !== [], 'reasons' => $reasons];
    }

    private function billingState($reservations, $debits, int $reservationAmount, int $debitAmount): string
    {
        if ($reservations->isEmpty() && $debits->isEmpty()) {
            return 'unresolved_no_evidence';
        }
        if ($reservations->count() === 1 && $reservations->first()->status === 'released' && $debits->isEmpty()) {
            return 'released_no_debit';
        }
        if ($reservations->count() === 1 && $reservations->first()->status === 'held' && $debits->isEmpty()) {
            return 'held';
        }
        if ($reservations->count() === 1 && $reservations->first()->status === 'committed' && $debits->count() === 1 && $reservationAmount === $debitAmount) {
            return 'committed_single_debit';
        }

        return 'inconsistent';
    }

    private function proposal(GenerationJob $job, ?Clip $clip, array $categories, bool $hasDurableOutput): array
    {
        if (in_array('safe terminal failure', $categories, true)) {
            return ['mark_job_failed_preserve_clip', 'Failed clip, no durable output, released reservation, and no debit.', true, 'automatic_write_safe_after_explicit_apply_approval'];
        }
        if (in_array('billing-risk', $categories, true)) {
            return ['manual_billing_reconciliation', 'Billing evidence conflicts with reservation, debit, charge, or durable-output state.', false, 'approval_and_manual_review_required'];
        }
        if (in_array('orphan job', $categories, true)) {
            return ['investigate_orphan_job', 'The generation job has no associated clip.', false, 'manual_review_required'];
        }
        if ($hasDurableOutput) {
            return ['verify_media_then_consider_mark_done', "Durable expected media exists while the job remains {$job->status}.", false, 'approval_and_manual_review_required'];
        }
        if ($clip?->status === 'processing') {
            return ['review_for_idempotent_retry', 'Processing clip has no durable output; original safe parameters and billing must be verified.', false, 'approval_and_manual_review_required'];
        }
        if ($clip?->status === 'draft') {
            return ['investigate_draft_clip_contradiction', 'Active stale job points to a draft clip.', false, 'manual_review_required'];
        }

        return ['manual_state_reconciliation', 'State combination has no proven automatic-safe transition.', false, 'manual_review_required'];
    }
}
