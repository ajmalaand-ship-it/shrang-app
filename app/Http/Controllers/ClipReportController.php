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
        abort_unless(app(\App\Services\DiscoverService::class)->isInShowcase($clip), 404);
        abort_if($clip->user_id === $request->user()->id, 403);

        $validated = $request->validate([
            'reason' => ['required', Rule::in(ClipReport::REASONS)],
            'details' => ['nullable', 'string', 'max:1000', function ($attribute, $value, $fail) use ($request): void {
                if ($request->input('reason') === 'other' && mb_strlen(trim((string) $value)) < 5) {
                    $fail(__('ui.report_validation.minimum_details'));
                }
            }],
        ]);
        $details = trim((string) ($validated['details'] ?? ''));
        $key = hash('sha256', $request->user()->id.'|'.$clip->id);

        try {
            ClipReport::create([
                'reporter_user_id' => $request->user()->id,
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

        return back()->with('success', __('ui.notices_labels.clipreport_report_submitted_for_review'));
    }
}
