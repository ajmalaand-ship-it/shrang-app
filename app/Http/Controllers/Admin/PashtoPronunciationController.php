<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateSongJob;
use App\Models\AuditLog;
use App\Models\GenerationJob;
use App\Services\AdminSettingsService;
use App\Services\GenerationOutcome;
use App\Services\Pashto\ArabicScript;
use App\Services\Pashto\WordReadings;
use App\Services\Pashto\{Clean,DariSungSpelling,Marks,PronunciationTrace,SongShape};
use App\Services\Pashto\PoemLearningLanguage;
use App\Services\Pashto\PronunciationRules;
use App\Services\Pashto\SingerRules;
use App\Services\Pashto\SingingLetters;
use App\Services\Pashto\SingingPipeline;
use App\Services\Pashto\HarakatCallLog;
use App\Services\Pashto\HarakatProviders;
use App\Services\Pashto\WordDictionary;
use Illuminate\Http\JsonResponse;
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
    use PronunciationWordActions;

    public function __construct(private readonly AdminSettingsService $settings) {}

    private function language(): string
    {
        return request()->routeIs('admin.dari-pronunciation.*') ? 'fa_af' : 'ps';
    }

    private function routePrefix(): string
    {
        return $this->language() === 'fa_af' ? 'admin.dari-pronunciation.' : 'admin.pashto-pronunciation.';
    }

    private function target(): string
    {
        return $this->language() === 'fa_af' ? 'dari_pronunciation' : 'pashto_pronunciation';
    }

    private function dictionary(): WordDictionary
    {
        $dictionary = new WordDictionary($this->language());
        if ($this->language() === 'fa_af') {
            abort_unless(\Illuminate\Support\Facades\Schema::hasTable($dictionary->table()), 503, __('admin_pronunciation.unavailable'));
        }

        return $dictionary;
    }

    private function builtInRules(): array
    {
        return $this->language() === 'fa_af' ? [] : PronunciationRules::DEFAULTS;
    }

    public function index(Request $request): View
    {
        $language = $this->language();
        $dari = $language === 'fa_af';
        $dictionary = $this->dictionary();
        $initials = DB::table($dictionary->table())->distinct()
            ->selectRaw('substr(word, 1, 1) as initial')->pluck('initial')->all();
        $alphabet = array_unique([...mb_str_split(implode('', ArabicScript::GROUPS)), ...preg_grep(ArabicScript::LETTER, $initials)]);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:80'],
            'source' => ['nullable', Rule::in(['all', 'recent', 'learned', 'admin', 'review', 'waiting', 'meanings', WordDictionary::NOT_GUIDED, ...($dari ? [WordDictionary::SUGGESTED] : [])])],
            'letter' => ['nullable', Rule::in($alphabet)],
            'correct' => ['nullable', 'string', 'max:80'],
        ]);
        $source = $request->boolean('duplicates') ? 'review' : match ($filters['source'] ?? 'admin') {
            'recent', 'all' => 'admin',
            'suggest' => 'learned',
            default => $filters['source'] ?? 'admin',
        };
        $search = trim($filters['search'] ?? '');
        $letter = $filters['letter'] ?? '';
        $prefix = $dictionary->baseForm($letter);
        $needle = '%'.$dictionary->baseForm($search).'%';
        $blocked = DB::table($dictionary->table('words').' as entry')->where('entry.source', WordDictionary::NOT_GUIDED)
            ->when($letter !== '', fn ($q) => $q->where('entry.word', 'like', $prefix.'%'));
        $active = $dictionary->withoutNotGuided(DB::table($dictionary->table('words').' as entry')
            ->where('entry.source', '!=', WordDictionary::NOT_GUIDED)
            ->where(fn ($q) => $q->where('entry.source', 'admin')->orWhereNotExists(fn ($override) => $override
                ->selectRaw('1')->from($dictionary->table('words').' as correction')
                ->whereColumn('correction.word', 'entry.word')->where('correction.source', 'admin')))
            ->when($letter !== '', fn ($q) => $q->where('entry.word', 'like', $prefix.'%')), 'entry.word');
        if ($search !== '') {
            $active->where('entry.word', 'like', $needle);
            $blocked->where('entry.word', 'like', $needle);
        }
        $meanings = clone $blocked;
        if (\Illuminate\Support\Facades\Schema::hasColumn($dictionary->table(), 'review_readings')) {
            $meanings->whereNotNull('entry.review_readings');
            $blocked->whereNull('entry.review_readings');
        } else {
            $meanings->whereRaw('1 = 0');
        }
        $blockedCount = (clone $blocked)->count();
        $pendingKabuli = null;
        $verified = null;
        if ($dari && \Illuminate\Support\Facades\Schema::hasColumn($dictionary->table(), 'review_readings')) {
            $verified = $dictionary->verifiedKabuli();
            $pendingKabuli = (clone $active)->where('entry.source', WordDictionary::SUGGESTED)
                ->where('entry.review_readings->kabuli->status', 'waiting');
            $active->where(fn ($query) => $query->whereNull('entry.review_readings->kabuli->status')
                ->orWhere('entry.review_readings->kabuli->status', '!=', 'waiting'));
        }
        $counts = (clone $active)->selectRaw('entry.source, COUNT(*) AS total')
            ->groupBy('entry.source')->pluck('total', 'source');
        if ($verified) {
            $guided = (clone $active)->whereIn('entry.word', $verified)->count();
            $counts['admin'] = ($counts['admin'] ?? 0) + $guided;
            $counts['suggest'] = ($counts['suggest'] ?? 0) - $guided;
        }
        $counts['meanings'] = (clone $meanings)->count();
        $highlightedWord = $request->session()->get('pashto_word_saved');
        $waiting = $dictionary->waiting()
            ->when($letter !== '', fn ($q) => $q->where('candidate.word', 'like', $prefix.'%'));
        if ($search !== '') {
            $waiting->where('candidate.word', 'like', $needle);
        }
        $waitingCount = (clone $waiting)->distinct()->count('candidate.word');
        $waitingCount += $pendingKabuli ? (clone $pendingKabuli)->count() : 0;
        $waitingReadings = collect();

        if ($source === 'waiting') {
            $words = (clone $waiting)->select('candidate.word')->selectRaw('MAX(candidate.song_count) as song_count')
                ->selectSub(DB::table($dictionary->table('word_songs').' as observation')
                    ->join('generation_jobs as song', 'song.id', '=', 'observation.generation_job_id')
                    ->whereColumn('observation.word', 'candidate.word')->whereNotNull('observation.marked')
                    ->selectRaw('MAX(song.created_at)'), 'observed_at')
                ->groupBy('candidate.word')->orderByDesc('observed_at')->orderByDesc('song_count')
                ->orderBy('candidate.word')->paginate(50);
            $waitingReadings = DB::table($dictionary->table('word_candidates'))->where('song_count', '>', 0)->whereIn('word', $words->pluck('word'))
                ->orderByDesc('song_count')->orderBy('marked')->get()->groupBy('word');
        } elseif ($source === WordDictionary::NOT_GUIDED) {
            $words = $blocked->orderByDesc('entry.created_at')->orderBy('entry.word')->paginate(25);
        } elseif ($source === 'meanings') {
            $words = $meanings->orderByDesc('entry.updated_at')->orderBy('entry.word')->paginate(25);
        } else {
            $usage = \Illuminate\Support\Facades\Schema::hasColumn($dictionary->table('word_songs'), 'merged_uses')
                ? 'COALESCE(SUM(1 + merged_uses), 0)' : 'COUNT(*)';
            $words = $active->select('entry.*')->selectSub(
                DB::table($dictionary->table('word_songs'))->selectRaw($usage)->whereColumn('word', 'entry.word')->where('used', true),
                'used_in_songs',
            )->where(function ($query) use ($source, $verified) {
                if ($source === 'learned') {
                    $query->whereIn('entry.source', ['learned', WordDictionary::SUGGESTED]);
                    if ($verified) $query->whereNotIn('entry.word', $verified);
                } else {
                    $query->where('entry.source', $source);
                    if ($source === 'admin' && $verified) $query->orWhereIn('entry.word', $verified);
                }
            })
                ->orderByDesc('entry.updated_at')
                ->when(is_string($highlightedWord), fn ($q) => $q->orderByRaw('CASE WHEN entry.word = ? THEN 0 ELSE 1 END', [$highlightedWord]))
                ->orderBy('entry.word')->paginate(25);
        }

        foreach ($words as $entry) {
            $entry->revision = $this->wordRevision($source === 'waiting' ? $waitingReadings[$entry->word] : $entry);
        }

        $editingWord = isset($filters['correct']) ? $dictionary->baseForm($filters['correct']) : null;
        $editingEntry = is_string($editingWord)
            ? $dictionary->withoutNotGuided(DB::table($dictionary->table('words').' as entry')
                ->where('entry.word', $editingWord)->whereNotIn('entry.source', [WordDictionary::NOT_GUIDED, WordDictionary::REVIEW]), 'entry.word')
                ->when($dari, fn ($q) => $q->orderByRaw("CASE entry.source WHEN 'admin' THEN 0 WHEN ? THEN 1 ELSE 2 END", [WordDictionary::SUGGESTED]))
                ->orderBy('entry.source')->first()
            : null;
        if ($editingEntry === null && $source === 'waiting' && is_string($editingWord)) {
            $editingEntry = $this->dictionary()->waiting()->where('candidate.word', $editingWord)
                ->orderByDesc('candidate.song_count')->orderBy('candidate.marked')
                ->select('candidate.word', 'candidate.marked')->selectRaw('NULL as source')->first();
        }
        $hasLearned = $editingEntry?->source === 'admin'
            && ($editingEntry->learned_marked !== null || DB::table($dictionary->table('words'))
                ->where(['word' => $editingEntry->word, 'source' => 'learned'])->exists());
        $duplicates = $source === 'review' ? $dictionary->duplicateGroups()->only($words->pluck('word')->all()) : collect();
        if ($request->boolean('duplicates')) {
            $duplicates = $dictionary->duplicateGroups();
            $counts['review'] = $duplicates->count();
        }
        $selected = $duplicates->isEmpty() ? [] : $dictionary->lookup($duplicates->flatten(1)->pluck('word')->join(' '));

        $recent = GenerationOutcome::live(GenerationJob::query())->with('clip:id,title')
            ->where('job_class', GenerateSongJob::class)->where('request_metadata->language', $language)
            ->latest()->limit(15)->get();

        $controls = $this->settings->pashtoControls($language);

        $wordPolicy = $dari ? [] : WordReadings::settings();
        $fourControls = $dari ? [] : WordReadings::controls(SingerRules::controls($this->settings->pashtoControls(), 'ps', true),$wordPolicy,true);
        return view('pages.admin.pashto-pronunciation', [
            'wordPolicy'=>$wordPolicy, 'fourControls'=>$fourControls,
            'pendingReadings'=>!$dari && $source==='meanings' ? WordReadings::review($wordPolicy) : [],
            'soundExamples' => $this->soundExamples($controls, $language),
            'settings' => $this->settings->pashtoPronunciation($language),
            'pronunciationRoute' => $this->routePrefix(), 'dari' => $dari,
            'markingProviders' => HarakatProviders::options(),
            'providerChoices' => $this->settings->harakatProviders($language),
            'recentMarkingCalls' => app(HarakatCallLog::class)->recent($language),
            'controls' => $controls,
            'presets' => SingingLetters::PRESETS,
            'defaultLetters' => array_column(SingingLetters::DEFAULTS, 'letter'),
            'builtInRules' => array_keys($this->builtInRules()),
            'duplicates' => $duplicates, 'selectedReadings' => $selected, 'dictionary' => $dictionary,
            'editingEntry' => $editingEntry,
            'editingWord' => $editingWord,
            'hasLearned' => $hasLearned,
            'highlightedWord' => $highlightedWord,
            'lengths' => [30 => '30s', 60 => '60s', 180 => '3min'],
            'source' => $source, 'search' => $search, 'letter' => $letter, 'alphabet' => $alphabet, 'counts' => $counts,
            'words' => $words, 'recent' => $recent,
            'kabuliCandidates' => $source === 'waiting' && $pendingKabuli
                ? $pendingKabuli->orderBy('entry.word')->paginate(25, ['entry.*'], 'kabuli_page')->withQueryString()->fragment('dictionary')
                : null,
            'waitingCount' => $waitingCount, 'waitingReadings' => $waitingReadings, 'blockedCount' => $blockedCount,
            'skippedPoems' => $dari ? 0 : count(array_unique(PoemLearningLanguage::skippedJobs())),
            'recentChanges' => AuditLog::where('target_type', $this->target())
                ->latest('created_at')->orderByDesc('id')->limit(5)->get(),
        ]);
    }

    public function wordReadings(Request $request): RedirectResponse
    {
        $action = $request->validate(['action'=>'required|in:old,both,mine,writing,profile,rule,letter'])['action'];
        $key = $request->validate(['word'=>'nullable|string|max:80'])['word'] ?? '';
        $key = WordDictionary::key($key);
        $four = SingerRules::controls($this->settings->pashtoControls(),'ps',true);
        WordReadings::change($request->user()->id,function (&$data) use ($request,$action,$key,$four) {
            $stale = fn () => throw ValidationException::withMessages(['word'=>__('admin_pronunciation.stale_word')]);
            if ($action === 'old') {
                $data['old'] = $request->boolean('enabled');
            } elseif ($action === 'writing') {
                $word = trim($request->validate(['writing'=>'nullable|string|max:100'])['writing'] ?? '');
                if (!isset($this->dictionary()->lookup($key)[$key]) || isset($data['choices'][$key])) $stale();
                if ($word === '') unset($data['writing'][$key]);
                else {
                    ArabicScript::validate($word,'writing');
                    if (WordDictionary::words($word)!==[$word]) $stale();
                    $data['writing'][$key] = $word;
                }
            } elseif (in_array($action,['mine','both'],true)) {
                $pair = $data['pending'][$key] ?? null;
                if (!$pair || ($this->dictionary()->lookup($key)[$key]['marked'] ?? '') !== $pair['readings'][0]['marked']) $stale();
                if ($action==='both') $data['choices'][$key] = $pair['readings'];
                else $data['kept'][$key] = true;
                unset($data['pending'][$key]);
            } elseif ($action === 'profile') {
                $v = $request->validate(['letters'=>'required|in:eastern,kandahari,off','endings'=>'nullable|string|max:1200']);
                $data['four']['letters'] = $v['letters'];
                $data['four']['spoken_heh'] = WordDictionary::words($v['endings'] ?? '');
            } elseif ($action === 'letter') {
                $v = $request->validate(['row'=>'required|string','eastern'=>'nullable|string|max:12','kandahari'=>'nullable|string|max:12']);
                $rows = collect($four['sound_rows'])->keyBy(WordReadings::rowKey(...));
                if (!$rows->has($v['row'])) $stale();
                foreach (['eastern','kandahari'] as $field) {
                    $value = $v[$field] ?? '';
                    if ($value !== '' && !preg_match('/^[\p{Arabic}\p{M}]+$/u',$value)) $stale();
                    $data['four']['rows'][$v['row']][$field] = $value;
                }
            } else {
                $v = $request->validate(['rule'=>'required|string','text'=>'required|string|max:2500']);
                $id = $v['rule'];
                $group = isset($four['rules'][$id]) ? 'rules' : 'extra';
                $row = $four['rules'][$id] ?? PronunciationRules::extra($four,'ps')[$id] ?? null;
                if (!$row) $stale();
                $row['enabled'] = $request->boolean('enabled');
                $row['text'] = $v['text'];
                $data['four'][$group][$id] = $row;
                if (isset(PronunciationRules::safety('ps')[$id])) $data['four']['safety'][$id] = $row['enabled'];
            }
            $this->auditChange($request,'readings.'.$action,'Pashto reading settings',null,['action'=>$action,'word'=>$key]);
        });
        $review = in_array($action,['both','mine'],true);
        return redirect(route($this->routePrefix().'index',['source'=>$review?'meanings':'admin']).'#dictionary')
            ->with('pashto_notice',['card'=>'dictionary','message'=>__('admin_sections.saved'),'type'=>'success']);
    }

    public function settings(Request $request): RedirectResponse|JsonResponse
    {
        $language = $this->language();
        $dari = $language === 'fa_af';
        if ($dari && $request->has('kabuli_small_words')) {
            $key = 'kabuli_small_words';
            $mode = $request->validate([$key => ['required', Rule::in(['nobody', 'admin', 'everyone'])]])[$key];
            $this->settings->updatePashtoPronunciation($request->user()->id, function ($saved) use ($request, $key, $mode) {
                $this->auditChange($request, 'settings.saved', 'Kabuli small words',
                    [$key => $saved[$key] ?? 'admin'], [$key => $mode]);
                return array_replace($saved, [$key => $mode]);
            }, 'fa_af');
            return $this->saved('where-it-runs', __('admin_pronunciation.row_saved'));
        }
        if ($dari && $request->has('kabuli_vowels')) {
            $mode = $request->validate(['kabuli_vowels' => ['required', Rule::in(['plain', 'distinct', 'yeh'])]])['kabuli_vowels'];
            $this->settings->updatePashtoPronunciation($request->user()->id, function ($saved) use ($request, $mode) {
                $this->auditChange($request, 'settings.saved', 'Kabuli vowels',
                    ['kabuli_vowels' => $saved['kabuli_vowels'] ?? 'plain'], ['kabuli_vowels' => $mode]);
                return array_replace($saved, ['kabuli_vowels' => $mode]);
            }, 'fa_af');
            return $this->saved('where-it-runs', __('admin_pronunciation.row_saved'));
        }
        $validated = $request->validate([
            'lengths' => ['required', 'array:30,60,180'],
            'lengths.30' => ['required', 'boolean'],
            'lengths.60' => ['required', 'boolean'],
            'lengths.180' => ['required', 'boolean'],
            'harakat_minimum' => ['sometimes', 'required', 'integer', 'between:0,100'],
            'main_provider' => ['required_with:backup_provider', Rule::in(array_keys(HarakatProviders::options()))],
            'backup_provider' => ['required_with:main_provider', 'different:main_provider', Rule::in(array_keys(HarakatProviders::options()))],
            ...($dari ? ['audience' => ['required', Rule::in(['admin', 'all'])]]
                : ['letters' => ['required', Rule::in(array_keys(SingingLetters::PRESETS))]]),
        ]);
        $this->settings->updatePashtoPronunciation($request->user()->id, function (array $saved) use ($request, $validated, $dari): array {
            $before = [
                'lengths' => array_replace($dari ? [30 => true, 60 => true, 180 => true] : AdminSettingsService::PASHTO_LENGTHS, $saved['lengths'] ?? []),
                ...($dari ? ['audience' => $saved['audience'] ?? 'all'] : ['letters' => $saved['letters'] ?? 'eastern']),
            ];
            $after = ['lengths' => array_map(fn ($value) => (bool) $value, $validated['lengths']), ...($dari ? ['audience' => $validated['audience']] : ['letters' => $validated['letters']])];
            if (isset($validated['harakat_minimum'])) {
                $before['harakat_minimum'] = $saved['harakat_minimum'] ?? AdminSettingsService::HARAKAT_MINIMUM;
                $after['harakat_minimum'] = (int) $validated['harakat_minimum'];
            }
            if (isset($validated['main_provider'], $validated['backup_provider'])) {
                $before['providers'] = $saved['providers'] ?? HarakatProviders::defaults();
                $after['providers'] = ['main' => $validated['main_provider'], 'backup' => $validated['backup_provider']];
            }
            $this->auditChange($request, 'settings.saved', 'saved pronunciation settings', $before, $after);

            return array_replace($saved, $after);
        }, $language);

        if ($request->has('from_songs')) {
            return redirect()->route('admin.song-controls', ['language'=>$this->language()])->with('success', __('admin_sections.saved'));
        }
        return $this->saved('where-it-runs', 'Saved song lengths and way of singing.');
    }

    // Illustrate one row at a time. The example is never saved or sent to a provider.
    private function soundExamples(array $controls, string $language): array
    {
        $words = [
            'ږ' => 'ږغ', 'ښ' => 'ښار', 'ځ' => 'ځای', 'څ' => 'څوک', 'ټ' => 'ټال', 'ډ' => 'ډال', 'ه' => 'ګُلُونَه', 'اُ' => 'اُوْس', 'ګ' => 'ګل',
            'ض' => 'رضا', 'ث' => 'ثواب', 'ذ' => 'ذکر', 'ص' => 'صدا', 'ط' => 'طالب', 'ظ' => 'نظر',
        ];
        $examples = [];
        foreach (SingerRules::cards($controls, $language) as $i => $row) {
            $letter = $row['letter'];
            $word = match ($letter) {
                'ح' => $row['position'] === 'middle' ? 'محبت' : 'حال',
                'ع' => match ($row['position']) {
                    'start' => 'عشق', 'middle' => 'شعر',
                    default => match ($row['action']) {
                        'long' => 'وداع', 'stop' => 'جمع', default => 'جمعِ',
                    },
                },
                default => $words[$letter] ?? $letter,
            };
            $row['enabled'] = true;
            $count = 0;
            $preset = $language === 'ps' ? ($controls['letters'] ?? 'eastern') : 'dari';
            $inputs = [$word];
            if (preg_match('/^\s*([\p{Arabic}\p{M}]+)\s*→/u', $row['example'] ?? '', $match)) {
                $inputs[] = $match[1];
            }
            $inputs[] = ($row['position'] === 'start' ? '' : (mb_substr($row['after'], 0, 1) ?: 'ب'))
                .$letter.($row['position'] === 'end' ? '' : 'ا');
            foreach ($inputs as $input) {
                $out = SingingLetters::transform($input, WordDictionary::key($input, $language), [$row], null, $count, $preset);
                if (!isset($examples[$i]) || $input !== $out) {
                    $examples[$i] = [$input, $out];
                }
                if ($input !== $out) {
                    break;
                }
            }
        }

        return $examples;
    }

    public function tryIt(Request $request, SingingPipeline $pipeline): JsonResponse
    {
        $data = $request->validate([
            'sample' => ['required', 'string', 'max:1000'],
            'style' => ['nullable', 'string', \Illuminate\Validation\Rule::in(array_keys(app(\App\Services\PromptService::class)->getStylesForLanguage('ps')))],
            'seconds' => ['required', 'integer', 'in:30,60,180'],
            'path' => ['required', 'in:local,prepared'],
        ]);
        $text = $data['sample'];
        $seconds = (int) $data['seconds'];
        $language = $this->language();
        $trace = new PronunciationTrace;
        $guide = $seconds === 180 ? null : $this->settings->lyricWordLimits()[$seconds];
        $text = SongShape::withoutHeading($text);
        $styleKey = $language === 'ps' ? SongShape::pashtoStyle($data['style'] ?? '', $text, $seconds) : null;
        if (SongShape::isChaharpareh($styleKey)) {
            $text = SongShape::chaharparehInput($text, $seconds, $this->settings->chaharparehLimits())['lyrics'];
            if ($text === '') {
                throw \Illuminate\Validation\ValidationException::withMessages(['sample' => __('ui.music_style_labels.chaharpareh_required')]);
            }
        }
        $tappa = SongShape::isTappa($styleKey) ? SongShape::tappaInput($text, $styleKey, $seconds, $this->settings->tappaSettings()) : null;
        if ($tappa && ! $tappa['count']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['sample' => __('ui.music_style_labels.tappa_pair')]);
        }
        $prepared = $data['path'] === 'prepared';
        if ($prepared) {
            $result = $pipeline->prepare($text, $seconds, '', null, ['lab'=>true], language: $language, socialGuide: $guide, offline: $trace, styleKey: $styleKey, compare: true);
            $plain = $request->boolean('line') && empty($data['style']);
            $new = $result[$plain ? 'alternate_lines' : 'alternate_lyrics'];
            $out = $result[$plain ? 'sung_lines' : 'lyrics'];
        } else {
            $out = Clean::withoutTatweel($tappa['input'] ?? $text);
            if ($language === 'fa_af') {
                $new = DariSungSpelling::local($out, four: true);
            }
            $out = $language === 'fa_af' ? DariSungSpelling::local($out, $trace) : Marks::normaliseZwarakai($out);
        }
        if ($styleKey !== null && ! $prepared) {
            $out = SongShape::pashto($text, $out, $styleKey, $seconds, $guide ?? 0, tappa: $tappa)['lyrics'];
        } elseif ($language === 'fa_af' && $guide !== null && empty($plain)) {
            $new = SongShape::social($text, $new, $language, $seconds, $guide, false)['lyrics'];
            $out = SongShape::social($text, $out, $language, $seconds, $guide, false)['lyrics'];
        }

        return response()->json(['card' => 'letter-sounds', 'text' => $out, 'four' => $new ?? $out, 'changes' => $trace->changes])
            ->header('Cache-Control', 'private, no-store');
    }

    public function safety(Request $request): RedirectResponse|JsonResponse
    {
        $lang = $this->language();
        $data = $request->validate(['key' => ['required', Rule::in(array_keys(PronunciationRules::safety($lang)))], 'enabled' => ['required', 'boolean']]);
        $this->settings->updatePashtoPronunciation($request->user()->id, function ($saved) use ($lang, $data, $request) {
            $key = $data['key'];
            $before = PronunciationRules::switches($saved, $lang)[$key];
            $saved['safety'][$key] = (bool) $data['enabled'];
            $this->auditChange($request, 'safety.toggled', 'Changed '.$key, [$key => $before], [$key => $saved['safety'][$key]]);

            return $saved;
        }, $lang);

        return $this->saved('letter-sounds', 'Saved safety setting.');
    }

    private function saveTable(Request $request): RedirectResponse|JsonResponse
    {
        $lang = $this->language();
        $reset = $request->input('action') === 'reset';
        $request->validate(['revision' => ['required', 'string', 'size:64'], 'rows' => ['required', 'json', 'max:300000']]);
        $request->merge(['items' => json_decode($request->input('rows'), true)]);
        $actions = $lang === 'ps' ? ['replace', 'preset', 'remove', 'zabar', 'silent', 'initial', 'initial_o'] : ['replace', 'remove', 'zabar', 'long', 'stop', 'connected'];
        $data = $request->validate([
            'items' => ['present', 'array', 'list', 'max:100'],
            'items.*' => ['array:letter,position,action,after,except,enabled,four,order,example,note,eastern,kandahari'],
            'items.*.letter' => ['required', 'string', 'regex:/\A(?=\p{scx:Arabic})\p{L}\p{M}*\z/u'],
            'items.*.position' => ['required', 'in:start,middle,end,any'],
            'items.*.action' => ['required', Rule::in($actions)],
            'items.*.after' => ['present', 'string', 'max:80', 'regex:/\A(?:(?=\p{scx:Arabic})\p{L}|[\p{M}\x{200C} ،,])*\z/u'],
            'items.*.except' => ['present', 'string', 'max:1000', 'regex:/\A[\p{scx:Arabic}\p{M}\x{200C}\s،,]*\z/u'],
            'items.*.four' => ['sometimes', 'boolean'],
            'items.*.enabled' => ['required', 'boolean'],
            'items.*.order' => ['required', 'integer', 'between:0,9999'],
            'items.*.example' => ['present', 'string', 'max:300'],
            'items.*.note' => ['present', 'string', 'max:200'],
            'items.*.eastern' => ['present', 'string', 'regex:/\A(?:(?=\p{scx:Arabic})\p{L}\p{M}*)?\z/u'],
            'items.*.kandahari' => ['sometimes', 'string', 'regex:/\A(?:(?=\p{scx:Arabic})\p{L}\p{M}*)?\z/u'],
        ], [
            'items.*.letter.regex' => 'Enter one Arabic-script letter with optional marks.',
            'items.*.eastern.regex' => 'Enter one Arabic-script letter with optional marks or leave Eastern blank.',
            'items.*.kandahari.regex' => 'Enter one Arabic-script letter with optional marks or leave Kandahari blank.',
        ]);
        $rows = [];
        foreach ($data['items'] as $i => $row) {
            $row['after'] = preg_replace('/[ ،,]/u', '', $row['after']);
            $words = preg_split('/[\s،,]+/u', $row['except'], -1, PREG_SPLIT_NO_EMPTY);
            $row['except'] = implode(' ', $words);
            $row['enabled'] = (bool) $row['enabled'];
            $row['order'] = (int) $row['order'];
            $row['kandahari'] ??= '';
            $position = $row['position'];
            $action = $row['action'];
            if (($position === 'start' && $row['after'] !== '')
                || (in_array($action, ['zabar', 'silent', 'long', 'stop'], true) && $position !== 'end')
                || ($action === 'initial_o' && ($row['letter'] !== 'اُ' || $position !== 'start'))
                || ($action === 'silent' && $row['letter'] !== 'ه')
                || ($action === 'long' && $row['after'] === '') || ($action === 'connected' && $position === 'end')
                || ($action === 'initial' && ($row['letter'] !== 'ع' || $position !== 'start'))
                || (in_array($action, ['initial', 'replace', 'stop', 'connected'], true) && $row['eastern'] === '')) {
                throw ValidationException::withMessages(['rows' => 'Check position, action and replacement on row '.($i + 1).'.']);
            }
            $rows[] = $row;
        }
        usort($rows, fn ($a, $b) => $a['order'] <=> $b['order']);
        return $this->saveLetters($request, $reset ? 'reset' : 'save', $rows);
    }

    private function saveLetters(Request $request, string $action, array $rows): JsonResponse|RedirectResponse
    {
        $lang = $this->language();
        $revision = '';
        $this->settings->updatePashtoPronunciation($request->user()->id, function ($saved) use ($request, $lang, $rows, $action, &$revision) {
            $before = SingerRules::cards($saved, $lang);
            $raw = SingingLetters::rows($saved, $lang);
            if ($request->input('revision') !== hash('sha256', json_encode($raw))) {
                throw ValidationException::withMessages(['rows' => 'Letter sounds changed. Reload this page before saving.']);
            }
            // Capture the installed rules under the same lock, before the first edit.
            $saved['safe_letters'] ??= $before;
            if ($action === 'toggle') {
                $index = $request->integer('index');
                $rows = $before;
                abort_unless(isset($rows[$index]), 422);
                $rows[$index][$request->input('singer')] = $request->boolean('on');
            } elseif ($action === 'reset') {
                $rows = $saved['safe_letters'];
            }
            $saved['sound_rows'] = $rows;
            $saved['singer_rules'] = true;
            $after = SingerRules::cards($saved, $lang);
            $revision = hash('sha256', json_encode($rows));
            $this->auditChange($request, 'letters.'.($action === 'reset' ? 'reset' : 'saved'), 'Letter sounds', $before, $after);

            return $saved;
        }, $lang);

        return $request->expectsJson()
            ? response()->json(['card'=>'letter-sounds', 'message'=>'Saved', 'type'=>'success', 'revision'=>$revision])
            : $this->saved('letter-sounds', 'Saved letter sounds.');
    }

    private function allRules(array $saved): array
    {
        return array_diff_key(array_replace($this->builtInRules(), $saved['rules'] ?? []), $saved['deleted'] ?? [])
            + PronunciationRules::extra($saved, $this->language());
    }

    public function sounds(Request $request): RedirectResponse|JsonResponse
    {
        if ($request->input('action') === 'toggle') {
            $request->validate(['index'=>'required|integer|min:0|max:99', 'singer'=>'required|in:enabled,four', 'on'=>'required|boolean']);

            return $this->saveLetters($request, 'toggle', []);
        }
        if ($request->has('revision') || $this->language() === 'fa_af') {
            return $this->saveTable($request);
        }
        abort_if(isset($this->settings->pashtoControls()['sound_rows']), 409);
        $reset = $request->input('action') === 'reset';
        $validated = [];
        if (! $reset) {
            $arabicLetter = 'regex:/\A(?=\p{scx:Arabic}\z)\p{L}\z/u';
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

    public function spokenHeh(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['spoken_heh' => ['present', 'nullable', 'string']]);
        $words = preg_split('/[\s,،]+/u', $data['spoken_heh'] ?? '', -1, PREG_SPLIT_NO_EMPTY);
        $exceptions = [];
        foreach ($words as $word) {
            $plain = WordDictionary::key($word);
            if (! preg_match('/\A(?:(?=\p{scx:Arabic})\p{L})+ه\z/u', $plain) || str_ends_with($word, 'ۀ')) {
                throw ValidationException::withMessages(['spoken_heh' => __('admin_pronunciation.heh_invalid')]);
            }
            $exceptions[$plain] = $plain;
        }
        $this->settings->updatePashtoPronunciation($request->user()->id, function (array $saved) use ($request, $exceptions): array {
            $before = $saved['spoken_heh'] ?? PronunciationRules::PRONOUNCED_HEH;
            $saved['spoken_heh'] = array_values($exceptions);
            $this->auditChange($request, 'spoken_heh.updated', __('admin_pronunciation.heh_saved'), $before, $saved['spoken_heh']);

            return $saved;
        });

        return $this->saved('letter-sounds', __('admin_pronunciation.heh_saved'));
    }

    public function saveRule(Request $request, ?string $rule = null): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'text' => [$rule === null ? 'required' : 'sometimes', 'filled', 'string', in_array($rule, ['base', 'fill', 'spoken-ending'], true) ? 'max:6000' : 'max:300'],
            'example' => ['nullable', 'string', 'max:300'],
            'enabled' => [$rule === null ? 'required' : 'required_without:text', 'boolean'],
        ]);
        $message = $rule === null ? 'Saved new pronunciation rule.' : 'Saved pronunciation rule.';
        $id = $rule ?? (string) Str::uuid();
        $this->settings->updatePashtoPronunciation($request->user()->id, function (array $saved) use ($request, $rule, $id, $validated, &$message): array {
            $rules = $this->allRules($saved);
            if ($rule === null && count(array_diff_key($rules, PronunciationRules::extra($saved, $this->language()))) >= 30) {
                throw ValidationException::withMessages(['text' => 'You can save up to 30 rules.']);
            }
            if ($rule !== null && ! isset($rules[$rule])) {
                throw ValidationException::withMessages(['text' => 'This rule is no longer in the list. Reload and try again.']);
            }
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
            if (isset(PronunciationRules::extra($saved, $this->language())[$id])) {
                if (isset($validated['text'])) {
                    $saved['extra'][$id] = $entry;
                } else {
                    $saved['extra'][$id]['enabled'] = $entry['enabled'];
                }
            } else {
                $saved['rules'][$id] = $entry;
            }

            return $saved;
        }, $this->language());

        return $this->saved('harakat-rules', $message, item: $id);
    }

    public function deleteRule(Request $request, string $rule): RedirectResponse|JsonResponse
    {
        $this->settings->updatePashtoPronunciation($request->user()->id, function (array $saved) use ($request, $rule): array {
            $rules = $this->allRules($saved);
            if (! isset($rules[$rule])) {
                throw ValidationException::withMessages(['text' => 'This rule is no longer in the list.']);
            }
            $number = array_search($rule, array_keys($rules), true) + 1;
            $this->auditChange($request, 'rule.deleted', "deleted Rule {$number}", $rules[$rule], null);
            if (isset(($this->builtInRules() + PronunciationRules::extra($saved, $this->language()))[$rule])) {
                $saved['deleted'][$rule] = true;
                if (isset($this->builtInRules()[$rule])) {
                    $saved['safety'][$rule] ??= $rules[$rule]['enabled'];
                }
            }
            unset($saved['rules'][$rule],$saved['extra'][$rule]);

            return $saved;
        }, $this->language());

        return $this->saved('harakat-rules', 'Saved. Pronunciation rule deleted.');
    }

    public function preview(Request $request, SingingPipeline $pipeline): View
    {
        $input = $request->validate([
            'text' => ['required', 'string', 'max:4000', function ($attribute, $value, $fail): void {
                if (preg_match('//u', $value) !== 1) {
                    $fail($this->language() === 'fa_af' ? __('admin_pronunciation.valid_text') : 'Enter valid Pashto text.');
                } elseif (count(preg_split('/\R/u', $value)) > 40) {
                    $fail($this->language() === 'fa_af' ? __('admin_pronunciation.max_lines') : 'Enter up to 40 lines of Pashto text.');
                }
            }],
            'seconds' => ['sometimes', 'required', 'integer', Rule::in(array_keys(AdminSettingsService::PASHTO_LENGTHS))],
        ]);

        $seconds = (int) ($input['seconds'] ?? 60);

        $preview = $pipeline->prepare($input['text'], $seconds, '', null, [], preview: true, language: $this->language());
        $chunks = $preview['marking']['chunks'];
        $chunk = collect($chunks)->first(fn ($chunk) => ! $chunk['provider'] && $chunk['attempts']) ?? $chunks[0];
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

    public function saveWord(Request $request, ?string $word = null): RedirectResponse|JsonResponse
    {
        $dictionary = $this->dictionary();
        $validated = $request->validate([
            'word' => ['required', 'string', 'max:80'],
            'marked' => ['nullable', 'string', 'max:300'],
            'sing_as' => ['nullable', 'string', 'max:300'],
            'suggestion' => ['sometimes', 'boolean'],
        ]);
        $savedWord = $dictionary->baseForm($word ?? $validated['word']);
        $marked = $validated['marked'] ?? null;
        $this->auditWordChange($request, $savedWord, $word === null ? 'saved' : 'corrected',
            fn () => $dictionary->save($validated['word'], $marked, $word, $validated['sing_as'] ?? null,
                false));
        $warnings = $this->language() === 'fa_af' ? [] : WordDictionary::adminWarnings($marked ?? $validated['word']);
        $message = $warnings ? 'Saved. Note: this breaks '.implode(' and ', $warnings).'.' : 'Saved word.';

        return $this->saved('dictionary', $message, $warnings ? 'warning' : 'success', $savedWord);
    }

    public function keepWord(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'word' => ['required', 'string', 'max:80'],
            'source' => ['required', Rule::in(['admin', 'learned', WordDictionary::SUGGESTED, WordDictionary::NOT_GUIDED])],
            'snapshot' => ['required', 'string', 'size:64'],
            'confirmed' => ['accepted'],
        ]);
        $dictionary = $this->dictionary();
        $this->auditWordChange($request, $dictionary->baseForm($data['word']), 'kept',
            fn () => $dictionary->keep($data['word'], $data['source'], $data['snapshot']));

        return $this->saved('dictionary', __('admin_pronunciation.kept'));
    }

    public function reviewSuggestion(Request $request): RedirectResponse|JsonResponse
    {
        $dictionary = $this->dictionary();
        $approve = $request->isMethod('POST');
        $validated = $request->validate([
            'word' => ['required', 'string', 'max:80'],
            ...($approve ? [] : ['confirmed' => ['accepted']]),
        ]);
        $word = $dictionary->baseForm($validated['word']);
        $this->auditWordChange($request, $word, $approve ? 'suggestion_approved' : 'suggestion_deleted',
            fn () => $dictionary->reviewSuggestion($word, $approve));

        return $this->saved('dictionary', __($approve ? 'admin_pronunciation.suggestion_approved' : 'admin_pronunciation.suggestion_deleted'), word: $word);
    }

    public function approveWord(Request $request): RedirectResponse|JsonResponse
    {
        $dictionary = $this->dictionary();
        $validated = $request->validate([
            'word' => ['required', 'string', 'max:80'],
            'marked' => ['required', 'string', 'max:300'],
        ]);
        $validated['word'] = $dictionary->baseForm($validated['word']);
        $this->auditWordChange($request, $validated['word'], 'approved',
            fn () => $dictionary->approve($validated['word'], $validated['marked']));

        return $this->saved('dictionary', 'Approved. This word is now yours.', word: $validated['word']);
    }

    public function backToLearned(Request $request): RedirectResponse|JsonResponse
    {
        $dictionary = $this->dictionary();
        $validated = $request->validate([
            'word' => ['required', 'string', 'max:80'],
            'confirmed' => ['accepted'],
        ], ['confirmed.accepted' => 'Confirm this action before removing the admin word.']);
        $restore = $request->routeIs($this->routePrefix().'words.learned');
        $validated['word'] = $dictionary->baseForm($validated['word']);
        $this->auditWordChange($request, $validated['word'], $restore ? 'restored' : 'deleted',
            fn () => $dictionary->backToLearned($validated['word'], $restore));

        return $this->saved('dictionary', $restore ? 'Saved. The learned version is excluded from songs until approved.' : 'Saved. Word deleted.');
    }

    public function saveMeanings(Request $request): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'word' => ['required', 'string', 'max:80'],
            'editing' => ['required', 'boolean'],
            'readings' => ['required', 'array', 'min:2'],
            'readings.*' => ['array:marked,hint'],
            'readings.*.marked' => ['required', 'string', 'max:160'],
            'readings.*.hint' => ['required', 'string', 'max:100', 'not_regex:/[\r\n]/'],
        ]);
        $dictionary = $this->dictionary();
        DB::transaction(function () use ($request, $data, $dictionary) {
            $word = $dictionary->baseForm($data['word']);
            $previous = DB::table($dictionary->table())->where('word', $word)->lockForUpdate()->value('review_readings');
            (new \App\Services\Pashto\TwoMeanings($dictionary))->save($data['word'], $data['readings'], (bool) $data['editing']);
            $this->auditChange($request, 'word.meanings', "updated meanings for {$word}",
                json_decode($previous ?? 'null', true), $data['readings']);
        }, 3);

        return $this->saved('dictionary', __('admin_pronunciation.row_saved'));
    }

    public function removeGuidance(Request $request): RedirectResponse|JsonResponse
    {
        $dictionary = $this->dictionary();
        $data = $request->validate(['word' => ['required', 'string', 'max:80'], 'confirmed' => ['accepted']]);
        $word = $data['word'];
        DB::transaction(function () use ($request, $dictionary, $word): void {
            $dictionary->removeGuidance($word);
            $this->auditChange($request, 'word.not_guided', "stopped guiding {$word}", null, [
                'word' => $word, 'source' => WordDictionary::NOT_GUIDED,
            ]);
        }, 3);

        return $this->saved('dictionary', 'Saved. Shrang will stop guiding this word.');
    }

    public function restoreGuidance(Request $request): RedirectResponse|JsonResponse
    {
        $dictionary = $this->dictionary();
        $data = $request->validate(['word' => ['required', 'string', 'max:80']]);
        $word = $data['word'];
        DB::transaction(function () use ($request, $dictionary, $word): void {
            $dictionary->restoreGuidance($word);
            $this->auditChange($request, 'word.guidance_restored', "allowed learning again for {$word}", [
                'word' => $word, 'source' => WordDictionary::NOT_GUIDED,
            ], null);
        }, 3);

        return $this->saved('dictionary', 'Saved. Shrang can learn this word again.');
    }

    public function invalidForm(Request $request, ValidationException $error): RedirectResponse
    {
        $card = match (true) {
            $request->routeIs($this->routePrefix().'settings') => 'where-it-runs',
            $request->routeIs($this->routePrefix().'sounds') => 'letter-sounds',
            $request->routeIs($this->routePrefix().'rules.spoken-heh') => 'letter-sounds',
            $request->routeIs($this->routePrefix().'rules.*') => 'harakat-rules',
            $request->routeIs($this->routePrefix().'preview') => 'check',
            default => 'dictionary',
        };
        $word = $request->route('word');
        if ($request->isMethod('DELETE')) {
            $word = $request->input('word');
        }
        $params = $card === 'dictionary' && is_string($word) && mb_strlen($word) <= 80 ? ['correct' => $word] : [];
        if (isset($error->errors()['existing_word'][0])) {
            $existing = $error->errors()['existing_word'][0];
            $folder = $error->errors()['existing_source'][0];
            $params = ['search' => $existing, 'source' => $folder];
            if (!in_array($folder, ['blocked', 'review'], true)) {
                $params['correct'] = $existing;
            }
        }
        $input = isset($existing) ? [] : $request->except('_token');
        $input['_pashto_rule'] = $request->route('rule');

        return redirect(route($this->routePrefix().'index', $params).'#'.$card)
            ->withInput($input)->withErrors($error->errors())
            ->with('pashto_error_card', $card)->with('pashto_form_errors', $error->validator->errors()->has('existing_word')
                ? $error->errors()['word'] : $error->validator->errors()->all());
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
        $dictionary = $this->dictionary();
        DB::transaction(function () use ($request, $word, $verb, $change, $dictionary): void {
            $snapshot = fn () => DB::table($dictionary->table('words'))->where('word', $word)
                ->when($this->language() === 'fa_af', fn ($q) => $q->orderByRaw("CASE source WHEN 'admin' THEN 0 WHEN ? THEN 1 ELSE 2 END", [WordDictionary::SUGGESTED]))
                ->orderBy('source')->lockForUpdate()->get(['word', 'marked', 'source', 'typed_word', 'sing_as'])->first();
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
            'action' => $this->target().'.'.$action,
            'target_type' => $this->target(),
            'before' => ['value' => $before],
            'after' => ['value' => $after, 'admin_name' => $request->user()->name, 'summary' => $summary],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);
    }

    private function saved(string $card, string $message, string $type = 'success', ?string $word = null, ?string $item = null): RedirectResponse|JsonResponse
    {
        if (request()->expectsJson()) {
            return response()->json(compact('card', 'message', 'type', 'word', 'item'));
        }

        return redirect(route($this->routePrefix().'index').'#'.$card)
            ->with('pashto_notice', compact('card', 'message', 'type'))
            ->with('pashto_word_saved', $word);
    }
}
