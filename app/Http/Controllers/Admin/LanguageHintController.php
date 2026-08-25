<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LanguageHint;
use App\Services\PronunciationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

class LanguageHintController extends Controller
{
    public function __construct(
        private readonly PronunciationService $pronunciationService
    ) {}

    public function index(): View
    {
        $hints = LanguageHint::query()
            ->orderBy('language_code')
            ->orderBy('word')
            ->paginate(50);

        $languages = ['ps', 'fa_af', 'fa_ir', 'fa', 'ur', 'ar', 'hi', 'en'];

        $audit = $this->pronunciationService->auditRules('ps');

        return view('pages.admin.language-hints.index', compact('hints', 'languages', 'audit'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);
        if ($error = $this->pronunciationService->validateCandidate($validated)) {
            return back()->withInput()->withErrors(['word' => $error]);
        }

        $validated['is_active'] = true;
        $validated['review_status'] = 'draft';
        $validated['reviewed_at'] = null;
        $validated['reviewed_by'] = null;
        $validated['created_by'] = auth()->id();

        LanguageHint::create($validated);
        $this->pronunciationService->flushCache($validated['language_code']);

        return redirect()->route('admin.language-hints.index')->with('success', 'Rule added.');
    }

    public function update(Request $request, LanguageHint $languageHint): RedirectResponse
    {
        $validated = $this->validated($request);
        if ($error = $this->pronunciationService->validateCandidate($validated, $languageHint)) {
            return back()->withInput()->withErrors(['word' => $error]);
        }
        $oldCode = $languageHint->language_code;
        if ($languageHint->review_status === 'approved' && $this->materiallyChanged($languageHint, $validated)) {
            $validated['review_status'] = 'draft';
            $validated['reviewed_at'] = null;
            $validated['reviewed_by'] = null;
        }
        $languageHint->update($validated);
        $this->pronunciationService->flushCache($oldCode);
        $this->pronunciationService->flushCache($validated['language_code']);

        return redirect()->route('admin.language-hints.index')->with('success', 'Rule updated.');
    }

    public function edit(LanguageHint $languageHint): View
    {
        $languages = ['ps', 'fa_af', 'fa_ir', 'fa', 'ur', 'ar', 'hi', 'en'];

        return view('pages.admin.language-hints.edit', compact('languageHint', 'languages'));
    }

    public function toggle(LanguageHint $languageHint): RedirectResponse
    {
        $languageHint->update(['is_active' => ! $languageHint->is_active]);
        $this->pronunciationService->flushCache($languageHint->language_code);

        return back()->with('success', 'Rule status updated.');
    }

    public function approve(Request $request, LanguageHint $languageHint): RedirectResponse
    {
        $validated = $request->validate([
            'provenance_type' => ['required', 'in:owner_native_speaker,published_source,lyria_listening_test'],
            'review_note' => ['nullable', 'string', 'max:1000'],
        ]);
        if (trim((string) $languageHint->prompt_injection) === '' && trim((string) $languageHint->replacement_text) === '') {
            throw ValidationException::withMessages(['approval' => 'An approved rule needs a provider instruction or Singing Version replacement.']);
        }
        if ($validated['provenance_type'] === 'published_source' && trim((string) $languageHint->source_reference) === '') {
            throw ValidationException::withMessages(['approval' => 'A published-source approval requires a source/reference.']);
        }
        $candidate = $languageHint->toArray();
        $candidate['review_status'] = 'approved';
        $candidate['is_active'] = true;
        if ($error = $this->pronunciationService->validateCandidate($candidate, $languageHint)) {
            throw ValidationException::withMessages(['approval' => $error]);
        }
        $languageHint->update($validated + [
            'review_status' => 'approved',
            'reviewed_at' => now(),
            'reviewed_by' => auth()->id(),
        ]);
        $this->pronunciationService->flushCache($languageHint->language_code);

        return back()->with('success', 'Rule approved for controlled use.');
    }

    public function unapprove(LanguageHint $languageHint): RedirectResponse
    {
        $languageHint->update(['review_status' => 'draft', 'reviewed_at' => null, 'reviewed_by' => null]);
        $this->pronunciationService->flushCache($languageHint->language_code);

        return back()->with('success', 'Rule returned to review required.');
    }

    public function retire(LanguageHint $languageHint): RedirectResponse
    {
        $languageHint->update(['review_status' => 'retired', 'is_active' => false]);
        $this->pronunciationService->flushCache($languageHint->language_code);

        return back()->with('success', 'Rule retired and deactivated.');
    }

    public function preview(Request $request): View
    {
        $validated = $request->validate([
            'preview_text' => ['required', 'string', 'max:5000'],
            'manual_singing_version' => ['nullable', 'string', 'max:5000'],
            'preview_provider' => ['nullable', 'in:lyria'],
        ]);
        $preview = $this->pronunciationService->preview(
            $validated['preview_text'],
            $validated['manual_singing_version'] ?? null,
            $validated['preview_provider'] ?? 'lyria',
        );
        $hints = LanguageHint::query()->orderBy('language_code')->orderBy('word')->paginate(50);
        $languages = ['ps', 'fa_af', 'fa_ir', 'fa', 'ur', 'ar', 'hi', 'en'];
        $audit = $this->pronunciationService->auditRules('ps');

        return view('pages.admin.language-hints.index', compact('hints', 'languages', 'audit', 'preview'));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'language_code' => ['required', 'in:ps,fa_af,fa_ir,fa,ur,ar,hi,en'],
            'word' => ['required', 'string', 'max:200'],
            'match_mode' => ['required', 'in:word,character'],
            'replacement_text' => ['nullable', 'string', 'max:500'],
            'source_reference' => ['nullable', 'string', 'max:500'],
            'phoneme_hint' => ['nullable', 'string', 'max:500'],
            'prompt_injection' => ['nullable', 'string', 'max:1000'],
            'provider' => ['nullable', 'in:all,lyria'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'provenance_type' => ['required', 'in:experimental,owner_native_speaker,published_source,lyria_listening_test'],
            'dialect_scope' => ['required', 'in:general,kandahari,eastern,other'],
            'review_note' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    private function materiallyChanged(LanguageHint $hint, array $validated): bool
    {
        foreach (['language_code', 'word', 'match_mode', 'replacement_text', 'source_reference', 'phoneme_hint', 'prompt_injection', 'provider', 'notes', 'provenance_type', 'dialect_scope'] as $field) {
            if ((string) $hint->{$field} !== (string) ($validated[$field] ?? null)) {
                return true;
            }
        }

        return false;
    }

    public function destroy(LanguageHint $languageHint): RedirectResponse
    {
        $code = $languageHint->language_code;
        $languageHint->delete();
        $this->pronunciationService->flushCache($code);

        return redirect()
            ->route('admin.language-hints.index')
            ->with('success', 'Hint deleted.');
    }
}
