<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateSongJob;
use App\Models\AuditLog;
use App\Models\GenerationJob;
use App\Services\AdminSettingsService;
use App\Services\GenerationOutcome;
use App\Services\Pashto\PronunciationRules;
use App\Services\Pashto\SingingLetters;
use App\Services\Pashto\SingingPipeline;
use App\Services\Pashto\WordDictionary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class PashtoPronunciationController extends Controller
{
    public function __construct(private readonly AdminSettingsService $settings) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:80'],
            'source' => ['nullable', Rule::in(['all', 'learned', 'admin', 'waiting'])],
            'correct' => ['nullable', 'string', 'max:80'],
        ]);
        $source = $filters['source'] ?? 'all';
        $search = trim($filters['search'] ?? '');
        $pattern = '%'.strtr(WordDictionary::key($search), ['!' => '!!', '_' => '!_', '%' => '!%']).'%';
        $active = DB::table('pashto_words as entry')
            ->where(fn ($q) => $q->where('entry.source', 'admin')->orWhereNotExists(fn ($override) => $override
                ->selectRaw('1')->from('pashto_words as correction')
                ->whereColumn('correction.word', 'entry.word')->where('correction.source', 'admin')))
            ->when($search !== '', fn ($q) => $q->whereRaw("entry.word LIKE ? ESCAPE '!'", [$pattern]));
        $counts = (clone $active)->selectRaw('entry.source, COUNT(*) AS total')
            ->groupBy('entry.source')->pluck('total', 'source');
        $highlightedWord = $request->session()->get('pashto_word_saved');
        $waiting = app(WordDictionary::class)->waiting()
            ->when($search !== '', fn ($q) => $q->whereRaw("candidate.word LIKE ? ESCAPE '!'", [$pattern]));
        $waitingCount = (clone $waiting)->distinct()->count('candidate.word');
        $waitingReadings = collect();

        if ($source === 'waiting') {
            $words = (clone $waiting)->select('candidate.word')->selectRaw('MAX(candidate.song_count) as song_count')
                ->selectSub(DB::table('pashto_word_songs as observation')
                    ->join('generation_jobs as song', 'song.id', '=', 'observation.generation_job_id')
                    ->whereColumn('observation.word', 'candidate.word')->whereNotNull('observation.marked')
                    ->selectRaw('MAX(song.created_at)'), 'observed_at')
                ->groupBy('candidate.word')->orderByDesc('song_count')->orderByDesc('observed_at')
                ->orderBy('candidate.word')->paginate(50)->withQueryString();
            $waitingReadings = DB::table('pashto_word_candidates')->whereIn('word', $words->pluck('word'))
                ->orderByDesc('song_count')->orderBy('marked')->get()->groupBy('word');
        } else {
            $words = $active->select('entry.*')->selectSub(
                DB::table('pashto_word_songs')->selectRaw('COUNT(*)')->whereColumn('word', 'entry.word')->where('used', true),
                'used_in_songs',
            )->when($source !== 'all', fn ($q) => $q->where('entry.source', $source))
                ->when(is_string($highlightedWord), fn ($q) => $q->orderByRaw('CASE WHEN entry.word = ? THEN 0 ELSE 1 END', [$highlightedWord]))
                ->orderBy('entry.word')->paginate(25)->withQueryString();
        }

        $editingWord = $filters['correct'] ?? null;
        $editingEntry = is_string($editingWord)
            ? DB::table('pashto_words')->where('word', $editingWord)->orderBy('source')->first()
            : null;
        if ($editingEntry === null && $source === 'waiting' && is_string($editingWord)) {
            $editingEntry = app(WordDictionary::class)->waiting()->where('candidate.word', $editingWord)
                ->orderByDesc('candidate.song_count')->orderBy('candidate.marked')
                ->select('candidate.word', 'candidate.marked')->selectRaw('NULL as source')->first();
        }
        $hasLearned = $editingEntry?->source === 'admin'
            && DB::table('pashto_words')->where(['word' => $editingEntry->word, 'source' => 'learned'])->exists();

        $recent = GenerationOutcome::live(GenerationJob::query())->with('clip:id,title')
            ->where('job_class', GenerateSongJob::class)->where('request_metadata->language', 'ps')
            ->latest()->limit(15)->get();

        return view('pages.admin.pashto-pronunciation', [
            'settings' => $this->settings->pashtoPronunciation(),
            'controls' => $this->settings->pashtoControls(),
            'presets' => SingingLetters::PRESETS,
            'defaultLetters' => array_column(SingingLetters::DEFAULTS, 'letter'),
            'builtInRules' => array_keys(PronunciationRules::DEFAULTS),
            'editingEntry' => $editingEntry,
            'editingWord' => $editingWord,
            'hasLearned' => $hasLearned,
            'highlightedWord' => $highlightedWord,
            'lengths' => [30 => '30s', 60 => '60s', 180 => '3min'],
            'source' => $source, 'search' => $search, 'counts' => $counts,
            'words' => $words, 'recent' => $recent,
            'waitingCount' => $waitingCount, 'waitingReadings' => $waitingReadings,
            'recentChanges' => AuditLog::where('target_type', 'pashto_pronunciation')
                ->latest('created_at')->orderByDesc('id')->limit(5)->get(),
        ]);
    }

    public function settings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'lengths' => ['required', 'array:30,60,180'],
            'lengths.30' => ['required', 'boolean'],
            'lengths.60' => ['required', 'boolean'],
            'lengths.180' => ['required', 'boolean'],
            'letters' => ['required', Rule::in(array_keys(SingingLetters::PRESETS))],
        ]);
        $this->settings->updatePashtoPronunciation($request->user()->id, function (array $saved) use ($request, $validated): array {
            $before = [
                'lengths' => array_replace(AdminSettingsService::PASHTO_LENGTHS, $saved['lengths'] ?? []),
                'letters' => $saved['letters'] ?? 'eastern',
            ];
            $after = ['lengths' => array_map(fn ($value) => (bool) $value, $validated['lengths']), 'letters' => $validated['letters']];
            $this->auditChange($request, 'settings.saved', 'saved song lengths and way of singing', $before, $after);

            return array_replace($saved, $after);
        });

        return $this->saved('where-it-runs', 'Saved song lengths and way of singing.');
    }

    public function sounds(Request $request): RedirectResponse
    {
        $reset = $request->input('action') === 'reset';
        $validated = [];
        if (! $reset) {
            $arabicLetter = 'regex:/\A(?=\p{Arabic}\z)\p{L}\z/u';
            $validated = $request->validate([
                'sounds' => ['sometimes', 'array', 'max:100'],
                'sounds.*' => ['required', 'array:letter,original,note,eastern,kandahari,enabled'],
                'sounds.*.letter' => ['required', 'string', 'distinct:strict', $arabicLetter],
                'sounds.*.original' => ['nullable', 'string', 'distinct:strict', $arabicLetter],
                'sounds.*.note' => ['nullable', 'string', 'max:200'],
                'sounds.*.eastern' => ['nullable', 'string', $arabicLetter],
                'sounds.*.kandahari' => ['nullable', 'string', $arabicLetter],
                'sounds.*.enabled' => ['required', 'boolean'],
                'removed' => ['sometimes', 'array', 'max:100'],
                'removed.*' => ['required', 'string', 'distinct:strict', $arabicLetter],
            ], [
                'sounds.*.letter.regex' => 'Enter exactly one Arabic-script letter in the Letter field.',
                'sounds.*.letter.distinct' => 'The same letter appears more than once.',
                'sounds.*.original.regex' => 'A saved letter is invalid. Reload and try again.',
                'sounds.*.note.max' => 'A sound note can have at most 200 characters.',
                'sounds.*.eastern.regex' => 'Enter one Arabic-script letter for Eastern or leave it empty.',
                'sounds.*.kandahari.regex' => 'Enter one Arabic-script letter for Kandahari or leave it empty.',
                'removed.*.regex' => 'A letter marked for removal is invalid. Reload and try again.',
            ]);
        }

        $this->settings->updatePashtoPronunciation($request->user()->id, function (array $saved) use ($request, $reset, $validated): array {
            $before = $saved['sounds'] ?? SingingLetters::DEFAULTS;
            $saved['sounds'] = $reset ? SingingLetters::DEFAULTS : $this->mergeSoundRows(
                $before,
                $validated['sounds'] ?? [],
                $validated['removed'] ?? [],
            );
            $this->auditChange($request, $reset ? 'letters.reset' : 'letters.saved',
                $reset ? 'reset letter sounds' : 'saved letter sounds', $before, $saved['sounds']);

            return $saved;
        });

        return $this->saved('letter-sounds', $reset ? 'Saved default letter sounds.' : 'Saved letter sounds.');
    }

    private function mergeSoundRows(array $savedRows, array $submittedRows, array $removed): array
    {
        $rows = array_column($savedRows, null, 'letter');
        $defaults = array_column(SingingLetters::DEFAULTS, 'letter');

        foreach ($submittedRows as $submitted) {
            $letter = $submitted['letter'];
            $original = $submitted['original'] ?? null;
            if (($original !== null && (! isset($rows[$original]) || in_array($original, $removed, true)))
                || ($letter !== $original && isset($rows[$letter]))) {
                throw ValidationException::withMessages(['sounds' => 'A letter already exists or was removed. Reload the page and try again.']);
            }
            if ($original !== null && $original !== $letter) {
                $removed[] = $original;
            }
            $rows[$letter] = [
                'letter' => $letter, 'note' => $submitted['note'] ?? null,
                'eastern' => $submitted['eastern'] ?? null, 'kandahari' => $submitted['kandahari'] ?? null,
                'enabled' => (bool) $submitted['enabled'],
            ];
        }

        if (array_intersect($defaults, $removed)) {
            throw ValidationException::withMessages(['sounds' => 'Keep the four built-in letters. You can switch them off.']);
        }

        $kept = array_diff_key($rows, array_fill_keys($removed, true));
        if (count($kept) > 100) {
            throw ValidationException::withMessages(['sounds' => 'You can save up to 100 letter sounds.']);
        }

        return array_values($kept);
    }

    public function saveRule(Request $request, ?string $rule = null): RedirectResponse
    {
        $validated = $request->validate([
            'text' => [$rule === null ? 'required' : 'sometimes', 'filled', 'string', 'max:300'],
            'example' => ['nullable', 'string', 'max:300'],
            'enabled' => [$rule === null ? 'required' : 'required_without:text', 'boolean'],
        ]);
        $message = $rule === null ? 'Saved new pronunciation rule.' : 'Saved pronunciation rule.';
        $this->settings->updatePashtoPronunciation($request->user()->id, function (array $saved) use ($request, $rule, $validated, &$message): array {
            $rules = array_replace(PronunciationRules::DEFAULTS, $saved['rules'] ?? []);
            if ($rule === null && count($rules) >= 30) {
                throw ValidationException::withMessages(['text' => 'You can save up to 30 rules.']);
            }
            if ($rule !== null && ! isset($rules[$rule])) {
                throw ValidationException::withMessages(['text' => 'This rule is no longer in the list. Reload and try again.']);
            }
            $id = $rule ?? (string) Str::uuid();
            $before = $rules[$id] ?? null;
            $entry = $before ?? [];
            if (isset($validated['text'])) {
                $entry['text'] = $validated['text'];
                $entry['example'] = $validated['example'] ?? null;
            }
            $entry['enabled'] = isset($validated['enabled']) ? (bool) $validated['enabled'] : $entry['enabled'];
            $rules[$id] = $entry;
            $number = array_search($id, array_keys($rules), true) + 1;
            if ($rule === null) {
                $action = 'rule.added';
                $summary = "added Rule {$number}";
            } elseif (isset($validated['text'])) {
                $action = 'rule.edited';
                $summary = "edited Rule {$number}";
            } else {
                $state = $entry['enabled'] ? 'on' : 'off';
                $message = "Rule {$number} turned {$state}";
                $action = 'rule.toggled';
                $summary = "turned Rule {$number} {$state}";
            }
            $this->auditChange($request, $action, $summary, $before, $entry);
            $saved['rules'] = $rules;

            return $saved;
        });

        return $this->saved('harakat-rules', $message);
    }

    public function deleteRule(Request $request, string $rule): RedirectResponse
    {
        abort_if(array_key_exists($rule, PronunciationRules::DEFAULTS), 403, 'Built-in rules can be switched off, but cannot be deleted.');
        $this->settings->updatePashtoPronunciation($request->user()->id, function (array $saved) use ($request, $rule): array {
            if (! isset($saved['rules'][$rule])) {
                throw ValidationException::withMessages(['text' => 'This rule is no longer in the list.']);
            }
            $rules = array_replace(PronunciationRules::DEFAULTS, $saved['rules']);
            $number = array_search($rule, array_keys($rules), true) + 1;
            $this->auditChange($request, 'rule.deleted', "deleted Rule {$number}", $saved['rules'][$rule], null);
            unset($saved['rules'][$rule]);

            return $saved;
        });

        return $this->saved('harakat-rules', 'Saved. Pronunciation rule deleted.');
    }

    public function preview(Request $request, SingingPipeline $pipeline): View
    {
        $input = $request->validate([
            'text' => ['required', 'string', 'max:4000', function ($attribute, $value, $fail): void {
                if (preg_match('//u', $value) !== 1) {
                    $fail('Enter valid Pashto text.');
                } elseif (count(preg_split('/\R/u', $value)) > 40) {
                    $fail('Enter up to 40 lines of Pashto text.');
                }
            }],
            'seconds' => ['sometimes', 'required', 'integer', Rule::in(array_keys(AdminSettingsService::PASHTO_LENGTHS))],
        ]);

        $seconds = (int) ($input['seconds'] ?? 60);

        $preview = $pipeline->prepare($input['text'], $seconds, '', null, [], preview: true);
        $chunk = $preview['marking']['chunks'][0];
        $failed = ! $chunk['provider'] && $chunk['attempts'];
        $reason = match ($chunk['attempts'][array_key_last($chunk['attempts'])]['code'] ?? null) {
            'provider_credentials_unavailable' => 'the marking provider credentials were unavailable',
            'provider_rate_limited' => 'the marking provider reached its rate limit',
            'timeout' => 'the marking provider timed out',
            'provider_network' => 'the marking provider could not be reached',
            'invalid_marking' => 'the marking provider returned an invalid reading',
            default => 'the marking providers were unavailable',
        };

        return $this->index($request)->with([
            'preview' => $preview,
            'previewSeconds' => $seconds,
            'checkNotice' => [
                'type' => $failed ? 'danger' : 'success',
                'message' => $failed ? 'Check could not add harakat because '.$reason.'. The available text is shown below.' : 'Check complete.',
            ],
        ]);
    }

    public function saveWord(Request $request, WordDictionary $dictionary, ?string $word = null): RedirectResponse
    {
        $validated = $request->validate([
            'word' => ['required', 'string', 'max:80'],
            'marked' => ['required', 'string', 'max:300'],
        ]);
        if ($word !== null && WordDictionary::key($word) !== WordDictionary::key($validated['word'])) {
            throw ValidationException::withMessages(['word' => 'Use Clear to add a different word.']);
        }
        $savedWord = $word ?? WordDictionary::key($validated['word']);
        $this->auditWordChange($request, $savedWord, $word === null ? 'saved' : 'corrected',
            fn () => $dictionary->save($validated['word'], $validated['marked'], $word));
        $warnings = WordDictionary::adminWarnings($validated['marked']);
        $message = $warnings ? 'Saved. Note: this breaks '.implode(' and ', $warnings).'.' : 'Saved word.';

        return $this->saved('dictionary', $message, $warnings ? 'warning' : 'success')
            ->with('pashto_word_saved', $savedWord);
    }

    public function approveWord(Request $request, WordDictionary $dictionary): RedirectResponse
    {
        $validated = $request->validate([
            'word' => ['required', 'string', 'max:80'],
            'marked' => ['required', 'string', 'max:300'],
        ]);
        $this->auditWordChange($request, $validated['word'], 'approved',
            fn () => $dictionary->approve($validated['word'], $validated['marked']));

        return $this->saved('dictionary', 'Approved. This word is now yours.')
            ->with('pashto_word_saved', $validated['word']);
    }

    public function backToLearned(Request $request, WordDictionary $dictionary): RedirectResponse
    {
        $validated = $request->validate([
            'word' => ['required', 'string', 'max:80'],
            'confirmed' => ['accepted'],
        ], ['confirmed.accepted' => 'Confirm this action before removing the admin word.']);
        $restore = $request->routeIs('admin.pashto-pronunciation.words.learned');
        $this->auditWordChange($request, $validated['word'], $restore ? 'restored' : 'deleted',
            fn () => $dictionary->backToLearned($validated['word'], $restore));

        return $this->saved('dictionary', $restore ? 'Saved. The learned version is active.' : 'Saved. Word deleted.');
    }

    public function invalidForm(Request $request, ValidationException $error): RedirectResponse
    {
        $card = match (true) {
            $request->routeIs('admin.pashto-pronunciation.settings') => 'where-it-runs',
            $request->routeIs('admin.pashto-pronunciation.sounds') => 'letter-sounds',
            $request->routeIs('admin.pashto-pronunciation.rules.*') => 'harakat-rules',
            $request->routeIs('admin.pashto-pronunciation.preview') => 'check',
            default => 'dictionary',
        };
        $word = $request->route('word');
        if ($request->isMethod('DELETE')) {
            $word = $request->input('word');
        }
        $params = $card === 'dictionary' && is_string($word) && mb_strlen($word) <= 80 ? ['correct' => $word] : [];
        $input = $request->except('_token');
        $input['_pashto_rule'] = $request->route('rule');

        return redirect(route('admin.pashto-pronunciation.index', $params).'#'.$card)
            ->withInput($input)->withErrors($error->errors())
            ->with('pashto_error_card', $card)->with('pashto_form_errors', $error->validator->errors()->all());
    }

    public function limitedCheck(Request $request, array $headers): Response
    {
        return response()->view('pages.admin.pashto-pronunciation', $this->index($request)->getData() + [
            'checkText' => is_string($request->input('text')) ? mb_substr($request->input('text'), 0, 4000) : '',
            'previewSeconds' => $request->integer('seconds', 60),
            'checkNotice' => ['type' => 'danger', 'message' => 'You have used all 10 checks for this hour. Try again when the limit resets.'],
        ], 429, $headers);
    }

    private function auditWordChange(Request $request, string $word, string $verb, \Closure $change): void
    {
        DB::transaction(function () use ($request, $word, $verb, $change): void {
            $snapshot = fn () => DB::table('pashto_words')->where('word', $word)
                ->orderBy('source')->lockForUpdate()->get(['word', 'marked', 'source'])->first();
            $before = $snapshot();
            $change();
            $after = $snapshot();
            $summary = $verb === 'restored' ? "restored the learned reading for {$word}" : "{$verb} {$word}";
            $this->auditChange($request, 'word.'.$verb, $summary,
                $before ? (array) $before : null, $after ? (array) $after : null);
        }, 3);
    }

    private function auditChange(Request $request, string $action, string $summary, ?array $before, ?array $after): void
    {
        AuditLog::create([
            'actor_id' => $request->user()->id,
            'actor_type' => 'admin',
            'action' => 'pashto_pronunciation.'.$action,
            'target_type' => 'pashto_pronunciation',
            'before' => ['value' => $before],
            'after' => ['value' => $after, 'admin_name' => $request->user()->name, 'summary' => $summary],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);
    }

    private function saved(string $card, string $message, string $type = 'success'): RedirectResponse
    {
        return redirect(route('admin.pashto-pronunciation.index').'#'.$card)
            ->with('pashto_notice', compact('card', 'message', 'type'));
    }
}
