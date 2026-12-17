<?php

namespace App\Services;

use App\Jobs\GenerateCoverImageJob;
use App\Jobs\GenerateReelJob;
use App\Jobs\GenerateSongJob;
use App\Models\GenerationJob;
use App\Models\PaymentOrder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class CustomerJourneyReport
{
    /** Aggregate only. Never return a customer identifier, source text or payment payload. */
    public function period(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $names = ['registrations', 'attempts', 'first_attempt', 'first_success', 'repeat', 'failed',
            'safety', 'known_work', 'rejection', 'temporary', 'timeout', 'invalid', 'processing', 'uncertain',
            'recovery', 'recovered', 'secondary', 'orders', 'hosted', 'expired', 'pending', 'payment_failure',
            'unresolved', 'paid', 'returning'];
        $counts = array_fill_keys($names, 0);
        $seen = [];
        $add = static function (string $metric, string $user) use (&$counts, &$seen): void {
            ++$counts[$metric];
            $seen[$metric][$user] = true;
        };
        // Unlike the diagnostic account toggle, the commercial section always excludes staff.
        $eligible = (new ReportAccounts(true))->apply(DB::table('users')->where('role', 'user'), 'id')->select('id');
        foreach ((clone $eligible)->where('created_at', '>=', $start)->where('created_at', '<', $end)->pluck('id') as $id) {
            $add('registrations', $id);
        }
        $songs = GenerationJob::whereIn('user_id', clone $eligible)->where('job_class', GenerateSongJob::class);
        $prior = (clone $songs)->where('created_at', '<', $start)->distinct()->pluck('user_id')->flip();
        $success = (clone $songs)->where('status', 'done')->where('completed_at', '<', $start)->distinct()->pluck('user_id')->flip();
        $jobs = (clone $songs)->where(function ($q) use ($start, $end) {
            $q->where(fn ($q) => $q->where('created_at', '>=', $start)->where('created_at', '<', $end))
                ->orWhere(fn ($q) => $q->where('completed_at', '>=', $start)->where('completed_at', '<', $end));
        })->orderBy('completed_at')->orderBy('id')
            ->select(['id', 'user_id', 'status', 'created_at', 'completed_at', 'error_message',
                'request_metadata->recovery_of as origin', 'request_metadata->failure->error_code as diagnostic',
                'request_metadata->failure->block_reason as blocked', 'request_metadata->failure->finish_reason as finish'])->cursor();
        foreach ($jobs as $job) {
            $id = $job->user_id;
            if ($job->created_at >= $start && $job->created_at < $end) {
                $add('attempts', $id);
                if (!isset($prior[$id])) {
                    $add('first_attempt', $id);
                    $prior[$id] = true;
                }
                if ($job->origin) $add('recovery', $id);
            }
            if (!$job->completed_at || $job->completed_at < $start || $job->completed_at >= $end) continue;
            if ($job->status === 'done') {
                $add(isset($success[$id]) ? 'repeat' : 'first_success', $id);
                $success[$id] = true;
                if ($job->origin) $add('recovered', $id);
            } elseif ($job->status === 'failed') {
                $add('failed', $id);
                $add(self::category($job), $id);
            }
        }
        $secondary = DB::table('generation_jobs as j')->whereIn('j.user_id', clone $eligible)
            ->whereIn('j.job_class', [GenerateCoverImageJob::class, GenerateReelJob::class])
            ->where('j.status', 'failed')->where('j.completed_at', '>=', $start)->where('j.completed_at', '<', $end)
            ->whereExists(fn ($q) => $q->from('generation_jobs as song')->whereColumn('song.clip_id','j.clip_id')
                ->whereColumn('song.user_id','j.user_id')->where('song.job_class', GenerateSongJob::class)
                ->where('song.status','done')->whereColumn('song.completed_at','<=','j.completed_at'));
        foreach ($secondary->pluck('j.user_id') as $id) $add('secondary', $id);

        $orders = PaymentOrder::whereIn('user_id', clone $eligible);
        $buyers = (clone $orders)->where('paid_at','<',$start)->distinct()->pluck('user_id')->flip();
        foreach ((clone $orders)->where('paid_at','>=',$start)->where('paid_at','<',$end)
            ->orderBy('paid_at')->orderBy('id')->pluck('user_id') as $id) {
            $add('paid', $id);
            if (isset($buyers[$id])) $add('returning', $id);
            $buyers[$id] = true;
        }
        $failures = Schema::hasTable('webhook_events') ? DB::table('webhook_events')
            ->where('source','stripe')->where('signature_verified',true)->where('event_type','payment_intent.payment_failed')
            ->where('created_at','>=',$start)->where('created_at','<',$end)
            ->select('payload->data->object->id as intent')->get()->pluck('intent')->filter(fn ($v) => is_string($v) && str_starts_with($v,'pi_'))->flip() : collect();
        foreach ((clone $orders)->where('created_at','>=',$start)->where('created_at','<',$end)
            ->select(['user_id','status','stripe_payment_intent_id','stripe_response->checkout_outcome as outcome'])->cursor() as $order) {
            $id = $order->user_id;
            $add('orders', $id);
            $expired = $order->outcome === PaymentOrder::CHECKOUT_EXPIRED_UNPAID;
            $ref = (string) $order->stripe_payment_intent_id;
            if ($expired || str_starts_with($ref, 'cs_')) $add('hosted', $id);
            if ($expired) $add('expired', $id);
            elseif ($order->status === 'pending') $add('pending', $id);
            elseif ($order->status === 'failed' && !isset($failures[$ref])) $add('unresolved', $id);
            if (isset($failures[$ref])) $add('payment_failure', $id);
        }
        $rows = [];
        foreach ($counts as $name=>$events) {
            $rows[$name] = ['events'=>$events, 'users'=>count($seen[$name] ?? [])];
        }
        if ($failures->isEmpty()) $rows['payment_failure'] = null;
        return $rows;
    }

    private static function category(GenerationJob $job): string
    {
        $code = FailurePresentationService::safeFailureCode(GenerationErrorCatalog::jobEvidence($job));
        if (array_intersect([$job->blocked, $job->finish], ['SAFETY','BLOCKLIST','PROHIBITED_CONTENT','CONTENT_BLOCKED','SAFETY_BLOCKED'])) return 'safety';
        if ($code === 'unknown_failure') $code = $job->diagnostic;
        if ($code === 'prohibited_content') return 'safety';
        return match (GenerationErrorCatalog::code($code)) {
            'known_work' => 'known_work',
            'provider_rejected','provider_blocked_other' => 'rejection',
            'provider_rate_limited','provider_unavailable','provider_credentials_unavailable' => 'temporary',
            'timeout' => 'timeout',
            'invalid_input','invalid_lyrics' => 'invalid',
            'queue_failed','render_failed','storage_error','no_audio' => 'processing',
            default => 'uncertain',
        };
    }
}
