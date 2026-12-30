<?php

namespace App\Services\Pashto;

use App\Services\AdminSettingsService;
use App\Services\PromptService;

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

        return ($settings['lengths'][$seconds] ?? true)
            && ($language === 'ps' || $admin || $settings['audience'] === 'all');
    }

    public function prepare(string $original, int $seconds, string $style, ?string $voice, array $context, bool $preview = false, string $language = 'ps', bool $ghazal = false, ?int $socialGuide = null, string $creativeDirection = '', ?PronunciationTrace $offline = null, ?string $styleKey = null, ?array $tappa = null, bool $enforceMinimum = false, bool $mark = true, bool $four = false, bool $compare = false): array
    {
        $dari = $language === 'fa_af';
        if (! $dari && SongShape::isTappa($styleKey)) {
            $tappa ??= SongShape::tappaInput($original, $styleKey, $seconds, $this->settings->tappaSettings());
        }
        $dictionary = $dari ? new WordDictionary($language) : $this->dictionary;
        $saved = $this->settings->pashtoControls($language);
        $controls = SingerRules::controls($saved, $language, $four);
        $policy = WordReadings::active($language,$four,(bool)($context['pashto_admin'] ?? false));
        if ($policy) $controls = WordReadings::controls($controls,$policy,$four);
        $mix = !$compare && !$offline && (!empty($context['generation_job_id']) || !empty($context['song_preview']))
            ? app(\App\Services\SongControls::class)->profile($language, $four) : null;
        if ($mix !== null) {
            $controls = SingerRules::withHelp($controls, $language, $mix);
            $mark = $mark && $mix['marks'];
        }
        $paired = $compare || ($mix === null && $four && !$dari && !empty($context['generation_job_id']));
        $other = $paired ? SingerRules::controls($saved, $language, !$four) : null;
        $otherPolicy = $paired && !$dari ? WordReadings::active($language,!$four,$compare) : null;
        if ($otherPolicy) $other = WordReadings::controls($other,$otherPolicy,!$four);
        $safety = PronunciationRules::switches($controls, $language);
        $extra = PronunciationRules::extra($controls, $language);
        $clean = $dari ? ($safety['tatweel'] ? Clean::withoutTatweel($original) : $original) : Clean::apply($tappa['input'] ?? $original, $safety);
        $spoken = $language === 'ps' && (in_array($seconds, [60, 180], true) || ($seconds === 30 && $socialGuide !== null));
        if ($spoken) {
            $controls['rules'] += array_diff_key($extra, ['base' => true]);
            if ($paired && ($otherPolicy || $policy)) {
                $other['rules'] += array_diff_key(PronunciationRules::extra($other,$language),['base'=>true]);
            } elseif ($paired) {
                $other['rules'] = $controls['rules'];
            }
        }
        $issues = [];
        if (! $dari && $controls['letters'] === 'off') {
            $issues[] = 'Pashto letter preset disabled in Admin';
        }
        foreach ($controls['sound_rows'] ?? $controls['sounds'] as $row) {
            if (!$row['enabled'] && empty($row['keep_heh']) && str_contains($clean, $row['letter'])) {
                $issues[] = 'Admin disabled letter rule: '.$row['letter'].' '.($row['position'] ?? '');
            }
        }
        $meanings = new TwoMeanings($dictionary);
        $choices = [];
        $entries = [];
        if ($mix['dictionary'] ?? true) {
            try {
                if (!$dari) {
                    $clean = $dictionary->preserveReadings($tappa['input'] ?? $original, $clean, $safety);
                }
                $entries = $dictionary->lookup($clean);
                $choices = $meanings->matching($clean);
            } catch (\Illuminate\Database\QueryException $error) {
                $entries = [];
                $issues[] = 'Dictionary and Sing it as unavailable: database error '.$error->getCode();
            }
        }
        $completeReading = $policy && $four && $styleKey === OpenMusic::QAWWALI && !empty($context['open_music']);
        if ($completeReading) {
            $typed = $clean;
            $clean = WordReadings::unmarked($typed);
        }
        $legacyEntries = $entries;
        $legacyChoices = $choices;
        if ($policy && ($mix['dictionary'] ?? true)) {
            WordReadings::inputs($clean,$policy,$four,$entries,$choices);
        }
        $offline?->record('Clean', $original, $clean);
        if ($dari) {
            $controls['dari_meanings'] = $choices;
            if ($paired) $other['dari_meanings'] = $choices;
        }
        foreach ($entries as &$entry) {
            if ($entry['source'] === 'learned') {
                $entry['marked'] = Harakat::withoutDisallowedMarks($entry['marked'], $controls['rules'], $safety, $offline);
            }
        }
        unset($entry);
        $readings = new LineReadings($tappa['input'] ?? $original, $language, $preview || $offline ? [] : $context,
            $policy ? $controls+['reading_stage'=>$completeReading ? 2 : 1] : $controls, $dictionary, $entries, $choices);
        if ($paired) {
            $alternate = new LineReadings($tappa['input'] ?? $original, $language, $preview || $offline ? [] : $context,
                $other, $dictionary, $legacyEntries, $legacyChoices);
        }
        $deadline = hrtime(true) + Harakat::BUDGET_NS;
        $providers = !$mark || $offline ? [] : $this->settings->harakatProviders($language, true);
        try {
            $pending = $readings->missing($clean);
            if ($paired && $pending !== $clean) {
                // Only skip marking when both performances have a cached reading.
                $otherMissing = preg_split('/\R/u', $alternate->missing($clean));
                $lines = preg_split('/\R/u', $pending);
                foreach ($lines as $i => $line) {
                    if ($line === '') {
                        $lines[$i] = $otherMissing[$i] ?? '';
                    }
                }
                $pending = implode("\n", $lines);
            }
            $marking = !$mark || trim($pending) === '' ? ['text'=>$clean, 'chunks'=>[], 'completeness'=>null, 'ai_harakat'=>[],
                'rules_sent'=>[], 'letter_notes_sent'=>[], 'issues'=>[]] : $this->harakat->apply($pending, $context, $policy ? $legacyEntries : $entries, $preview, $controls['rules'], $controls['sound_rows'] ?? $controls['sounds'], $language, $providers, ($extra['base']['enabled'] ?? false) ? $extra['base']['text'] : '', $safety, $offline,
                $enforceMinimum ? $controls['harakat_minimum'] : null, $choices);
        } catch (\Throwable $error) {
            $issues[] = 'Harakat failed: '.class_basename($error);
            $marking = ['text' => $clean, 'chunks' => [], 'completeness' => null, 'ai_harakat' => [],
                'rules_sent' => [], 'letter_notes_sent' => [], 'issues' => []];
            $providers = [];
        }
        $harakat = $marking['text'];
        if (isset($pending) && $pending !== $clean) {
            $parts = preg_split('/\R/u', $harakat);
            $originals = preg_split('/\R/u', $clean);
            foreach (preg_split('/\R/u', $pending) as $i => $line) {
                if ($line === '') {
                    $parts[$i] = $originals[$i];
                }
            }
            $harakat = count($parts) === count($originals) ? implode("\n", $parts) : $clean;
        }
        if (!empty($context['open_music']) && Marks::additions($clean, $harakat) === null) {
            // A marking response may add marks, never replace words.
            $harakat = $clean;
        }
        $legacyMarked = $harakat;
        if ($policy) {
            // Cache the AI decision, never the finished singer spelling.
            $harakat = $readings->finish($harakat);
        } elseif ($choices) {
            $marking['two_meanings'] = [];
            $harakat = $meanings->apply($harakat, $choices, $marking['two_meanings']);
        }
        try {
            if ($policy) {
                $reasons = $decisions = [];
                $protection = $clean;
                $withDictionary = $completeReading
                    ? WordReadings::completeReading($typed,$harakat,$entries,$choices,$reasons,$decisions,$protection)
                    : WordReadings::resolve($clean,$harakat,$entries,$choices,$reasons,$decisions);
                $marking['reading_sources'] = array_count_values($reasons);
                if ($decisions) $marking['two_meanings'] = $decisions;
            } else {
                $withDictionary = ($mix['dictionary'] ?? true) ? $dictionary->apply($harakat, $entries, $clean) : $harakat;
            }
        } catch (\Throwable $error) {
            $issues[] = 'Dictionary application failed: '.class_basename($error);
            $withDictionary = $harakat;
        }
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
        $protected = $final->protect($withDictionary, $protection ?? $clean, $dictionary, $entries, pashto: ! $dari, trace: $offline, writer: (bool)$policy);
        $letterText = $protected;
        if (! $dari) {
            try {
                $letterText = SingingLetters::spoken($safety['tatweel'] ? Clean::withoutTatweel($protected) : $protected, $entries, $controls['spoken_heh'], $controls, $offline, $swapCount, $spoken);
            } catch (\Throwable $error) {
                $issues[] = 'Pashto letter rules failed: '.class_basename($error);
                $letterText = $mix ? $protected : SingingLetters::apply($protected, $controls['letters']);
            }
            $swapCount += max(0, substr_count($protected, 'ع') - substr_count($letterText, 'ع'));
            $letterText = $policy ? $final->restore($letterText) : $readings->finish($final->restore($letterText));
            if ($paired) {
                $otherEntries = $entries;
                if ($policy || $otherPolicy) {
                    // Share the original AI response, never the other singer's overrides.
                    $otherEntries = $legacyEntries;
                    $log = $sources = [];
                    if ($otherPolicy) {
                        WordReadings::inputs($clean,$otherPolicy,!$four,$otherEntries,$legacyChoices);
                        $otherSafety = PronunciationRules::switches($other,$language);
                        $legacyMarked = Harakat::withoutDisallowedMarks($legacyMarked,$other['rules'],$otherSafety);
                        foreach ($otherEntries as &$entry) {
                            if ($entry['source'] === 'learned') $entry['marked'] = Harakat::withoutDisallowedMarks($entry['marked'],$other['rules'],$otherSafety);
                        }
                        unset($entry);
                        $legacyMarked = WordReadings::resolve($clean,$legacyMarked,$otherEntries,$legacyChoices,$sources,$log);
                    } else {
                        $legacyMarked = $meanings->apply($legacyMarked,$legacyChoices,$log);
                        $legacyMarked = $dictionary->apply($legacyMarked,$otherEntries,$clean);
                    }
                    $final = new FinalReadings;
                    $protected = $final->protect($legacyMarked,$clean,$dictionary,$otherEntries,true,writer:(bool)$otherPolicy);
                }
                $alternateText = SingingLetters::spoken($safety['tatweel'] ? Clean::withoutTatweel($protected) : $protected,
                    $otherEntries, $other['spoken_heh'], $other, null, $alternateCount, $spoken);
                $alternateText = $otherPolicy ? $final->restore($alternateText) : $alternate->finish($final->restore($alternateText));
            }
            if ($spoken && ! $marking['rules_sent']) {
                $marking['local_rules'] = array_diff_key($extra, ['base' => true]);
            }
        }
        $lyrics = $letterText;
        if (! $dari) {
            $arrange = function (string $letterText) use ($styleKey, $original, $seconds, $socialGuide, $tappa, $ghazal, $language): array {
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
                return [$lyrics, $social ?? null];
            };
            [$lyrics, $social] = $arrange($letterText);
            if ($paired) {
                [$alternateLyrics] = $arrange($alternateText);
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
            if ($mark && ($used || $initial->isEmpty()) && trim($pending ?? $clean) !== '') {
                if ($used && ! in_array($providers['main'] ?? null, $used, true)) {
                    unset($providers['main']);
                }
                try {
                    $lyrics = $this->harakat->fillDari($lyrics, $providers, $context, $deadline, $attempts,
                        ($extra['fill']['enabled'] ?? false) ? $extra['fill']['text'] : '', $safety['prefix'], $issues);
                } catch (\Throwable $error) {
                    $issues[] = 'Dari missing-word pass failed: '.class_basename($error);
                }
            }
            $marking['top_up'] = $attempts;
            $marking['missing_count'] = count(KabuliDari::missingWords($lyrics));
            $marking['applied'] = $harakat !== $clean || $lyrics !== $beforeFill;
            $marking['fallback'] = $marking['missing_count'] > 0 || collect($marking['chunks'])->contains(fn ($chunk) => $chunk['provider'] === null && $chunk['attempts'] !== []);
            $marking['fallback_provider'] = $initial->concat($attempts)
                ->contains(fn ($attempt) => $attempt['role'] === 'backup' && $attempt['code'] === null);
            if ($paired) {
                $alternateText = $alternateLyrics = KabuliDari::finish($final->restore(DariSungSpelling::render($lyrics, $other)), $other, $entries);
            }
            try {
                $lyrics = DariSungSpelling::render($lyrics, $controls, $offline, $swapCount);
            } catch (\Throwable $error) {
                $issues[] = 'Dari letter rules failed: '.class_basename($error);
                $lyrics = $mix ? $lyrics : strtr($lyrics, DariSungSpelling::LETTERS);
            }
            $lyrics = KabuliDari::finish($readings->finish($final->restore($lyrics)), $controls, $entries);
        }
        $marking['issues'] = [...$marking['issues'], ...$issues];
        $ai = $marking['ai_harakat'];
        unset($marking['text'], $marking['ai_harakat']);

        return [
            'original' => $original, 'lyrics' => $lyrics, 'line_readings' => $readings->snapshot + ($alternate->snapshot ?? []),
            ...($paired ? ['alternate_lyrics' => $alternateLyrics, 'alternate_lines' => $alternateText] : []),
            ...(!empty($context['whole_poem']) || !empty($context['lab']) || !empty($context['classical']) || !empty($context['open_music']) ? ['sung_lines' => $dari ? $lyrics : $letterText] : []),
            ...(isset($social) ? ['social_sections' => $social['sections']] : []),
            'prompt' => $dari ? $this->prompts->buildSongPrompt([
                'language' => $language, 'lyrics' => $lyrics, 'style' => $style, 'voice' => $voice,
                'generation_mode' => match ($seconds) {
                    30 => 'dev_clip_30', 60 => 'dev_pro_60', 180 => 'dev_pro_180', default => null,
                },
                'dari_pronunciation' => true,
            ]) : Prompt::build($lyrics, $seconds, $style, $voice, $this->prompts->songIntro($seconds, $ghazal, $styleKey ?? ''), $creativeDirection, $ghazal, $styleKey, SongShape::authored($original)),
            'marking' => $marking, 'letters_swapped' => $swapCount, 'dictionary_words' => array_values(array_column($entries, null, 'word')),
            'ai_harakat' => $ai, 'after_harakat' => $harakat, 'after_dictionary' => $withDictionary,
        ];
    }
}
