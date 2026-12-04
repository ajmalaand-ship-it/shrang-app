<?php

namespace App\Services;

use App\Models\CreditReservation;
use App\Models\GenerationJob;

final class OwnerGenerationFailureSignal
{
    public function collect(): array
    {
        $since = now()->subMinutes(15);
        $jobs = GenerationOutcome::real($since)
            ->where(fn ($q) => $q->where('status', '!=', 'failed')->orWhereNull('error_message')
                ->orWhereNotIn('error_message', ['provider_rejected', 'prohibited_content']))
            ->latest('completed_at')->limit(500)->get(['id', 'status', 'user_id', 'error_message', 'request_metadata', 'credits_reserved', 'credits_charged']);
        if ($jobs->isEmpty()) {
            return [];
        }
        $reservations = CreditReservation::query()->whereIn('generation_job_id', $jobs->modelKeys())
            ->pluck('status', 'generation_job_id');
        $events = $jobs->map(function (GenerationJob $job) use ($reservations): array {
            $diagnostic = $job->request_metadata['failure'] ?? [];
            $class = $diagnostic['exception_class'] ?? '';
            $source = $diagnostic['exception_source'] ?? '';
            $technical = is_string($class) && is_string($source)
                && preg_match('/^[a-zA-Z0-9_]{1,100}$/D', $class)
                && preg_match('/^[a-zA-Z0-9_.-]{1,100}:\d{1,6}$/D', $source) ? "$class at $source" : null;
            $credits = match (true) {
                (int) $job->credits_charged > 0 => 'charged',
                in_array($reservations->get($job->id), ['released', 'expired'], true) => 'released',
                $reservations->get($job->id) === 'held' => 'held',
                (int) $job->credits_reserved === 0 => 'no reservation',
                default => 'needs review',
            };

            return ['code' => GenerationOutcome::code($job), 'user' => $job->user_id,
                'credits' => $credits, 'technical' => $technical];
        });
        $groups = $events->groupBy('code');
        $issues = [];
        foreach ($groups as $code => $group) {
            $issues['generation_new_'.$code] = $this->summary($group, GenerationOutcome::message($code));
        }
        $real = $groups->collapse();
        if ($real->count() >= 3) {
            $causes = $groups->keys()->map(fn (string $code) => GenerationOutcome::message($code))->implode(' ');
            $issues['generation_recent'] = $this->summary($real, $causes);
        }

        return $issues;
    }

    private function summary($events, string $cause): string
    {
        $users = $events->pluck('user')->filter()->unique()->count();
        $credits = $events->countBy('credits')->map(fn (int $count, string $status) => "$status ($count)")->implode(', ');
        $technical = $events->pluck('technical')->filter()->unique()->take(4)->implode(', ');

        return $cause."\n{$events->count()} errors in 15 minutes. $users identifiable accounts affected. Credit status $credits."
            .($technical ? "\nTechnical evidence $technical." : '');
    }
}
