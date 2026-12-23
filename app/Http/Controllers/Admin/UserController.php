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
use App\Services\Reminders;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(private readonly CreditService $creditService) {}

    // Purchases follow the paid-order criteria, without treating an admin role as a payment.
    private function purchases(): Builder
    {
        return PaymentOrder::query()->selectRaw('1')->where('status', 'paid')
            ->whereNotNull('paid_at')->where('amount_cents', '>', 0)
            ->where(fn (Builder $q) => $q->whereNull('refund_status')->orWhere('refund_status', '!=', 'dispute_lost'));
    }

    public function index(Request $request): View
    {
        $countrySql = 'COALESCE(last_country, signup_country)';
        $songLanguages = collect(app(\App\Services\LanguageService::class)->generationLanguages())->map(fn ($item) => $item['english']);
        $interfaces = collect(config('interface.locales'))->map(fn ($item) => $item['admin_name'] ?? $item['name']);
        $filters = $request->validate([
            'country' => ['nullable', 'regex:/^(?:[A-Z]{2}|unknown)$/D'],
            'song_language' => ['nullable', Rule::in([...$songLanguages->keys(), 'unknown'])],
            'language' => ['nullable', Rule::in([...$songLanguages->keys(), 'unknown'])],
            'interface' => ['nullable', Rule::in([...$interfaces->keys(), 'unknown'])],
            'search' => ['nullable', 'string', 'max:200'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'purchase' => ['nullable', Rule::in(['paid', 'free'])],
            'verification' => ['nullable', Rule::in(['verified', 'unverified'])],
        ]);

        $purchases = $this->purchases()->whereColumn('payment_orders.user_id', 'users.id');
        $query = User::query()
            ->when($filters['purchase'] ?? null, fn (Builder $q, string $value) =>
                $q->whereExists(clone $purchases, 'and', $value === 'free'))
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
            ->when($filters['song_language'] ?? null, fn (Builder $q, string $value) =>
                $q->where('song_language', $value === 'unknown' ? null : $value))
            ->when($filters['language'] ?? null, fn (Builder $q, string $value) =>
                $q->where('main_song_language', $value === 'unknown' ? null : $value))
            ->when($filters['interface'] ?? null, fn (Builder $q, string $value) =>
                $q->where('interface_language', $value === 'unknown' ? null : $value));

        $summary = (clone $query)->selectRaw("$countrySql AS country, main_song_language, COUNT(*) AS total")
            ->groupByRaw("$countrySql, main_song_language")->orderByDesc('total')->get();

        $countries = $summary->pluck('country')->filter()->unique()
            ->mapWithKeys(fn ($code) => [$code => self::countryName($code)])->sort();
        if ($filters['country'] ?? null) {
            $country = $filters['country'] === 'unknown' ? null : $filters['country'];
            $summary = $summary->whereStrict('country', $country);
            $query->whereRaw($country === null ? "$countrySql IS NULL" : "$countrySql = ?", $country === null ? [] : [$country]);
        }

        $users = $query
            ->select(['id', 'name', 'email', 'role', 'signup_country', 'last_country', 'preferred_language', 'song_language', 'main_song_language', 'interface_language', 'browser_language', 'credit_balance', 'is_active', 'email_verified_at', 'country_checked_on', 'created_at'])
            ->addSelect([
                'has_purchase' => (clone $purchases)->limit(1),
                'latest_generation' => GenerationJob::select('created_at')->whereColumn('user_id', 'users.id')->latest()->limit(1),
                'latest_checkout' => PaymentOrder::select('created_at')->whereColumn('user_id', 'users.id')->latest()->limit(1),
            ])
            ->withCount([
                'clips',
                'clips as failed_clips_count' => fn (Builder $query) => $query->where('status', 'failed'),
            ])
            ->orderByDesc('created_at')
            ->paginate(30, total: $summary->sum('total'))
            ->withQueryString();

        return view('pages.admin.users.index', compact('users', 'filters', 'summary', 'countries', 'songLanguages', 'interfaces'));
    }

    private static function countryName(string $code): string
    {
        $flag = mb_chr(127397 + ord($code[0])).mb_chr(127397 + ord($code[1]));

        return $flag.' '.\Locale::getDisplayRegion('en_'.$code, 'en');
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
            ->with('generationJob:id,job_class,error_message')
            ->where('user_id', $user->id)
            ->latest()
            ->limit(10)
            ->get(['id', 'generation_job_id', 'amount', 'status', 'expires_at', 'committed_at', 'released_at', 'created_at']);
        $payments = PaymentOrder::query()
            ->where('user_id', $user->id)
            ->latest()
            ->limit(10)
            ->select(['id', 'amount_cents', 'currency', 'status', 'refund_status', 'created_at'])
            ->addSelect(['has_purchase' => $this->purchases()->where('user_id', $user->id)->limit(1)])
            ->get();
        $paid = (bool) $payments->first()?->has_purchase;
        $emails = request()->query('section') === 'emails'
            ? DB::table('email_sends')->where('user_id', $user->id)
                ->whereIn('type', Reminders::TYPES)->whereNotNull('sent_at')
                ->latest('sent_at')->orderBy('id')->paginate(20, ['type', 'sent_at'])->withQueryString()
            : null;

        $creditAdjustmentId = (string) Str::uuid();
        $messages = $emails === null ? null : \App\Models\AuditLog::where('target_type', 'user')
            ->where('target_id', $user->id)->where('action', 'user.email')->with('actor:id,name')
            ->latest('id')->paginate(10, ['*'], 'messages')->withQueryString();

        $bouncedMessages = $messages && $messages->isNotEmpty()
            ? DB::table('email_sends')->where('user_id', $user->id)->whereNotNull('bounced_at')
                ->whereIn('id', $messages->pluck('after.send_id'))->pluck('id')->all()
            : [];

        $regions = [
            'signup' => $user->signup_country ? self::countryName($user->signup_country) : null,
            'country' => $user->last_country ? self::countryName($user->last_country) : null,
            'language' => app(\App\Services\LanguageService::class)->generationLanguages()[$user->main_song_language]['english'] ?? null,
            'interface' => config('interface.locales')[$user->interface_language]['admin_name'] ?? $user->interface_language,
            'browser' => $user->browser_language,
        ];

        return view('pages.admin.users.show', compact(
            'regions',
            'paid',
            'emails',
            'messages',
            'bouncedMessages',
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
