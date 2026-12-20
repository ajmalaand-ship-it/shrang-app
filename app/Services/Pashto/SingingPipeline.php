<?php

namespace App\Services\Pashto;

use App\Services\AdminSettingsService;
use App\Services\PromptService;
use Illuminate\Support\Facades\Schema;

final class SingingPipeline
{
    public const MODEL = 'lyria-3.5';

    public function __construct(
        private readonly Harakat $harakat,
        private readonly WordDictionary $dictionary,
        private readonly AdminSettingsService $settings,
        private readonly PromptService $prompts,
    ) {}

    public static function applies(string $language, int $seconds, bool $admin = false): bool
    {
        if (! in_array($language, ['ps', 'fa_af'], true)) {
            return false;
        }

        $settings = app(AdminSettingsService::class)->pashtoPronunciation($language);

        return ($settings['lengths'][$seconds] ?? false)
            && ($language === 'ps' || (($admin || $settings['audience'] === 'all') && Schema::hasTable('dari_words')));
    }

    public function prepare(string $original, int $seconds, string $style, ?string $voice, array $context, bool $preview = false, string $language = 'ps', bool $ghazal = false, ?int $socialGuide = null, string $creativeDirection = '', ?PronunciationTrace $offline = null, ?string $styleKey = null, ?array $tappa = null): array
    {
        $dari = $language === 'fa_af';
        if (! $dari && SongShape::isTappa($styleKey)) {
            $tappa ??= SongShape::tappaInput($original, $styleKey, $seconds, $this->settings->tappaSettings());
        }
        $dictionary = $dari ? new WordDictionary($language) : $this->dictionary;
        $controls = $this->settings->pashtoControls($language);
        $safety = PronunciationRules::switches($controls, $language);
        $extra = PronunciationRules::extra($controls, $language);
        $clean = $dari ? ($safety['tatweel'] ? Clean::withoutTatweel($original) : $original) : Clean::apply($tappa['input'] ?? $original, $safety);
        $offline?->record('Clean', $original, $clean);
        $spoken = $language === 'ps' && (in_array($seconds, [60, 180], true) || ($seconds === 30 && $socialGuide !== null));
        if ($spoken) {
            $controls['rules'] += array_diff_key($extra, ['base' => true]);
        }
        $entries = $dictionary->lookup($clean);
        foreach ($entries as &$entry) {
            if ($entry['source'] === 'learned') {
                $entry['marked'] = Harakat::withoutDisallowedMarks($entry['marked'], $controls['rules'], $safety, $offline);
            }
        }
        unset($entry);
        $deadline = hrtime(true) + Harakat::BUDGET_NS;
        $providers = $offline ? [] : $this->settings->harakatProviders($language);
        $marking = $this->harakat->apply($clean, $context, $entries, $preview, $controls['rules'], $controls['sound_rows'] ?? $controls['sounds'], $language, $providers, ($extra['base']['enabled'] ?? false) ? $extra['base']['text'] : '', $safety, $offline);
        $harakat = $marking['text'];
        $withDictionary = $dictionary->apply($harakat, $entries, $clean);
        $offline?->record('Dictionary', $harakat, $withDictionary);
        if ($dari && $safety['silent']) {
            $before = $withDictionary;
            $withDictionary = KabuliDari::markSilentHeh($withDictionary, $clean);
            $offline?->record('silent', $before, $withDictionary);
        }
        $swapCount = 0;
        // Keep the dictionary snapshot in the original spelling. Process
        // final ه before sound swaps so a final ح is never mistaken for silent ه.
        $final = new FinalReadings;
        $protected = $final->protect($withDictionary, $clean, $dictionary, $entries, pashto: ! $dari, trace: $offline);
        $letterText = $protected;
        if (! $dari) {
            $letterText = SingingLetters::spoken($safety['tatweel'] ? Clean::withoutTatweel($protected) : $protected, $entries, $controls['spoken_heh'], $controls, $offline, $swapCount, $spoken);
            $swapCount += max(0, substr_count($protected, 'ع') - substr_count($letterText, 'ع'));
            $letterText = $final->restore($letterText);
            if ($spoken && ! $marking['rules_sent']) {
                $marking['local_rules'] = array_diff_key($extra, ['base' => true]);
            }
        }
        $lyrics = $letterText;
        if (! $dari) {
            if ($styleKey !== null) {
                $social = SongShape::pashto($original, $letterText, $styleKey, $seconds, $socialGuide ?? 0, $this->settings->ghazalLimits(), $tappa);
                $lyrics = $social['lyrics'];
            } elseif (($socialGuide !== null || $ghazal) && in_array($seconds, [30, 60], true)) {
                $social = SongShape::social($original, $letterText, $language, $seconds, $socialGuide ?? $this->settings->lyricWordLimits()[$seconds], $ghazal);
                $lyrics = $social['lyrics'];
            } else {
                $lyrics = $ghazal
                    ? SongShape::ghazal($letterText, source: $original, limits: $this->settings->ghazalLimits())
                    : SongShape::apply($letterText, $seconds);
            }
        }
        if ($dari) {
            if ($safety['silent']) {
                $lyrics = KabuliDari::markSilentHeh($lyrics, $clean);
            }
            $before = $lyrics;
            if ($safety['prefix']) {
                $lyrics = KabuliDari::verbPrefixes($lyrics);
            }
            $offline?->record('prefix', $before, $lyrics);
            $beforeFill = $lyrics;
            $attempts = [];
            $used = array_filter(array_column($marking['chunks'], 'provider'));
            $initial = collect($marking['chunks'])->pluck('attempts')->collapse();
            // A backup that already took over should also finish the song.
            // Do not replay the whole input if both providers failed.
            if ($used || $initial->isEmpty()) {
                if ($used && ! in_array($providers['main'] ?? null, $used, true)) {
                    unset($providers['main']);
                }
                $lyrics = $this->harakat->fillDari($lyrics, $providers, $context, $deadline, $attempts, ($extra['fill']['enabled'] ?? false) ? $extra['fill']['text'] : '', $safety['prefix']);
            }
            $marking['top_up'] = $attempts;
            $marking['missing_count'] = count(KabuliDari::missingWords($lyrics));
            $marking['applied'] = $harakat !== $clean || $lyrics !== $beforeFill;
            $marking['fallback'] = $marking['missing_count'] > 0 || collect($marking['chunks'])->contains(fn ($chunk) => $chunk['provider'] === null && $chunk['attempts'] !== []);
            $marking['fallback_provider'] = $initial->concat($attempts)
                ->contains(fn ($attempt) => $attempt['role'] === 'backup' && $attempt['code'] === null);
            $lyrics = $final->restore(DariSungSpelling::render($lyrics, $controls, $offline, $swapCount));
        }
        $ai = $marking['ai_harakat'];
        unset($marking['text'], $marking['ai_harakat']);

        return [
            'original' => $original, 'lyrics' => $lyrics,
            ...(isset($social) ? ['social_sections' => $social['sections']] : []),
            'prompt' => $dari ? $this->prompts->buildSongPrompt([
                'language' => $language, 'lyrics' => $lyrics, 'style' => $style, 'voice' => $voice,
                'generation_mode' => match ($seconds) {
                    30 => 'dev_clip_30', 60 => 'dev_pro_60', 180 => 'dev_pro_180', default => null,
                },
                'dari_pronunciation' => true,
            ]) : Prompt::build($lyrics, $seconds, $style, $voice, $this->prompts->songIntro($seconds, $ghazal, $styleKey ?? ''), $creativeDirection, $ghazal, $styleKey, SongShape::authored($original)),
            'marking' => $marking, 'letters_swapped' => $swapCount, 'dictionary_words' => array_values($entries),
            'ai_harakat' => $ai, 'after_harakat' => $harakat, 'after_dictionary' => $withDictionary,
        ];
    }
}
