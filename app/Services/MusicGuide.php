<?php

namespace App\Services;

use App\Models\GenerationJob;
use App\Services\Pashto\SoloVoice;
use App\Services\Pashto\SongShape;

final class MusicGuide
{
    public function __construct(private MusicLibrary $library) {}

    public static function locked(string $style): bool
    {
        return SongShape::isTappa($style) || in_array($style, ['slow_ghazal', 'fast_ghazal'], true);
    }

    public static function classical(bool $admin, string $model, string $language, string $style): bool
    {
        return $admin && $model === 'lyria-4' && $language === 'ps' && $style === 'modern_ghazal';
    }

    // Each pair accounts for four lines, counting the closing matla.
    private static function seconds(int $pairs, bool $third): int
    {
        return (int) round((4 * $pairs + (int) $third) * 10.5 + 8 * $pairs + 5);
    }

    public static function limits(): array
    {
        $limits = [];
        foreach ([30, 60, 180, 300] as $maximum) {
            $pairs = 1;
            while (self::seconds($pairs + 1, false) <= $maximum) {
                $pairs++;
            }
            $limits[$maximum] = $pairs;
        }

        return $limits;
    }

    public static function timing(int $pairs, int $maximum): array
    {
        $pairs = min($pairs, self::limits()[$maximum]);
        $third = $pairs >= 3 && self::seconds($pairs, true) <= $maximum;

        return ['third' => $third, 'seconds' => min($maximum, self::seconds($pairs, $third))];
    }

    public static function estimates(): array
    {
        $table = [];
        foreach (self::limits() as $maximum => $limit) {
            foreach (range(1, $limit) as $pairs) {
                $table[$maximum][$pairs] = self::timing($pairs, $maximum)['seconds'];
            }
        }

        return $table;
    }

    public static function plan(string $words, int $maximum): array
    {
        $pairs = intdiv(count(Reels\LyricTiming::lines($words)), 2);

        return self::timing($pairs, $maximum);
    }

    // A five-minute preview normally trims the tail before marking. Retain
    // the maqta if that would discard it, without sending the entire long text.
    public static function previewSource(string $original, string $source): string
    {
        $whole = OwnerSongs::whole($original);
        if ($whole === $original) {
            return $original;
        }
        $lines = array_column(Reels\LyricTiming::lines($source), 'text');
        $pairs = SongShape::ghazalPairs($lines, self::limits()[300]);

        return implode("\n\n", array_map(fn ($pair) => implode("\n", $pair), $pairs));
    }

    public static function classicalLyrics(string $words, string $source, int $seconds): string
    {
        $cap = self::limits()[$seconds];

        return SongShape::ghazal($words, source: $source, limits: ['slow' => $cap], singlePair: $cap === 1, answer: true, triple: self::plan($words, $seconds)['third']);
    }

    private const RECIPE = 'Traditional ghazal sung in Pashto. A short harmonium, soft tabla and rubab phrase leads into the matla. '
        .'Calm and steady, singer and music together. Give repeats new melodies. Instruments answer between couplets.';
    private const ENDING = 'Sing only written lines. End soon after the last line.';

    public static function captions(string $display, string $source, int $seconds): string
    {
        $lyrics = self::classicalLyrics($display, $source, $seconds);

        return trim(preg_replace('/^\[[^\r\n]+\]\R?/m', '', $lyrics));
    }

    // Rebuild from the unarranged marked lines, never from a possibly cut verse.
    public static function guard(array &$params, string $words, string $source, int $seconds): string
    {
        $lyrics = self::classicalLyrics($words, $source, $seconds);
        $header = explode("Lyrics:\n", $params['prompt'], 2)[0];
        $prompt = $header."Lyrics:\n".$lyrics;
        if ($params['lyrics'] !== $lyrics || $params['prompt'] !== $prompt || $params['song_retry_request']['prompt'] !== $prompt) {
            $params['lyrics'] = $lyrics;
            $params['prompt'] = $params['song_retry_request']['prompt'] = $prompt;
        }

        return $lyrics;
    }

    public static function newHeader(int $seconds, array $pick, string $voice): string
    {
        $singer = SoloVoice::classical($pick['lead'] ?? $voice, $pick['colour'] ?? 0);

        return self::RECIPE."\n".Pashto\ManualMusic::COMPOSE."\n".self::ENDING."\nAbout $seconds seconds.\n$singer\n";
    }

    public static function header(?string $mode, int $seconds, bool $classical, array $pick, string $voice): string
    {
        $lead = $pick['lead'] ?? $voice;
        if ($classical) {
            return SoloVoice::classical($lead, $pick['colour'] ?? 0).' '.self::RECIPE.' '.self::ENDING." About $seconds seconds.\n";
        }
        $music = match ($mode) {
            'style' => "Create a new song of about $seconds seconds inspired by the groove and sound of this instrumental. Use a new structure following the supplied lyric sections.",
            'direct' => 'Keep the recording intact on its exact timeline. Add only the singing, aligned to the performance.',
            default => "Sing a classical Afghan ghazal of about $seconds seconds with harmonium, tabla and rubab.",
        };
        $music .= ' Sing only the supplied words. Follow the section labels without singing them.';
        if (isset(SongVoices::PROMPTS[$lead])) {
            $music .= ' '.SongVoices::PROMPTS[$lead];
        }

        return SoloVoice::frame($music."\n", 'modern_ghazal', $lead, $pick['colour'] ?? 0, false);
    }

    public function prepare(GenerationJob $job, string $style, int $seconds, bool $classical, array $params, bool $open = false): array
    {
        $meta = $job->request_metadata ?? [];
        $prior = $meta['music_library'] ?? null;
        $mangay = $style === Pashto\OpenMusic::MANGAY;
        $qawwali = $style === Pashto\OpenMusic::QAWWALI;
        if ($mangay || $qawwali) {
            unset($params['music_reference']);
            if (isset($prior['reason'])) $prior = null;
        }
        try {
            $choice = match (true) {
                isset($prior['reason']) => $prior,
                self::locked($style) => ['reason' => 'locked'],
                $qawwali => $this->library->choose($style, $job->user->isAdmin(), $prior, $open, $seconds, $meta['guide_refused'] ?? []),
                $mangay => $this->library->choose($style, $job->user->isAdmin(), $prior, $open, $seconds, $meta['mangay_refused'] ?? []),
                default => $this->library->choose($style, $job->user->isAdmin(), $prior, $open),
            };
            if (isset($choice['id']) && ! isset($choice['reason'])) {
                if ($qawwali) $choice['whole_guide'] = true;
                $params['music_reference'] = $this->library->excerpt($choice, $seconds);
            }
        } catch (\Throwable) {
            $choice = ['reason' => 'other'];
        }
        if ($classical || $open || isset($params['music_reference'])) {
            $choice['custom_music'] = true;
        }
        $job->update(['request_metadata' => [...$meta, 'music_library' => $choice]]);
        if (! isset($params['music_reference'])) {
            return $params;
        }
        if ($classical || $open) {
            return $params;
        }
        $mode = $choice['mode'];
        $lyrics = $params['lyrics'];
        $lyrics = preg_replace('/^\[Instrumental - harmonium and tabla solo, /m', '[Instrumental - ', $lyrics);
        $header = self::header($mode, $seconds, $classical, $meta['performance'] ?? [], $params['voice'] ?? '');
        $params['prompt'] = $header."Lyrics:\n".$lyrics;
        $params['lyrics'] = $lyrics;

        return $params;
    }
}
