<?php

namespace App\Services\Pashto;

use App\Services\AdminSettingsService;
use App\Services\LyricsLanguageDetector;

/** One decision per song attempt, before style selection and model routing. */
final class SongPronunciation
{
    private array $issues = [];
    private bool $lowHarakat = false;
    private bool $ready = false;
    private ?string $conversion = null;
    private readonly string $sourceHash;
    public readonly string $language;
    public readonly ?string $detected;
    public readonly string $source;
    public readonly bool $enabled;
    public readonly bool $skipPashto;

    public function __construct(string $original, string $selected, int $seconds, private readonly bool $admin, array $context, array $metadata = [], bool $plain = false, bool $convert = true)
    {
        $detector = app(LyricsLanguageDetector::class);
        $detected = $detector->language($original, $selected);
        $source = SongShape::withoutHeading($original);
        $literal = $plain || $admin && ($metadata['owner_pronounce'] ?? true) === false;
        $language = $literal || isset($metadata['poem_language']) ? $selected : $detector->route($selected, $detected);
        $this->language = $language;
        $this->detected = $detected;
        $eligible = in_array($language, ['ps', 'fa_af'], true);
        $enabled = !$literal && $eligible && SingingPipeline::applies($language, $seconds, $admin);
        if ($eligible && ! $enabled) {
            $settings = app(AdminSettingsService::class)->pashtoPronunciation($language);
            $this->issues[] = empty($settings['lengths'][$seconds])
                ? "Admin disabled preparation for $seconds seconds" : 'Admin limited Dari preparation to admins';
        }
        $body = preg_replace('/\[[^\]]*\]/u', '', $source);
        $latin = preg_match('/\p{Latin}/u', $body) && ! preg_match('/(?=\p{L})\p{Arabic}/u', $body);
        $this->sourceHash = hash('sha256', $selected.':'.$seconds.':'.$original);
        $saved = $metadata['pronunciation'] ?? [];
        if (($saved['source_hash'] ?? null) !== $this->sourceHash) {
            $saved = [];
        }
        if ($convert && $enabled && $latin && ($detected === null || $detected === 'latin')) {
            if (isset($saved['conversion'])) {
                $this->issues = $saved['issues'] ?? [];
                $this->conversion = $saved['conversion'];
            } elseif (! isset($metadata['song_content_retry'])) {
                try {
                    $this->conversion = app(Harakat::class)->transliterate($source, $language,
                        app(AdminSettingsService::class)->harakatProviders($language, true), $context, $this->issues);
                } catch (\Throwable $error) {
                    $this->failure('Latin conversion failed, original retained', $error);
                }
            }
            $source = $this->conversion ?? $source;
        }
        $this->source = $source;
        $wrongScript = $eligible && ! preg_match('/(?=\p{L})\p{Arabic}/u', $this->conversion ?? $body);
        $this->skipPashto = $language === 'ps' && ($wrongScript || (!isset($metadata['poem_language']) && $detected !== null && $detected !== 'ps' && ! $this->conversion));
        if ($wrongScript || $this->skipPashto) {
            $this->issues[] = 'No applicable pronunciation: '.($detected ?? 'no Arabic-script words');
            $enabled = false;
        }
        $this->enabled = $enabled;
        $this->ready = ! $enabled;
    }

    public function converted(): ?string
    {
        return $this->conversion;
    }

    /** The song and its reel must keep the author's spelling, even after line fitting. */
    public function captions(string $original, string $selection): string
    {
        if (! $this->conversion) {
            return $selection;
        }
        $sung = preg_split('/\R/u', $this->conversion);
        $display = preg_split('/\R/u', SongShape::withoutHeading($original));
        $lines = preg_split('/\R/u', $selection);
        $start = 0;
        foreach ($lines as &$line) {
            if (trim($line) === '') {
                continue;
            }
            while (isset($sung[$start]) && trim($sung[$start]) !== trim($line)) {
                $start++;
            }
            if (! isset($display[$start])) {
                return $original;
            }
            $line = $display[$start++];
        }

        return implode("\n", $lines);
    }

    public function prepare(...$arguments): array
    {
        if (! $this->enabled || ($arguments['language'] ?? 'ps') !== $this->language) {
            throw new \LogicException('Pronunciation language does not match the song.');
        }
        $prepared = app(SingingPipeline::class)->prepare(...$arguments, enforceMinimum: true);
        $this->lowHarakat = $prepared['marking']['low_harakat'] ?? false;
        $marking = $prepared['marking'];
        array_push($this->issues, ...$marking['issues']);
        foreach ($marking['chunks'] as $i => $chunk) {
            $this->attempts('Chunk '.($i + 1), $chunk['attempts']);
            if ($chunk['provider'] && ($chunk['completeness'] ?? 100) < 100) {
                $this->issues[] = 'Chunk '.($i + 1).': '.$chunk['provider'].' marked '.$chunk['completeness'].'% of eligible letters';
            }
        }
        $this->attempts('Dari missing-word pass', $marking['top_up'] ?? []);
        if ($marking['missing_count'] ?? 0) {
            $this->issues[] = $marking['missing_count'].' Dari words still missing vowel marks';
        }
        $this->ready = true;

        return $prepared;
    }

    private function attempts(string $stage, array $attempts): void
    {
        foreach ($attempts as $attempt) {
            if ($attempt['code'] !== null) {
                $this->issues[] = $stage.': '.$attempt['provider'].' '.str_replace('_', ' ', $attempt['code']);
            }
        }
    }

    public function reuse(array $metadata): void
    {
        $key = $this->language === 'ps' ? 'pashto_singing' : 'dari_pronunciation';
        if ($this->enabled && empty($metadata[$key]['lyrics']) && empty($metadata['song_content_retry']['lyrics'])) {
            throw new \LogicException('No prepared song to reuse.');
        }
        $this->lowHarakat = ! empty($metadata['pronunciation']['low_harakat']);
        $this->issues = array_merge($this->issues, $metadata['pronunciation']['issues'] ?? []);
        $this->ready = true;
    }

    /** Explicit rollback suppresses AI. Keep saved readings, including final Admin overrides. */
    public function localReadings(string $lyrics, int &$hits = 0, bool $four = false, bool $completeReading = false): string
    {
        $dari = $this->language === 'fa_af';
        $mix = app(\App\Services\SongControls::class)->profile($this->language,$four);
        $dictionary = new WordDictionary($this->language);
        try {
            $entries = ($mix['dictionary'] ?? true) ? $dictionary->lookup($lyrics) : [];
        } catch (\Throwable $error) {
            $this->failure('Local dictionary unavailable', $error);
            $entries = [];
        }
        // On explicit rollback keep the approved local sound rules and only final Admin overrides.
        $hits = count($entries);
        $policy = WordReadings::active($this->language,$four,$this->admin);
        if ($policy && ($mix['dictionary'] ?? true)) {
            $choices = (new TwoMeanings($dictionary))->matching($lyrics);
            WordReadings::inputs($lyrics,$policy,$four,$entries,$choices);
            $reasons = $log = [];
            $protection = $lyrics;
            $resolved = $completeReading && $four
                ? WordReadings::completeReading($lyrics,WordReadings::unmarked($lyrics),$entries,$choices,$reasons,$log,$protection)
                : WordReadings::resolve($lyrics,$lyrics,$entries,$choices,$reasons,$log);
        }
        $final = new FinalReadings;
        $text = $final->protect($resolved ?? $dictionary->apply($lyrics, $entries, $lyrics), $protection ?? $lyrics, $dictionary, $entries, ! $dari, writer:(bool)$policy);
        if ($mix !== null) {
            $controls = SingerRules::controls(app(AdminSettingsService::class)->pashtoControls($this->language), $this->language, $four);
            if ($policy) $controls = WordReadings::controls($controls,$policy,$four);
            $controls = SingerRules::withHelp($controls,$this->language,$mix);
            $text = $dari ? DariSungSpelling::render($text,$controls)
                : SingingLetters::spoken($text,$entries,$controls['spoken_heh'],$controls);
        } elseif ($dari) {
            $controls = SingerRules::controls(app(AdminSettingsService::class)->pashtoControls('fa_af'), 'fa_af', $four);
            $text = DariSungSpelling::render($text, $controls);
        }

        $text = $final->restore($text);

        return $dari ? KabuliDari::finish($text, $controls, $entries) : $text;
    }

    public function localDari(string $lyrics, \Throwable $error, bool $four = false): string
    {
        $this->failure('Dari local spelling fallback', $error);
        $mix = app(\App\Services\SongControls::class)->profile('fa_af', $four);
        $text = ($mix['endings'] ?? true) ? KabuliDari::markSilentHeh($lyrics, $lyrics) : $lyrics;
        $local = $mix ? $this->localReadings($text, four: $four) : DariSungSpelling::local($text, four: $four);
        $this->ready = true;

        return $local;
    }

    public function failure(string $stage, \Throwable $exception): void
    {
        $this->issues[] = $stage.': '.class_basename($exception);
    }

    public function report(): array
    {
        return ['source_hash' => $this->sourceHash, 'partial' => (int) (bool) $this->issues, 'issues' => array_values(array_unique($this->issues)),
            'conversion' => $this->conversion, 'low_harakat' => (int) $this->lowHarakat];
    }

    public static function requirePreparation(array $params): void
    {
        $language = $params['language'] ?? '';
        // Require the decision for every lyrics-bearing call, including new styles.
        if (empty($params['lyrics']) && ! in_array($language, ['ps', 'fa_af'], true)
            && ! preg_match('/\p{Arabic}/u', $params['prompt'] ?? '')) {
            return;
        }
        $decision = $params['pronunciation'] ?? null;
        if (! $decision instanceof self || ! $decision->ready || $decision->language !== $language) {
            throw new \LogicException('Song reached Lyria without pronunciation preparation.');
        }
    }
}
