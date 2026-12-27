<?php
namespace App\Http\Controllers\Admin;

use App\Services\OwnerSongs;
use App\Http\Controllers\Controller;
use App\Models\AdminSetting;
use App\Services\AdminSettingsService;
use App\Services\LanguageService;
use App\Services\AI\LyriaModeResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AiSettingsController extends Controller
{
    public function __construct(private readonly AdminSettingsService $settings) {}

    private const MUSIC = 'music_provider_preferences';

    public function index(): View
    {
        $bedMode  = $this->settings->get('lyria_bed_mode',  'dev_pro_180');

        $lyricsSettings = [
            ...array_combine(array_map(fn ($seconds) => 'lyrics_timeout_'.$seconds, array_keys(AdminSettingsService::LYRICS_TIMEOUTS)), array_values($this->settings->lyricsTimeouts())),
            'lyrics_topic_max_chars' => $this->settings->lyricsTopicMaxChars(),
            'lyrics_diacritics_languages' => $this->settings->lyricsDiacriticsLanguages(),
            'lyrics_enabled' => $this->settings->lyricsEnabled(),
            'lyrics_provider' => $this->settings->get('lyrics_provider', 'gemini'),
            'lyrics_model' => app(\App\Services\LyricsWriterSettings::class)->model(),
            'lyrics_rate_limit_per_hour' => $this->settings->lyricsRateLimit(),
            'lyrics_provider_overrides' => $this->settings->get('lyrics_provider_overrides', []),
        ];
        return view('pages.admin.ai.index', ['bedMode'=>$bedMode,'lyricsSettings'=>$lyricsSettings,'coverSettings'=>['auto_cover_enabled'=>$this->settings->autoCoverEnabled(),'credit_cost_cover_new'=>$this->settings->newCoverCost(),'cover_model'=>$this->settings->coverModel()]]);
    }

    public function update(Request $request): RedirectResponse
    {
        $key = $request->input('key');
        // Cover and writer settings already log their own grouped transactions.
        if (!is_string($key) || in_array($key, ['cover_settings', 'lyrics_settings'], true)) {
            return $this->save($request);
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $key) {
            $read = fn () => match ($key) {
                OwnerSongs::CREATE, OwnerSongs::FIX => $this->settings->get($key, 'admins'),
                LyriaModeResolver::PASHTO_FOUR => $this->settings->pashtoFourAudience(),
                self::MUSIC => $this->settings->get($key, []),
                AdminSettingsService::LYRIC_WORD_LIMITS => $this->settings->lyricWordLimits()
                    + $this->settings->ghazalLimits() + $this->settings->tappaSettings() + $this->settings->chaharparehLimits(),
                AdminSettingsService::SONG_LANGUAGE_SUPPORT => $this->settings->songLanguageSupport(),
                AdminSettingsService::THREE_MINUTE_LANGUAGES => $this->settings->threeMinuteLanguages(),
                AdminSettingsService::RECITATION_PUBLIC => $this->settings->recitationPublic(),
                AdminSettingsService::NEW_VOICE_CHOICES => $this->settings->newVoiceChoices(),
                'lyria_song_mode' => $this->settings->get($key, 'dev_pro_60'),
                'lyria_bed_mode' => $this->settings->get($key, 'dev_pro_180'),
                default => null,
            };
            AdminSetting::where('key', $key)->lockForUpdate()->first();
            $before = $read();
            $response = $this->save($request);
            $after = $read();
            if ($before !== $after) {
                \App\Models\AuditLog::create([
                    'actor_id' => $request->user()->id, 'actor_type' => 'admin',
                    'action' => 'ai.settings.updated', 'target_type' => 'ai_settings',
                    'before' => [$key => $before], 'after' => [$key => $after], 'created_at' => now(),
                ]);
            }

            return $request->has('from_songs')
                ? redirect()->route('admin.song-controls', ['language'=>$request->input('from_songs')])->with('success', __('admin_sections.saved'))
                : $response;
        });
    }

    private function save(Request $request): RedirectResponse
    {
        if (in_array($request->input('key'), [OwnerSongs::CREATE, OwnerSongs::FIX], true)) {
            $value = $request->validate(['value' => 'required|in:off,admins'])['value'];
            $key = $request->input('key');
            \App\Models\AdminSetting::updateOrCreate(['key' => $key], [
                'value' => $value, 'cast' => 'string', 'group' => 'ai', 'is_public' => false,
                'label' => __('song_edit.'.$key, [], 'en'), 'updated_by' => $request->user()->id,
            ]);
            $this->settings->flush($key);
            return redirect()->route('admin.ai.index')->with('success', __('pop.setting_saved'));
        }
        if ($request->input('key') === LyriaModeResolver::PASHTO_FOUR) {
            $value = $request->validate(['value' => ['required', 'in:off,admins,everyone']])['value'];
            $this->settings->setPashtoFour($value, $request->user()->id);

            return redirect()->route('admin.ai.index')->with('success', __('pop.setting_saved'));
        }
        if ($request->input('key') === self::MUSIC) {
            $languages = implode(',', LanguageService::SUPPORTED);
            $preferences = $request->validate([
                'providers' => ['required', 'array:'.$languages, 'required_array_keys:'.$languages],
                'providers.*' => ['required', 'array:main,backup,long'],
                'providers.*.main' => ['required', 'in:lyria,elevenlabs'],
                'providers.*.backup' => ['required', 'in:off,lyria,elevenlabs'],
                'providers.*.long' => ['required', 'in:off,elevenlabs'],
            ])['providers'];
            foreach ($preferences as $row) {
                if ($row['main'] === $row['backup']) {
                    throw ValidationException::withMessages(['providers' => __('admin_sections.duplicate_provider')]);
                }
            }
            $actor = (string) $request->user()->id;
            AdminSetting::firstOrCreate(['key' => self::MUSIC], [
                'value' => '{}', 'cast' => 'json', 'group' => 'ai',
                'label' => 'Music provider preferences', 'is_public' => false, 'updated_by' => $actor,
            ]);
            $this->settings->set(self::MUSIC, $preferences, $actor);

            return redirect()->route('admin.ai.index')->with('success', __('admin_sections.saved'));
        }
        if ($request->input('key') === AdminSettingsService::LYRIC_WORD_LIMITS) {
            $limits = $request->validate([
                'word_limits' => ['required', 'array:30,60,180,slow,fast,tappa,modern_tappa,tappa_60,tappa_30,tappa_call,chaharpareh_180,chaharpareh_60,chaharpareh_30'],
                'word_limits.chaharpareh_180' => ['sometimes', 'required', 'integer', 'min:2'],
                'word_limits.chaharpareh_60' => ['sometimes', 'required', 'integer', 'min:1'],
                'word_limits.chaharpareh_30' => ['sometimes', 'required', 'integer', 'min:1'],
                'word_limits.slow' => ['sometimes', 'required', 'integer', 'min:2'],
                'word_limits.fast' => ['sometimes', 'required', 'integer', 'min:2'],
                'word_limits.tappa' => ['sometimes', 'required', 'integer', 'min:1'],
                'word_limits.modern_tappa' => ['sometimes', 'required', 'integer', 'min:1'],
                'word_limits.tappa_60' => ['sometimes', 'required', 'integer', 'min:1'],
                'word_limits.tappa_30' => ['sometimes', 'required', 'integer', 'min:1'],
                'word_limits.tappa_call' => ['sometimes', 'required', 'boolean'],
                'word_limits.30' => ['required', 'integer', 'min:1'],
                'word_limits.60' => ['required', 'integer', 'min:1'],
                'word_limits.180' => ['required', 'integer', 'min:1'],
            ])['word_limits'];
            $this->settings->saveLyricWordLimits(array_map('intval', $limits), (string) $request->user()->id);

            return redirect()->route('admin.ai.index')->with('success', __('ui.create_v2.lyrics_word_limits_saved', [], 'en'));
        }
        if ($request->input('key') === AdminSettingsService::SONG_LANGUAGE_SUPPORT) {
            $languages = implode(',', LanguageService::GENERATION);
            $levels = $request->validate([
                'support_levels' => ['required', 'array:'.$languages, 'required_array_keys:'.$languages],
                'support_levels.*' => ['required', 'in:supported,experimental'],
            ])['support_levels'];
            $this->settings->saveSongLanguageSupport($levels, (string) $request->user()->id);

            return redirect()->route('admin.ai.index')->with('success', 'Song language support saved.');
        }
        if ($request->input('key') === AdminSettingsService::THREE_MINUTE_LANGUAGES) {
            $request->merge(['languages' => $request->input('languages', [])]);
            $allowed = $request->validate([
                'languages' => ['array'],
                'languages.*' => ['string', 'distinct', \Illuminate\Validation\Rule::in(\App\Services\LanguageService::SUPPORTED)],
            ])['languages'];
            $key = AdminSettingsService::THREE_MINUTE_LANGUAGES;
            $actor = (string) $request->user()->id;
            AdminSetting::firstOrCreate(['key' => $key], [
                'value' => json_encode(\App\Services\LanguageService::SUPPORTED), 'cast' => 'json', 'group' => 'ai',
                'label' => 'Languages allowed for 3-minute songs', 'is_public' => false, 'updated_by' => $actor,
            ]);
            $this->settings->set($key, $allowed, $actor);

            return redirect()->route('admin.ai.index')->with('success', '3-minute song languages saved.');
        }
        if ($request->input('key') === AdminSettingsService::RECITATION_PUBLIC) {
            $value = $request->validate(['value' => ['required', 'boolean']])['value'];
            $key = AdminSettingsService::RECITATION_PUBLIC;
            AdminSetting::updateOrCreate(['key' => $key], [
                'value' => (string) (int) $value, 'cast' => 'bool', 'group' => 'ai',
                'label' => __('admin_sections.recitation_access'), 'is_public' => false,
                'updated_by' => $request->user()->id,
            ]);
            $this->settings->flush($key);

            return redirect()->route('admin.ai.index', ['section' => 'voices'])->with('success', __('admin_sections.saved'));
        }
        if ($request->input('key') === AdminSettingsService::NEW_VOICE_CHOICES) {
            $mode = $request->validate(['value' => ['required', 'in:off,preview,on']])['value'];
            $key = AdminSettingsService::NEW_VOICE_CHOICES;
            $actor = (string) $request->user()->id;
            $setting = AdminSetting::query()->firstOrCreate(['key' => $key], [
                'value' => $mode,
                'cast' => 'string',
                'group' => 'ai',
                'label' => 'New voice choices',
                'is_public' => false,
                'updated_by' => $actor,
            ]);
            if ($setting->value !== $mode) {
                $this->settings->set($key, $mode, $actor);
            } else {
                $this->settings->flush($key);
            }

            return redirect()->route('admin.ai.index')->with('success', 'New voice choices updated.');
        }
        if ($request->input('key') === 'cover_settings') return $this->updateCover($request);
        if ($request->input('key') === 'lyrics_settings') return $this->updateLyrics($request);
        $validated = $request->validate([
            'key'   => ['required', 'string', 'in:lyria_song_mode,lyria_bed_mode'],
            'value' => ['required', 'string', 'in:dev_clip_30,dev_pro_60,dev_pro_180,vertex_002_30,vertex_lyria3_pro'],
        ]);

        $this->settings->set($validated['key'], $validated['value'], $request->user()->id);

        return redirect()->route('admin.ai.index')
            ->with('success', 'AI setting updated.');
    }
    private function updateCover(Request $request): RedirectResponse
    {
        $values=$request->validate(['auto_cover_enabled'=>['required','boolean'],'credit_cost_cover_new'=>['prohibited'],'cover_model'=>['required','string','max:100','regex:/\Agemini-[a-zA-Z0-9._-]{1,90}\z/']]);
        \Illuminate\Support\Facades\DB::transaction(function()use($values,$request){
            $before=[];
            foreach($values as $key=>$value){
                $before[$key]=$this->settings->get($key);
                \App\Models\AdminSetting::firstOrCreate(['key'=>$key],['value'=>'','cast'=>$key==='auto_cover_enabled'?'bool':($key==='credit_cost_cover_new'?'int':'string'),'group'=>'ai','label'=>str_replace('_',' ',$key),'is_public'=>false]);
                $this->settings->set($key,$value,$request->user()->id);
            }
            \App\Models\AuditLog::create(['actor_id'=>$request->user()->id,'actor_type'=>'admin','action'=>'cover.settings.updated','target_type'=>'cover_settings','before'=>$before,'after'=>$values,'created_at'=>now()]);
        });
        return redirect()->route('admin.ai.index')->with('success',__('ui.covers.settings_saved'));
    }

    private function updateLyrics(Request $request): RedirectResponse
    {
        $request->merge(['lyrics_diacritics_languages' => $request->input('lyrics_diacritics_languages', [])]);
        $validated = $request->validate([
            ...array_fill_keys(array_map(fn ($seconds) => 'lyrics_timeout_'.$seconds, array_keys(AdminSettingsService::LYRICS_TIMEOUTS)), ['required', 'integer', 'min:5', 'max:'.AdminSettingsService::LYRICS_MAX_TIMEOUT]),
            'lyrics_topic_max_chars' => ['required', 'integer', 'min:1', 'max:10000'],
            'lyrics_diacritics_languages' => ['sometimes', 'array'],
            'lyrics_diacritics_languages.*' => ['string', 'distinct', \Illuminate\Validation\Rule::in(array_diff(\App\Services\LanguageService::SUPPORTED, ['ps']))],
            'lyrics_enabled' => ['required', 'boolean'],
            'lyrics_provider' => ['required', 'in:gemini'],
            'lyrics_model' => ['required', 'string', 'max:100', 'regex:/\Agemini-[a-zA-Z0-9._-]{1,90}\z/'],
            'lyrics_rate_limit_per_hour' => ['required', 'integer', 'min:1', 'max:1000'],
            'lyrics_provider_overrides' => ['sometimes', 'array:'.implode(',', \App\Services\LanguageService::SUPPORTED)],
            'lyrics_provider_overrides.*' => ['nullable', 'in:gemini'],
        ]);
        app(\App\Services\LyricsWriterSettings::class)->verifyModel($validated['lyrics_model']);
        $validated['lyrics_diacritics_languages'] = array_values($validated['lyrics_diacritics_languages'] ?? []);
        $validated['lyrics_provider_overrides'] = array_filter($validated['lyrics_provider_overrides'] ?? [], fn ($provider) => $provider === 'gemini');
        \Illuminate\Support\Facades\DB::transaction(function () use ($validated, $request) {
            $before = [];
            foreach ($validated as $inputKey => $value) {
                $key = $inputKey === 'lyrics_model' ? \App\Services\LyricsWriterSettings::MODEL_KEY : $inputKey;
                $before[$inputKey] = $this->settings->get($key);
                \App\Models\AdminSetting::firstOrCreate(['key' => $key], [
                    'value' => '', 'cast' => is_array($value) ? 'json' : ($key === 'lyrics_enabled' ? 'bool' : (in_array($key, ['lyrics_rate_limit_per_hour', 'lyrics_topic_max_chars', 'lyrics_timeout_30', 'lyrics_timeout_60', 'lyrics_timeout_180'], true) ? 'int' : 'string')),
                    'group' => 'ai', 'label' => str_replace('_', ' ', ucfirst($key)), 'is_public' => false,
                ]);
                $this->settings->set($key, $value, $request->user()->id);
            }
            \App\Models\AuditLog::create([
                'actor_id' => $request->user()->id, 'actor_type' => 'admin', 'action' => 'lyrics.settings.updated',
                'target_type' => 'lyrics_settings', 'before' => $before, 'after' => $validated, 'created_at' => now(),
            ]);
        });
        foreach (array_keys($validated) as $key) {
            $this->settings->flush($key === 'lyrics_model' ? \App\Services\LyricsWriterSettings::MODEL_KEY : $key);
        }
        return redirect()->route('admin.ai.index')->with('success', 'Lyrics settings updated.');
    }
}
