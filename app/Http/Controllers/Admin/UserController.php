<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateBedMusicJob;
use App\Jobs\GenerateSongJob;
use App\Models\CreditReservation;
use App\Models\CreditTransaction;
use App\Models\GenerationJob;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\CreditService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(private readonly CreditService $creditService) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'verification' => ['nullable', Rule::in(['verified', 'unverified'])],
        ]);

        $users = User::query()
            ->select(['id', 'name', 'email', 'role', 'credit_balance', 'is_active', 'email_verified_at', 'created_at'])
            ->withCount([
                'clips',
                'clips as failed_clips_count' => fn (Builder $query) => $query->where('status', 'failed'),
            ])
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query
                ->where(fn (Builder $match) => $match
                    ->where('email', 'like', '%'.$search.'%')
                    ->orWhere('name', 'like', '%'.$search.'%')))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query
                ->where('is_active', $status === 'active'))
            ->when($filters['verification'] ?? null, fn (Builder $query, string $verification) => $query
                ->when(
                    $verification === 'verified',
                    fn (Builder $verified) => $verified->whereNotNull('email_verified_at'),
                    fn (Builder $unverified) => $unverified->whereNull('email_verified_at'),
                ))
            ->orderByDesc('created_at')
            ->paginate(30)
            ->withQueryString();

        return view('pages.admin.users.index', compact('users', 'filters'));
    }

    public function show(User $user): View
    {
        $balance = $this->creditService->spendableBalance($user);
        $clipCount = $user->clips()->count();
        $clips = $user->clips()
            ->select(['id', 'user_id', 'title', 'language', 'status', 'visibility', 'moderation_status', 'slug', 'created_at'])
            ->addSelect([
                'audio_job_class' => GenerationJob::query()
                    ->select('job_class')
                    ->whereColumn('generation_jobs.clip_id', 'clips.id')
                    ->whereIn('job_class', [GenerateSongJob::class, GenerateBedMusicJob::class])
                    ->latest('created_at')
                    ->limit(1),
            ])
            ->latest()
            ->paginate(15, ['*'], 'clips_page')
            ->withQueryString();
        $jobs = GenerationJob::query()
            ->where('user_id', $user->id)
            ->select(['id', 'clip_id', 'job_class', 'status', 'attempts', 'started_at', 'completed_at', 'created_at'])
            ->latest()
            ->limit(10)
            ->get();
        $creditTransactions = CreditTransaction::query()
            ->where('user_id', $user->id)
            ->with('manualAdjustmentAudit.actor')
            ->latest('created_at')
            ->limit(10)
            ->get(['id', 'payment_order_id', 'type', 'amount', 'reason', 'reference_id', 'created_at']);
        $creditReservations = CreditReservation::query()
            ->where('user_id', $user->id)
            ->latest()
            ->limit(10)
            ->get(['id', 'generation_job_id', 'amount', 'status', 'expires_at', 'committed_at', 'released_at', 'created_at']);
        $payments = PaymentOrder::query()
            ->where('user_id', $user->id)
            ->latest()
            ->limit(10)
            ->get(['id', 'amount_cents', 'currency', 'status', 'refund_status', 'created_at']);

        $creditAdjustmentId = (string) Str::uuid();

        return view('pages.admin.users.show', compact(
            'user',
            'balance',
            'clipCount',
            'clips',
            'jobs',
            'creditTransactions',
            'creditReservations',
            'payments',
            'creditAdjustmentId',
        ));
    }

    public function testAccount(Request $request, User $user): RedirectResponse
    {
        $request->validate(['is_test' => ['required', 'boolean']]);
        $user->is_test = $request->boolean('is_test');
        $user->save();

        return back()->with('success', 'Test account setting saved.');
    }

    public function toggleBan(User $user): RedirectResponse
    {
        $user->update(['is_active' => ! $user->is_active]);

        return redirect()->route('admin.users.index')
            ->with('success', 'User '.($user->is_active ? 'unbanned' : 'banned').'.');
    }

    public function adjustCredits(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'adjustment_id' => ['required', 'uuid'],
            'action' => ['required', Rule::in(['add', 'deduct'])],
            'amount' => ['required', 'integer', 'between:1,10000'],
            'reason' => ['required', 'string', 'min:5', 'max:200'],
        ]);
        $applied = $this->creditService->manualAdminAdjust(
            $user,
            $validated['action'],
            $validated['amount'],
            trim($validated['reason']),
            $request->user()->id,
            $validated['adjustment_id'],
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()->route('admin.users.show', $user)
            ->with('success', $applied ? 'Credits adjusted.' : 'This credit adjustment was already applied.');
    }
}
