<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Clip;
use App\Models\ClipReport;
use App\Services\MediaMoveFailed;
use App\Services\MediaStorageService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class ModerationController extends Controller
{
    public function __construct(private readonly MediaStorageService $storage) {}

    public function index(Request $request): View
    {
        $filters = $request->validate(['status' => ['nullable', Rule::in(ClipReport::STATUSES)], 'reason' => ['nullable', Rule::in(ClipReport::REASONS)], 'search' => ['nullable', 'string', 'max:100']]);
        $search = trim((string) ($filters['search'] ?? ''));
        $reports = ClipReport::query()->with(['reporter:id,name,email', 'clip:id,user_id,title,slug,visibility,status,moderation_status', 'reviewer:id,name', 'resolver:id,name', 'restorer:id,name'])
            ->when($filters['status'] ?? null, fn (Builder $q, string $v) => $q->where('status', $v))
            ->when($filters['reason'] ?? null, fn (Builder $q, string $v) => $q->where('reason', $v))
            ->when($search !== '', fn (Builder $q) => $q->where(function (Builder $m) use ($search): void {
                $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
                $m->where('id', 'like', $escaped.'%')->orWhere('reported_clip_id', 'like', $escaped.'%')->orWhereHas('clip', fn (Builder $c) => $c->where('title', 'like', '%'.$escaped.'%'));
            }))->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'in_review' THEN 1 WHEN 'resolved' THEN 2 ELSE 3 END")->orderByDesc('created_at')->paginate(30)->withQueryString();

        return view('pages.admin.moderation.index', compact('reports', 'filters'));
    }

    public function startReview(Request $request, ClipReport $report): RedirectResponse
    {
        return $this->mutate($request, $report, function ($r, $clip, $before) use ($request): string {
            if ($r->status === 'in_review') {
                return 'Report is already in review.';
            }
            abort_unless($r->status === 'pending', 409);
            $r->update(['status' => 'in_review', 'reviewed_by_admin_id' => $request->user()->id, 'reviewed_at' => now()]);
            $this->audit($request, 'moderation.review_started', $r, $clip, $before);

            return 'Review started.';
        });
    }

    public function resolve(Request $request, ClipReport $report): RedirectResponse
    {
        return $this->mutate($request, $report, function ($r, $clip, $before) use ($request): string {
            abort_unless(in_array($r->status, ['pending', 'in_review'], true), 409);
            $r->update(['status' => 'resolved', 'decision' => 'resolved', 'resolved_by_admin_id' => $request->user()->id,
                'resolved_at' => now(), 'open_dedupe_key' => null]);
            $this->audit($request, 'moderation.report_resolved', $r, $clip, $before, 'Resolved');
            return __('publication.resolve');
        });
    }

    public function dismiss(Request $request, ClipReport $report): RedirectResponse
    {
        $note = $this->reason($request, 'moderator_note');

        return $this->mutate($request, $report, function ($r, $clip, $before) use ($request, $note): string {
            if ($r->status === 'dismissed') {
                return 'Report is already dismissed.';
            }
            abort_unless(in_array($r->status, ['pending', 'in_review'], true), 409);
            $r->update(['status' => 'dismissed', 'decision' => 'dismissed', 'resolved_by_admin_id' => $request->user()->id, 'resolved_at' => now(), 'moderator_note' => $note, 'open_dedupe_key' => null]);
            $this->audit($request, 'moderation.report_dismissed', $r, $clip, $before, $note);

            return 'Report dismissed.';
        });
    }

    public function hide(Request $request, ClipReport $report): RedirectResponse
    {
        $note = $this->reason($request, 'moderator_note');

        return $this->mutate($request, $report, function ($r, $clip, $before, $moves) use ($request, $note): string {
            abort_if(! $clip, 409);
            if ($r->status === 'resolved' && $r->decision === 'hidden' && $clip->moderation_status === 'hidden' && $clip->moderation_report_id === $r->id) {
                return 'Clip is already hidden for this report.';
            }
            abort_unless(in_array($r->status, ['pending', 'in_review'], true), 409);
            $this->prepareMove($clip, 'hidden', $moves);
            $now = now();
            $r->update(['status' => 'resolved', 'decision' => 'hidden', 'resolved_by_admin_id' => $request->user()->id, 'resolved_at' => $now, 'moderator_note' => $note, 'open_dedupe_key' => null]);
            $clip->update(['visibility' => 'private', 'ai_metadata' => [...($clip->ai_metadata ?? []), 'owner_public' => false],
                'moderation_status' => 'hidden', 'moderation_report_id' => $r->id, 'moderated_by_admin_id' => $request->user()->id, 'moderation_reason' => $note, 'moderated_at' => $now]);
            $this->commitMove($moves);
            $this->audit($request, 'moderation.clip_hidden', $r, $clip, $before, $note);

            return 'Report resolved and clip hidden.';
        });
    }

    public function restore(Request $request, ClipReport $report): RedirectResponse
    {
        $note = $this->reason($request, 'restore_reason');

        return $this->mutate($request, $report, function ($r, $clip, $before, $moves) use ($request, $note): string {
            abort_unless($r->decision === 'hidden' && $clip && $clip->moderation_report_id === $r->id, 409);
            if ($clip->moderation_status === 'active' && $r->restored_at) {
                return 'Clip is already restored.';
            }
            abort_unless($clip->moderation_status === 'hidden', 409);
            $this->prepareMove($clip, 'active', $moves);
            $clip->update(['moderation_status' => 'active']);
            $this->commitMove($moves);
            $r->update(['restored_by_admin_id' => $request->user()->id, 'restored_at' => now(), 'restore_reason' => $note]);
            $this->audit($request, 'moderation.clip_restored', $r, $clip, $before, $note);

            return 'Clip restored.';
        });
    }

    private function mutate(Request $request, ClipReport $report, callable $callback): RedirectResponse
    {
        // Files are copied to their new disk inside the transaction and the old copies are removed only
        // after it commits, so a failure at any point leaves the clip, its report and its files as they were.
        $moves = new \ArrayObject;
        try {
            $message = DB::transaction(function () use ($report, $callback, $moves): string {
                $r = ClipReport::lockForUpdate()->findOrFail($report->id);
                $clip = Clip::lockForUpdate()->find($r->reported_clip_id);

                return $callback($r, $clip, $this->state($r, $clip), $moves);
            });
        } catch (\Throwable $e) {
            $this->storage->discardPreparedMove($moves['move'] ?? null);
            if ($e instanceof MediaMoveFailed) {
                return back()->with('error', 'The clip\'s media files could not be moved, so nothing was changed. Please try again.');
            }
            throw $e;
        }
        $redirect = back()->with('success', $message);
        if (isset($moves['move'])) {
            try {
                $this->storage->finishPreparedMove($moves['move']);
            } catch (\Throwable) {
                Log::error('Moderation media source cleanup requires review', ['failure_code' => 'moderation_cleanup_pending']);
                $redirect->with('warning', 'The change was saved, but some old media files could not be removed from the public folder. They are flagged for review and the owner will be alerted; do not treat the clip as fully hidden until that is cleared.');
            }
        }

        return $redirect;
    }

    private function prepareMove(Clip $clip, string $moderationStatus, \ArrayObject $moves): void
    {
        try {
            $moves['move'] = $this->storage->prepareClipMove($clip, ['moderation_status' => $moderationStatus], true);
        } catch (\Throwable $e) {
            throw new MediaMoveFailed('Media move failed.', 0, $e);
        }
    }

    private function commitMove(\ArrayObject $moves): void
    {
        try {
            $this->storage->commitPreparedMove($moves['move']);
        } catch (\Throwable $e) {
            throw new MediaMoveFailed('Media move failed.', 0, $e);
        }
    }

    private function reason(Request $request, string $field): string
    {
        $request->merge([$field => trim((string) $request->input($field))]);

        return $request->validate([$field => ['required', 'string', 'min:5', 'max:1000']])[$field];
    }

    private function state(ClipReport $r, ?Clip $c): array
    {
        return ['report_status' => $r->status, 'decision' => $r->decision, 'clip_moderation_status' => $c?->moderation_status, 'moderation_report_id' => $c?->moderation_report_id, 'restored_at' => $r->restored_at?->toISOString()];
    }

    private function audit(Request $request, string $action, ClipReport $r, ?Clip $c, array $before, ?string $reason = null): void
    {
        $after = $this->state($r->fresh(), $c?->fresh());
        if ($reason !== null) {
            $after['moderation_reason'] = $reason;
        }
        AuditLog::create(['actor_id' => $request->user()->id, 'actor_type' => 'admin', 'action' => $action, 'target_type' => 'clip_report', 'target_id' => $r->id, 'before' => $before, 'after' => $after, 'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'created_at' => now()]);
    }
}
