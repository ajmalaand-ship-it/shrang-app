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

    public static function applies(string $language, int $seconds): bool
    {
        return $language === 'ps' && (app(AdminSettingsService::class)->pashtoPronunciation()['lengths'][$seconds] ?? false);
    }

    public function prepare(string $original, int $seconds, string $style, ?string $voice, array $context, bool $preview = false): array
    {
        $clean = Clean::apply($original);
        $controls = $this->settings->pashtoControls();
        $entries = $this->dictionary->lookup($clean);
        foreach ($entries as &$entry) {
            if ($entry['source'] === 'learned') {
                $entry['marked'] = Harakat::withoutDisallowedMarks($entry['marked'], $controls['rules']);
            }
        }
        unset($entry);
        $marking = $this->harakat->apply($clean, $context, $entries, $preview, $controls['rules'], $controls['sounds']);
        $harakat = $marking['text'];
        $withDictionary = $this->dictionary->apply($harakat, $entries);
        $letterText = SingingLetters::apply($withDictionary, $controls['letters'], $controls['sounds'], $swapCount);
        $hasOverrides = (bool) array_filter(array_column($entries, 'sing_as'));
        if ($hasOverrides) {
            // Track source tokens by position so letters changed by a sound swap still match their own override.
            $sourceWords = WordDictionary::words($withDictionary);
            $position = 0;
            $letterText = Marks::normaliseZwarakai(Clean::withoutTatweel($letterText));
            $lyrics = SongShape::apply(preg_replace_callback(WordDictionary::WORD, function (array $match) use ($entries, $sourceWords, &$position): string {
                $source = $sourceWords[$position++] ?? '';

                return $entries[WordDictionary::key($source)]['sing_as'] ?? $match[0];
            }, $letterText), $seconds);
        } else {
            $lyrics = Marks::normaliseZwarakai(Clean::withoutTatweel(SongShape::apply($letterText, $seconds)));
        }
        unset($marking['text']);

        return [
            'original' => $original, 'lyrics' => $lyrics,
            'prompt' => Prompt::build($lyrics, $seconds, $style, $voice, $this->prompts->songIntro($seconds)),
            'marking' => $marking, 'letters_swapped' => $swapCount, 'dictionary_words' => array_values($entries),
            'after_harakat' => $harakat, 'after_dictionary' => $withDictionary,
        ];
    }
}
