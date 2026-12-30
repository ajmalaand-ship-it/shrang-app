<?php

namespace App\Services\AI;

use App\Services\AdminSettingsService;
use App\Services\Pashto\Harakat;
use App\Services\Pashto\Prompt;
use App\Services\Pashto\SingingPipeline;
use App\Services\Pashto\SongShape;
use App\Services\PromptService;
use Illuminate\Validation\ValidationException;

final class LabText
{
    public function __construct(private AdminSettingsService $settings, private PromptService $prompts) {}

    public function prepare(array $data, string $admin): array
    {
        $language = $data['language'];
        $style = $data['style'] ?? '';
        $voice = $data['voice'];
        $original = $data['poem'];
        $seconds = min(180, $data['seconds']);
        $context = ['user_id' => $admin, 'lab' => true];
        $source = SongShape::withoutHeading($original);
        $ghazal = SongShape::ghazalStyle($language, $style, $seconds, $source);
        if (SongShape::isChaharpareh($style, $language)) {
            $source = SongShape::chaharparehInput($source, $seconds, $this->settings->chaharparehLimits())['lyrics'];
        }
        $ps = $language === 'ps';
        $guide = $this->settings->lyricWordLimits()[$seconds];
        $tappa = null;
        if ($ps) {
            $style = SongShape::pashtoStyle($style, $source, $seconds);
            $description = $style === 'recitation' ? PromptService::poemReadingStyle('ps', $voice, $seconds)
                : $this->prompts->getStylesForLanguage('ps')[$style];
            if (SongShape::isTappa($style)) {
                $tappa = SongShape::tappaInput($source, $style, $seconds, $this->settings->tappaSettings());
            }
        }
        $plain = $tappa['input'] ?? $source;
        $marked = $plain;
        $marking = [];
        if ($data['system']) {
            $result = app(SingingPipeline::class)->prepare($source, $seconds, $description ?? '', $voice, $context,
                language: $language, ghazal: $ghazal !== null, socialGuide: $guide,
                styleKey: $ps ? $style : null, tappa: $tappa, mark: $data['marks'], compare: true);
            $marked = $result['sung_lines'];
            $marking = $result['marking'];
        } elseif ($data['marks']) {
            $iran = $language === 'fa_ir';
            $marking = $iran ? app(Harakat::class)->tehran($plain, $context)
                : app(Harakat::class)->apply($plain, $context, rules: [], sounds: [], language: $language,
                    providers: $this->settings->harakatProviders($language, true),
                    safety: ['silent' => false, 'zwarakai-form' => false]);
            $marked = $marking['text'];
        }
        foreach ($marking['chunks'] ?? [] as $chunk) {
            if (!$chunk['provider'] && $chunk['attempts']) {
                throw ValidationException::withMessages(['marks' => __('music_lab.voice_marks')]);
            }
        }
        $literal = !$data['marks'] && !$data['system'];
        if ($ps) {
            $words = $literal ? $original : ($result['lyrics'] ?? SongShape::pashto($source, $marked, $style, $seconds,
                $guide, $this->settings->ghazalLimits(), $tappa)['lyrics']);
            $prompt = Prompt::build($words, $seconds, $description, $voice, $this->prompts->songIntro($seconds, $ghazal !== null, $style),
                '', $ghazal !== null, $style, SongShape::authored($source));
        } else {
            $words = $literal ? $original : SongShape::arrange($source, $marked, $language, $style, $seconds, $ghazal, $this->settings)[0];
            $prompt = $this->prompts->buildSongPrompt([
                'language' => $language, 'style' => $ghazal ?? $style, 'voice' => $voice, 'lyrics' => $words,
                'generation_mode' => LyriaModeResolver::SONG_LENGTH_MODES[$seconds],
                'ghazal' => $ghazal !== null && $seconds === 180, 'dari_pronunciation' => $data['system'],
            ]);
        }
        [$music, $suffix] = explode("Lyrics:\n", $prompt, 2);
        if (!$ps && str_contains($suffix, "\nSing the lyrics exactly")) {
            $music .= substr($suffix, strrpos($suffix, "\nSing the lyrics exactly"));
        }
        $music = trim($music);
        if ($data['seconds'] === 240) {
            $music = str_ireplace(['180 seconds', '3 minutes', 'three minutes', 'three-minute'], ['240 seconds', '4 minutes', 'four minutes', 'four-minute'], $music);
            $music .= ' Target duration: 240 seconds.';
        }
        if ($data['seconds'] === 300) {
            $music = str_ireplace(['180 seconds', '3 minutes', 'three minutes', 'three-minute'], ['300 seconds', '5 minutes', 'five minutes', 'five-minute'], $music);
        }
        $fourWords = $words;
        if (isset($result['alternate_lyrics'])) {
            $fourWords = $ps ? $result['alternate_lyrics']
                : SongShape::arrange($source, $result['alternate_lines'], $language, $style, $seconds, $ghazal, $this->settings)[0];
        }
        return compact('words', 'music', 'fourWords') + self::changes($original, $literal ? $original : $plain, $literal ? $original : $marked, $words);
    }

    private static function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', $text)),
            fn ($line) => $line !== '' && !preg_match('/^\[.*\]$/u', $line)));
    }

    private static function changes(string $original, string $input, string $marked, string $words): array
    {
        $rendered = self::lines($marked);
        $counts = array_count_values(self::lines($words));
        $left = $repeated = $mapping = [];
        foreach (self::lines($input) as $index => $line) {
            $mapping[$line][] = $rendered[$index] ?? $line;
        }
        foreach (self::lines($original) as $index => $line) {
            if (empty($mapping[$line])) {
                $left[] = $index + 1;
                continue;
            }
            $key = array_shift($mapping[$line]);
            $count = $counts[$key] ?? 0;
            if (!$count) {
                $left[] = $index + 1;
            } elseif ($count > 1 && !$mapping[$line]) {
                $repeated[] = ($index + 1).' × '.$count;
            }
            $counts[$key] = $count - 1;
        }
        return compact('left', 'repeated');
    }
}
