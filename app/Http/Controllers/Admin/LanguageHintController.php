<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LanguageHint;
use App\Services\PronunciationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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
            'provider' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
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
