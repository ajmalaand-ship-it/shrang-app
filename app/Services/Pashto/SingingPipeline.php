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
            && ($language === 'ps' || ($admin && Schema::hasTable('dari_words')));
    }

    public function prepare(string $original, int $seconds, string $style, ?string $voice, array $context, bool $preview = false, string $language = 'ps', bool $ghazal = false, ?int $socialGuide = null, string $creativeDirection = ''): array
    {
        $dari = $language === 'fa_af';
        $dictionary = $dari ? new WordDictionary($language) : $this->dictionary;
        $clean = $dari ? Clean::withoutTatweel($original) : Clean::apply($original);
        $controls = $this->settings->pashtoControls($language);
        $spoken = $language === 'ps' && (in_array($seconds, [60, 180], true) || ($seconds === 30 && $socialGuide !== null));
        if ($spoken) {
            $controls['rules'] += PronunciationRules::spokenRules($controls['spoken_heh']);
        }
        $entries = $dictionary->lookup($clean);
        foreach ($entries as &$entry) {
            if ($entry['source'] === 'learned') {
                $entry['marked'] = Harakat::withoutDisallowedMarks($entry['marked'], $controls['rules']);
            }
        }
        unset($entry);
        $deadline = hrtime(true) + Harakat::BUDGET_NS;
        $providers = $this->settings->harakatProviders($language);
        $marking = $this->harakat->apply($clean, $context, $entries, $preview, $controls['rules'], $controls['sounds'], $language, $providers);
        $harakat = $marking['text'];
        $withDictionary = $dictionary->apply($harakat, $entries, $clean);
        if ($dari) {
            $withDictionary = KabuliDari::markSilentHeh($withDictionary, $clean);
        }
        $swapCount = 0;
        // Keep the dictionary snapshot in the original spelling. Process
        // final ه before sound swaps so a final ح is never mistaken for silent ه.
        $final = new FinalReadings();
        $protected = $final->protect($withDictionary, $clean, $dictionary, $entries, pashto: ! $dari);
        $singing = $spoken ? SingingLetters::spoken($protected, $entries, $controls['spoken_heh']) : $protected;
        $letterText = $dari ? $singing : SingingLetters::apply(Clean::withoutTatweel($singing), $controls['letters'], $controls['sounds'], $swapCount);
        if (! $dari) {
            $letterText = $final->restore($letterText);
        }
        if ($spoken) {
            $swapCount += substr_count($protected, 'ع') - substr_count($singing, 'ع');
            if (! $marking['rules_sent']) {
                $marking['local_rules'] = PronunciationRules::spokenRules($controls['spoken_heh']);
            }
        }
        $lyrics = $letterText;
        if (! $dari) {
            if (($socialGuide !== null || $ghazal) && in_array($seconds, [30, 60], true)) {
                $social = SongShape::social($original, $letterText, $language, $seconds, $socialGuide ?? $this->settings->lyricWordLimits()[$seconds], $ghazal);
                $lyrics = $social['lyrics'];
            } else {
                $lyrics = $ghazal
                    ? SongShape::ghazal($letterText, $language, $this->settings->lyricWordLimits()[$seconds])
                    : SongShape::apply($letterText, $seconds);
            }
        }
        if ($dari) {
            $lyrics = KabuliDari::markSilentHeh($lyrics, $clean);
            $lyrics = KabuliDari::verbPrefixes($lyrics);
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
                $lyrics = $this->harakat->fillDari($lyrics, $providers, $context, $deadline, $attempts);
            }
            $marking['top_up'] = $attempts;
            $marking['missing_count'] = count(KabuliDari::missingWords($lyrics));
            $marking['applied'] = $harakat !== $clean || $lyrics !== $beforeFill;
            $marking['fallback'] = $marking['missing_count'] > 0 || collect($marking['chunks'])->contains(fn ($chunk) => $chunk['provider'] === null && $chunk['attempts'] !== []);
            $marking['fallback_provider'] = $initial->concat($attempts)
                ->contains(fn ($attempt) => $attempt['role'] === 'backup' && $attempt['code'] === null);
            $lyrics = $final->restore(DariSungSpelling::render($lyrics));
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
            ]) : Prompt::build($lyrics, $seconds, $style, $voice, $this->prompts->songIntro($seconds, $ghazal), $creativeDirection),
            'marking' => $marking, 'letters_swapped' => $swapCount, 'dictionary_words' => array_values($entries),
            'ai_harakat' => $ai, 'after_harakat' => $harakat, 'after_dictionary' => $withDictionary,
        ];
    }
}
