<?php

namespace App\Services;

use App\Models\CreditReservation;
use App\Models\GenerationJob;
use Illuminate\Support\Collection;

final class OwnerGenerationFailureSignal
{
    public function collect(Collection $usage): array
    {
        $since = now()->subMinutes(15);
        $jobs = GenerationJob::query()->where('status', 'failed')->where('completed_at', '>=', $since)
            ->latest('completed_at')->limit(500)->get(['id', 'user_id', 'error_message', 'request_metadata', 'credits_reserved', 'credits_charged']);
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

            return ['code' => GenerationErrorCatalog::code($job->error_message), 'user' => $job->user_id,
                'credits' => $credits, 'technical' => $technical];
        });
        foreach ($usage->whereIn('status', ['error', 'timeout']) as $row) {
            $code = GenerationErrorCatalog::code($row->error_code ?: ($row->status === 'timeout' ? 'timeout' : null));
            if ($row->generation_job_id && $jobs->contains('id', $row->generation_job_id)) {
                continue;
            }
            $events->push(['code' => $code, 'user' => $row->user_id,
                'credits' => $row->generation_job_id ? 'job still in progress or check ledger' : ($row->capability === 'lyrics' ? 'no charge for lyrics writing' : 'check job ledger'),
                'technical' => null]);
        }

        $groups = $events->reject(fn (array $event) => $event['code'] === 'provider_rejected')->groupBy('code');
        $issues = [];
        foreach ($groups as $code => $group) {
            $issues['generation_new_'.$code] = $this->summary($group, GenerationErrorCatalog::admin($code));
        }
        $real = $groups->collapse();
        if ($real->count() >= 3) {
            $causes = $groups->keys()->map(fn (string $code) => GenerationErrorCatalog::admin($code))->implode(' ');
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
