<?php

namespace App\Http\Controllers;

use App\Models\Clip;
use App\Models\ClipReport;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClipReportController extends Controller
{
    public function store(Request $request, string $slug): RedirectResponse
    {
        $clip = Clip::query()->where('slug', $slug)->publiclyAvailable()->firstOrFail();
        abort_unless(app(\App\Services\DiscoverService::class)->canPlay($clip), 404);
        // Guest reports use a random session identifier, never an IP address.
        $reporter = $request->user()?->id ?? $request->session()->remember('reporter', fn () => (string) \Illuminate\Support\Str::uuid());
        abort_if($clip->user_id === $reporter, 403);

        $validated = $request->validate([
            'reason' => ['required', Rule::in(ClipReport::REASONS)],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);
        $details = trim((string) ($validated['details'] ?? ''));
        $key = hash('sha256', $reporter.'|'.$clip->id);

        try {
            $report = ClipReport::create([
                'reporter_user_id' => $reporter,
                'reported_clip_id' => $clip->id,
                'reason' => $validated['reason'],
                'details' => $details === '' ? null : $details,
                'status' => 'pending',
                'open_dedupe_key' => $key,
            ]);
        } catch (QueryException $e) {
            if (! ClipReport::where('open_dedupe_key', $key)->exists()) {
                throw $e;
            }
        }

        if (isset($report)) {
            \Illuminate\Support\Facades\Mail::raw(
                "Song report {$report->id}\nReason: {$report->reason}\n".route('admin.moderation.reports'),
                fn ($mail) => $mail->to('support@shrang.com')->subject('Shrang song report')
            );
        }

        return back()->with('success', __('ui.notices_labels.clipreport_report_submitted_for_review'));
    }
}
