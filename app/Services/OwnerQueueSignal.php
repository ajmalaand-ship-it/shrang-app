<?php

namespace App\Services;

use App\Models\GenerationJob;
use Illuminate\Support\Str;

final class OwnerQueueSignal
{
    private const SHOWN = 3;

    // generation:monitor-stale runs every five minutes; allow it two runs before calling a job unresolved.
    private const RESOLVE_MARGIN_MINUTES = 10;

    public function __construct(private GenerationAttentionState $attention, private StaleGenerationResolver $resolver) {}

    /**
     * Alert lines for stuck generation jobs, keyed by cooldown area. Existing attention
     * thresholds only; observing these records never changes them. Only ids, job type,
     * status and times are read: no user, title, lyrics, prompt or error text.
     *
     * @return array{queue: list<string>, queue_unresolved: list<string>}
     */
    public function collect(): array
    {
        $columns = ['id', 'clip_id', 'job_class', 'status', 'provider_job_id', 'started_at', 'created_at', 'updated_at'];
        $pending = GenerationJob::where('status', 'pending')->where('created_at', '<=', now()->subMinutes((int) config('generation.monitor.pending_minutes', 30)))
            ->select($columns)->orderBy('created_at')->limit(100)->get();
        $running = GenerationJob::where('status', 'running')->select($columns)->orderBy('created_at')->limit(100)->get()
            ->filter(fn (GenerationJob $job): bool => $this->attention->forJob($job) !== null);
        $waiting = [];
        $unresolved = [];
        foreach ($pending->concat($running)->sortBy(fn (GenerationJob $job): int => $this->since($job)->getTimestamp()) as $job) {
            $type = class_basename((string) $job->job_class);
            $line = sprintf('%s job %s, %s for %s, clip %s.', preg_match('/^[A-Za-z0-9_]+$/D', $type) ? $type : 'Unknown', $job->id, $job->status, self::duration(now()->getTimestamp() - $this->since($job)->getTimestamp()), Str::isUuid((string) $job->clip_id) ? $job->clip_id : 'none');
            $due = $this->resolver->resolvableAt($job);
            if ($due === null) {
                $waiting[] = $line.' It will not auto-resolve; manual review needed.';
            } elseif ($due->copy()->addMinutes(self::RESOLVE_MARGIN_MINUTES)->lte(now())) {
                $unresolved[] = $line.' Auto-resolve was due '.self::time($due).' and did not clear it (it is still queued or a safety check failed); manual review needed.';
            } else {
                $waiting[] = $line.' Auto-resolve is due about '.self::time($due).' if its safety checks pass.';
            }
        }

        return [
            'queue' => $waiting === [] ? [] : [self::count($waiting, 'stuck.'), ...array_slice($waiting, 0, self::SHOWN), 'No action is needed for a job with an auto-resolve time unless it is still listed after that time.'],
            'queue_unresolved' => $unresolved === [] ? [] : [self::count($unresolved, 'stuck and auto-resolve did not clear '.(count($unresolved) === 1 ? 'it.' : 'them.')), ...array_slice($unresolved, 0, self::SHOWN)],
        ];
    }

    private function since(GenerationJob $job): \Carbon\CarbonInterface
    {
        return $job->status === 'running' ? ($job->started_at ?? $job->created_at) : $job->created_at;
    }

    private static function count(array $lines, string $what): string
    {
        $count = count($lines);

        return ($count === 1 ? '1 generation job is ' : $count.' generation jobs are ').$what.($count > self::SHOWN ? ' The '.self::SHOWN.' oldest are listed.' : '');
    }

    private static function time(\Carbon\CarbonInterface $at): string
    {
        return $at->copy()->utc()->format('Y-m-d H:i').' UTC';
    }

    private static function duration(int $seconds): string
    {
        $minutes = intdiv(max(0, $seconds), 60);
        if ($minutes < 60) {
            return $minutes.' min';
        }

        return $minutes < 1440 ? intdiv($minutes, 60).' h '.($minutes % 60).' min' : intdiv($minutes, 1440).' d '.intdiv($minutes % 1440, 60).' h';
    }
}
