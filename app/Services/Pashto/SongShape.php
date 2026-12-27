<?php

namespace App\Services\Pashto;

use App\Services\AdminSettingsService;
use App\Services\SongContentRetry;

final class SongShape
{
    private const SECTION = '/^\h*(\[(?:Closing|Intro - short vocal alaap "aaa", about 3 seconds|Outro - gentle fade, at most 5 seconds|Instrumental - harmonium and tabla solo, about [48] seconds|Intro|Verse|Chorus|Refrain|Hook|Pre-Chorus|Bridge|Instrumental(?: break| – harmonium and tabla solo, about 8 seconds)?|Outro)(?:\h+\d+)?\])\h*\r?$/imu';

    private const GHAZAL_STYLES = [
        'ps' => 'slow_ghazal', 'fa_af' => 'dari_ghazal', 'fa' => 'dari_ghazal',
        'fa_ir' => 'persian_ghazal', 'ur' => 'ghazal',
    ];

    /** Remove a standalone heading only from the singing copy. Preserve authored section tags. */
    public static function withoutHeading(string $text): string
    {
        if (! preg_match('/\A\s*([^\r\n]+)\R(.*)\z/us', $text, $top)) {
            return $text;
        }
        $heading = trim($top[1]);
        if ($heading === '' || str_starts_with($heading, '[') || count(preg_split('/\s+/u', $heading)) > 3) {
            return $text;
        }
        [$body] = self::socialLines($top[2]);
        if (count($body) < 2) {
            return $text;
        }
        $name = preg_replace('/[\p{M}\p{P}ـ]/u', '', $heading);
        $known = in_array(mb_strtolower($name), ['ټپې', 'ټپه', 'غزل', 'نظم', 'تپې', 'ټپي', 'tappa', 'ghazal', 'nazm'], true);
        $isolated = preg_match('/^\h*(?:\R|\[)/u', $top[2]);
        // With no separator, preserve the first pair and require a visibly shorter title
        // or a short-long pair immediately below it.
        $letters = static fn (string $line): int => preg_match_all('/\p{L}/u', $line);
        $first = self::tappaMeter($body[0]);
        $pairedBody = count($body) % 2 === 0
            && ! (self::tappaMeter($heading) === 1 && $first === 2)
            && (($first === 1 && self::tappaMeter($body[1]) === 2 && self::tappaMeter($heading) !== 1)
                || 2 * $letters($heading) <= min($letters($body[0]), $letters($body[1])));
        if (! $known && ! $isolated && ! $pairedBody) {
            return $text;
        }

        return preg_replace('/\A(?:\h*\R)*/u', '', $top[2]);
    }

    /** Detect on the authored poem, before pronunciation changes its spelling. */
    public static function ghazalStyle(string $language, string $style, int $seconds, string $poem): ?string
    {
        if ($language === 'ps' && $style === '' && $seconds === 60 && count(self::socialLines($poem)[0]) > 6) {
            return null;
        }
        $choice = self::GHAZAL_STYLES[$language] ?? null;
        if ($language === 'ps' && in_array($style, ['', 'modern_ghazal'], true)) {
            $choice = 'modern_ghazal';
        }
        if ($choice && $language !== 'fa_ir' && $style === 'fast_ghazal' && $seconds === 180) {
            $choice = $style;
        }
        if (! $choice || ! in_array($seconds, [30, 60, 180], true) || ($style !== '' && $style !== $choice)) {
            return null;
        }

        $lines = self::poemLines($poem);
        if ($style === $choice) {
            return count($lines) >= 2 ? $choice : null;
        }
        if (count($lines) < 4 || count($lines) % 2 !== 0) {
            return null;
        }

        // Matching the final whole word also covers a multi-word radif.
        foreach ($lines as $i => $line) {
            if ($i > 0 && $i % 2 === 0) {
                continue;
            }
            $plain = strtr(mb_strtolower($line), ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک']);
            $plain = preg_replace('/[\p{M}\p{Cf}ـ]/u', '', $plain);
            if (! preg_match('/([\p{L}\p{N}]+)[^\p{L}\p{N}]*$/u', $plain, $match)) {
                return null;
            }
            $radif ??= $match[1];
            if ($match[1] !== $radif) {
                return null;
            }
        }

        return $choice;
    }

    public static function authored(string $source): bool
    {
        return (bool) preg_match('/^\h*\[[^\]\r\n]+\]\h*\r?$/mu', $source);
    }

    public static function pashtoStyle(string $key, string $source, int $seconds): string
    {
        if ($key !== '') {
            return $key;
        }
        // A six-line pop arrangement must not displace a longer eligible auto selection.
        if ($seconds === 60 && count(self::socialLines($source)[0]) > 6) {
            return 'rubab_tabla';
        }
        if (self::ghazalStyle('ps', '', $seconds, $source)) {
            return 'modern_ghazal';
        }
        [, , $stanzas] = self::socialLines($source);
        $sizes = array_unique(array_map('count', $stanzas));
        if (count($sizes) === 1 && reset($sizes) === 2) {
            return ! self::authored($source) && self::tappaPairs($source) ? 'modern_tappa' : 'modern_emotional';
        }
        $plain = preg_replace('/[\p{M}ـ]/u', '', $source);
        foreach (['patriotic' => 'وطن|هېواد|هیواد|افغانستان|بیرغ', 'sad_migration' => 'غم|اوښکې|بېلتون|جدایي|پردیسي|مسافر', 'romantic' => 'مینه|مينه|عشق|جانان|زړګیه'] as $style => $words) {
            if (preg_match('/(?<!\p{L})(?:'.$words.')(?!\p{L})/u', $plain)) {
                return $style;
            }
        }

        return count($sizes) === 1 && reset($sizes) === 4 ? 'modern_chaharpareh' : 'modern_emotional';
    }

    public const CHAHARPAREH = ['chaharpareh' => 'Chaharpareh', 'modern_chaharpareh' => 'Modern Chaharpareh'];
    public const CHAHARPAREH_LANGUAGES = ['ps', 'fa_af', 'fa', 'ur'];

    public static function isChaharpareh(?string $style, string $language = 'ps'): bool
    {
        return !($language === 'ps' && $style === 'modern_chaharpareh') && isset(self::CHAHARPAREH[$style]) && in_array($language, self::CHAHARPAREH_LANGUAGES, true);
    }

    /** Input has already passed withoutHeading. Never carry a partial stanza over a blank line. */
    public static function chaharparehInput(string $body, int $seconds, array $limits): array
    {
        [$lines, , $groups] = self::socialLines($body);
        $capacity = $limits['chaharpareh_'.$seconds] - (int) ($seconds === 180);
        $kept = [];
        foreach ($groups as $group) {
            foreach (array_chunk($group, 4) as $ids) {
                if (count($ids) === 4 && count($kept) < $capacity) {
                    $kept[] = implode("\n", array_map(fn ($id) => $lines[$id], $ids));
                }
            }
        }

        return ['lyrics' => implode("\n\n", $kept), 'lines' => 4 * count($kept)];
    }

    public static function chaharpareh(string $marked, int $seconds, bool $instrumentals = true): array
    {
        [$lines] = self::socialLines($marked);
        if (! $lines || count($lines) % 4) {
            throw new \InvalidArgumentException('Expected complete four-line stanzas.');
        }
        $blocks = ['[Intro]'];
        foreach (array_chunk($lines, 4) as $index => $verse) {
            if ($instrumentals && $index) {
                $blocks[] = '[Instrumental]';
            }
            $blocks[] = '[Verse '.($index + 1)."]\n".implode("\n", $verse);
        }
        if ($seconds === 180) {
            $blocks[] = "[Closing]\n".implode("\n", array_slice($lines, 0, 4));
        }
        $blocks[] = '[Outro]';
        $lyrics = implode("\n\n", $blocks);

        return ['lyrics' => $lyrics, 'sections' => self::sections($lyrics)];
    }

    public const TAPPA_CALLS = ['یا قربان', 'یکه زار', 'یا قربان شمه'];

    public static function isTappa(?string $style): bool
    {
        return in_array($style, ['tappa', 'modern_tappa'], true);
    }

    /** Pashto short vowels are often unwritten. Estimate one syllable per two letters,
     * with a lower bound from words and visible vowel groups. */
    private static function tappaMeter(string $line): int
    {
        $plain = preg_replace('/[\p{M}ـ]/u', '', $line);
        $syllables = max(
            preg_match_all('/\p{L}+/u', $plain),
            preg_match_all('/[اآویيېۍئهےؤaeiou]+/iu', $plain),
            (int) ceil(preg_match_all('/\p{L}/u', $plain) / 2),
        );

        return match (true) {
            $syllables >= 6 && $syllables <= 10 => 1,
            $syllables >= 11 && $syllables <= 16 => 2,
            default => 0,
        };
    }

    /** Match adjacent short-long lines within each stanza. Resume after any orphan. */
    private static function tappaPairs(string $text): array
    {
        [$lines, , $stanzas] = self::socialLines($text);
        $pairs = [];
        foreach ($stanzas as $ids) {
            $short = null;
            foreach ($ids as $id) {
                $meter = self::tappaMeter($lines[$id]);
                if ($meter === 2 && $short !== null) {
                    $pairs[] = [$short, $lines[$id]];
                }
                $short = $meter === 1 ? $lines[$id] : null;
            }
        }

        return $pairs;
    }

    /** Keep the call in the same pronunciation pass, without editing the saved poem. */
    public static function tappaInput(string $text, string $style, int $seconds, array $settings, int $turn = 0): array
    {
        $limit = $settings[$seconds === 180 ? $style : 'tappa_'.$seconds];
        $pairs = array_slice(self::tappaPairs(self::withoutHeading($text)), 0, $limit);
        $count = count($pairs);
        $lines = array_merge(...$pairs);
        $captions = implode("\n", $lines);
        $call = $count && $seconds === 180 && $settings['tappa_call'];
        if ($call) {
            $lines[] = self::TAPPA_CALLS[$turn % count(self::TAPPA_CALLS)];
        }

        return ['input' => implode("\n", $lines), 'count' => $count, 'call' => $call, 'captions' => $captions];
    }

    private static function tappas(string $marked, array $plan, bool $instrumentals): array
    {
        [$lines] = self::socialLines($marked);
        $count = $plan['count'];
        if (! $count || count($lines) !== 2 * $count + (int) $plan['call']) {
            throw new \InvalidArgumentException('Expected complete Tappa pairs and the configured call.');
        }
        $blocks = ['[Intro]'];
        for ($i = 0; $i < $count; $i++) {
            if ($instrumentals && $i) {
                $blocks[] = '[Instrumental]';
            }
            if ($plan['call'] && $i === intdiv($count, 2)) {
                $blocks[] = "[Call]\n".$lines[2 * $count];
            }
            $blocks[] = '[Tappa '.($i + 1)."]\n".$lines[2 * $i]."\n".$lines[2 * $i + 1];
        }
        $blocks[] = '[Outro]';
        $lyrics = implode("\n\n", $blocks);

        return ['lyrics' => $lyrics, 'sections' => self::sections($lyrics)];
    }

    /** Arrange whole prepared lines. Tappa and three-minute Ghazal supply their own labels. */
    public const CHORUS = [
        'modern_emotional' => 'New Pashto music. Rubab leads the melody or answers the singer. Harmonium and tabla play together with light drums, bass and keyboard. Keep a steady, gently lively pulse. Use a close, natural voice with few ornaments. Let the tempo and mood follow the poem. The chorus is bigger and more melodic than the verses.',
        'modern_chaharpareh' => 'Soft Pashto music. Harmonium or piano supports rubab, very soft tabla and light strings. Keep a calm pulse and a soft, close voice. Let the tempo and mood follow the poem. Intimate verses, wide emotional chorus.',
        'modern_ghazal' => 'Contemporary Pashto ghazal song, about 85 BPM. Piano, acoustic guitar, soft rubab, warm bass and light drums. Emotional, ornamented vocal. A memorable chorus melody.',
    ];

    /** Index the original words, so pronunciation never changes the fit. */
    // Score possible gaps by recurring couplet endings. On a tie keep the
    // earliest pairs intact. The unpaired line travels with a full pair.
    private static function oddUnits(array $lines): array
    {
        $ends = array_map(static fn ($line) => mb_substr(mb_strtolower(
            preg_replace('/[^\p{L}\p{N}]/u', '', $line)), -3), $lines);
        $counts = array_count_values($ends);
        $score = static fn ($i) => $ends[$i] === '' ? 0 : $counts[$ends[$i]] - 1;
        $gap = count($lines) - 1;
        $best = $sum = 0;
        for ($i = $gap - 2; $i >= 0; $i -= 2) {
            $sum += $score($i + 2) - $score($i + 1);
            if ($sum > $best) {
                $gap = $i;
                $best = $sum;
            }
        }
        $ids = array_keys($lines);
        array_splice($ids, $gap, 1);
        $pairs = array_chunk($ids, 2);
        if (!$gap) array_unshift($pairs[0], 0);
        else $pairs[intdiv($gap, 2) - 1][] = $gap;
        return $pairs;
    }

    private static function units(array $stanzas, array $lines): array
    {
        $units = [];
        foreach ($stanzas as $group) {
            if (count($group) % 2 === 0) {
                array_push($units, ...array_chunk($group, 2));
            } elseif (count($stanzas) === 1 && count($group) >= 3) {
                return self::oddUnits($lines);
            } else {
                $units[] = $group;
            }
        }

        return $units;
    }

    // Finish a previously started unit rather than sending half a couplet.
    private static function fit(array $lines, array $groups, string $language, int $guide, int $reserve = 0, bool $strict = false): array
    {
        $body = [];
        $used = '';
        $pairs = [];
        foreach ($groups as $group) {
            if ($strict && count($group) === 2) $pairs[$group[0]] = true;
        }
        // Blank lines are boundaries supplied by the writer. Preserve whole
        // stanzas where possible and finish a stanza already started.
        $units = count($groups) > 1 && !$strict ? $groups : self::units($groups, $lines);
        foreach ($units as $unit) {
            $next = $used."\n".implode("\n", array_map(fn ($i) => $lines[$i], $unit));
            if ($body && $guide && SongContentRetry::words($next, $language) > $guide
                && (isset($pairs[$unit[0]]) || SongContentRetry::words($used."\n".$lines[$unit[0]], $language) > $guide - $reserve)) {
                break;
            }
            array_push($body, ...$unit);
            $used = $next;
        }

        return $body;
    }

    private static function stanzaForm(string $source, array $groups): bool
    {
        return count($groups) > 1 && max(array_map('count', $groups)) >= 3
            && preg_match('/\R\h*\R/u', trim(str_replace("\r\n", "\n", $source)));
    }

    public static function hasStanzas(string $source): bool
    {
        return self::stanzaForm($source, self::socialLines($source)[2]);
    }

    // Retain the existing time budget, spending it on original lines first.
    private static function completePrefix(array $ids, array $groups): array
    {
        $end = 0;
        foreach ($groups as $group) {
            if ($end + count($group) > count($ids)) {
                return $end ? array_slice($ids, 0, $end) : $ids;
            }
            $end += count($group);
        }

        return $ids;
    }

    private static function chorus(string $source, string $marked, int $seconds, int $guide): array
    {
        [$original, $hook, $groups] = self::socialLines($source);
        [$lines] = self::socialLines($marked);
        if (!$lines || count($original) !== count($lines)) {
            return ['lyrics'=>$marked, 'sections'=>[]];
        }
        $units = self::units($groups, $original);
        $opening = array_shift($units);
        $blocks = $sections = [];
        $add = static function ($tag, $ids) use (&$blocks, &$sections, $lines) {
            $blocks[] = "[$tag]\n".implode("\n", array_map(fn ($i) => $lines[$i], $ids));
            $sections[] = "[$tag] ".implode(', ', array_map(fn ($i) => $i + 1, $ids));
        };
        $stanzaForm = self::stanzaForm($source, $groups);
        if (!$stanzaForm) $add('Chorus', $opening);
        $sung = $opening;
        $words = static fn ($ids) => SongContentRetry::words(implode("\n", array_map(fn ($i) => $original[$i], $ids)), 'ps');
        $verses = 0;
        foreach ($units as $unit) {
            $next = [...$sung, ...$unit];
            // If a closing repeat would cost as many words, sing the fresh pair instead.
            $insteadOfRepeat = $seconds === 60 && count($next) === 6 && $words($unit) <= $words($opening);
            $overGuide = $guide && $words($next) > $guide && !$insteadOfRepeat;
            if (($seconds === 60 && (count($next) > 6 || $overGuide))
                || ($seconds === 30 && $overGuide && $words([...$sung, $unit[0]]) > $guide)) {
                break;
            }
            if (!$stanzaForm && $seconds === 180 && $verses && $verses % 2 === 0) {
                $add('Chorus', $opening);
            }
            if (!$stanzaForm) $add('Verse', $unit);
            $sung = $next;
            $verses++;
        }
        $closing = $seconds === 180 || ($seconds === 60 && count($sung) + count($opening) <= 6);
        if (!$stanzaForm && $closing) {
            $add('Chorus', $opening);
        }

        if ($stanzaForm) {
            // The old arrangement repeated after two verse units and at the end.
            $returns = $seconds === 180 ? max(1, (int) ceil($verses / 2)) : (int) $closing;
            $capacity = count($sung) + $returns * count($opening);
            $body = self::completePrefix($sung, $groups);
            $hook = $hook ?: array_slice($body, 0, 2);
            $repeats = intdiv($capacity - count($body), count($hook));
            $remaining = count($body);
            $selected = [];
            foreach ($groups as $group) {
                if (!$remaining) break;
                $selected[] = array_slice($group, 0, $remaining);
                $remaining -= count(end($selected));
            }
            foreach ($selected as $index => $group) {
                $add($hook === $group ? 'Chorus' : 'Verse', $group);
                if ($seconds === 180 && $repeats >= count($selected) - $index && $hook !== $group
                    && ($selected[$index + 1] ?? null) !== $hook) {
                    $add('Chorus', $hook);
                    $repeats--;
                }
            }
            if ($seconds === 60 && $repeats && !array_diff($hook, $body)
                && (!$guide || $words([...$body, ...$hook]) <= $guide)) {
                $add('Chorus', $hook);
            }
        }

        return ['lyrics'=>implode("\n\n", $blocks), 'sections'=>$sections];
    }

    public static function captions(string $original, array $sections): ?string
    {
        [$lines] = self::socialLines($original);
        $result = [];
        foreach ($sections as $section) {
            if (!preg_match('/^\[[^]]+\] ([0-9, ]+)$/', $section, $match)) {
                continue;
            }
            foreach (explode(',', $match[1]) as $id) {
                if (!isset($lines[(int) $id - 1])) {
                    return null;
                }
                $result[] = $lines[(int) $id - 1];
            }
        }

        return $result ? implode("\n", $result) : null;
    }

    /** In the first pass, a break or return may only follow a complete unit. */
    public static function safeOrder(string $source, array $sections): bool
    {
        if (!$sections || self::authored($source)) return true;
        [$lines, , $groups] = self::socialLines($source);
        if (count($lines) < 2) return true;
        $units = count($groups) > 1 ? $groups : self::units($groups, $lines);
        $ends = [];
        foreach ($units as $unit) $ends[end($unit) + 1] = true;
        $seen = 0;
        foreach ($sections as $section) {
            if (!preg_match('/^\[[^\]]+\]\s+(\d+(?:,\s*\d+)*)$/', $section, $match)) continue;
            $ids = array_map('intval', explode(',', $match[1]));
            if (count($ids) === 1 && str_starts_with($section, '[Chorus]')) return false;
            foreach ($ids as $id) {
                if ($id <= $seen) continue;
                if ($id !== $seen + 1) return false;
                $seen = $id;
            }
            if ($seen && !isset($ends[$seen])) return false;
        }
        return true;
    }

    // Cached plans and exact retries can predate the boundary check. Recover the
    // marked lines by their saved positions, without a second pronunciation call.
    public static function guardRequest(string $source, string $lyrics, array $sections): ?array
    {
        if (self::safeOrder($source, $sections)) return null;
        [$sung] = self::socialLines($lyrics);
        $offset = 0;
        $fresh = [];
        foreach ($sections as $section) {
            if (!preg_match('/^\[[^\]]+\]\s+(\d+(?:,\s*\d+)*)$/', $section, $match)) continue;
            foreach (explode(',', $match[1]) as $position) {
                if (!isset($sung[$offset])) return null;
                $fresh[(int) $position] ??= $sung[$offset];
                $offset++;
            }
        }
        if (!$fresh || $offset !== count($sung)) return null;
        ksort($fresh);
        return ['lyrics' => "[Verse]\n".implode("\n", $fresh), 'sections' => ['[Verse] '.implode(', ', array_keys($fresh))]];
    }

    public static function pashto(string $source, string $marked, string $style, int $seconds, int $guide, array $limits = AdminSettingsService::GHAZAL_LIMITS, ?array $tappa = null): array
    {
        $plan = self::plan($source, $marked, $style, $seconds, $guide, $limits, $tappa);
        if (!self::isTappa($style) && !self::isChaharpareh($style) && !in_array($style, ['slow_ghazal','fast_ghazal','recitation'], true)
            && !self::safeOrder($source, $plan['sections'])) {
            return self::straight($source, $marked, $seconds, $guide, 'ps');
        }
        return $plan;
    }

    private static function straight(string $source, string $marked, int $seconds, int $guide, string $language): array
    {
        [$lines, , $groups] = self::socialLines($source);
        [$words] = self::socialLines($marked);
        if (count($lines) !== count($words)) return ['lyrics' => $marked, 'sections' => []];
        $ids = $seconds >= 180 ? array_keys($words) : self::fit($lines, $groups, $language, $guide);
        return ['lyrics' => "[Verse]\n".implode("\n", array_slice($words, 0, count($ids))),
            'sections' => ['[Verse] '.implode(', ', range(1, count($ids)))]];
    }

    private static function plan(string $source, string $marked, string $style, int $seconds, int $guide, array $limits = AdminSettingsService::GHAZAL_LIMITS, ?array $tappa = null): array
    {
        $style = self::pashtoStyle($style, $source, $seconds);
        if ($style === 'recitation') {
            $lyrics = self::numberedVerses($marked, byStanza: true);

            return ['lyrics' => $lyrics, 'sections' => self::sections($lyrics)];
        }
        if (self::isChaharpareh($style)) {
            return self::chaharpareh($marked, $seconds, $style !== 'modern_chaharpareh');
        }
        if (self::isTappa($style)) {
            if ($tappa === null) {
                $tappa = self::tappaInput($marked, $style, $seconds, AdminSettingsService::TAPPA_DEFAULTS);
                $marked = $tappa['input'];
            }

            return self::tappas($marked, $tappa, $style === 'tappa');
        }
        if (isset(self::CHORUS[$style])) {
            return self::chorus($source, $marked, $seconds, $guide);
        }
        if ($seconds === 180 && in_array($style, ['slow_ghazal', 'fast_ghazal'], true)) {
            return ['lyrics' => self::ghazal($marked, 'ps', $style, $source, $limits), 'sections' => []];
        }
        [$lines, , $stanzas] = self::socialLines($marked);
        $blocks = $sections = [];
        $add = static function (string $tag, array $ids = []) use (&$blocks, &$sections, $lines) {
            $blocks[] = '['.$tag.']'.($ids ? "\n".implode("\n", array_map(fn ($i) => $lines[$i], $ids)) : '');
            $sections[] = '['.$tag.']'.($ids ? ' '.implode(', ', array_map(fn ($i) => $i + 1, $ids)) : '');
        };
        $result = static fn ($blocks, $sections) => ['lyrics' => implode("\n\n", $blocks), 'sections' => $sections];
        if (! $lines || self::authored($source)) {
            if ($seconds === 180 || ! $lines) {
                return ['lyrics' => $marked, 'sections' => []];
            }
            [$sourceLines] = self::socialLines($source);
            $count = count(self::fit(count($sourceLines) === count($lines) ? $sourceLines : $lines, $stanzas, 'ps', $guide));
            $kept = [];
            foreach (preg_split('/\R/u', $marked) as $line) {
                $kept[] = $line;
                if (trim($line) !== '' && !preg_match('/^\h*\[[^\]]+\]\h*$/u', $line) && --$count === 0) {
                    break;
                }
            }

            return ['lyrics' => implode("\n", $kept), 'sections' => []];
        }
        if ($style === 'slow_ghazal') {
            return self::social($source, $marked, 'ps', $seconds, $guide, true);
        }

        $ids = array_keys($lines);
        $groups = count($stanzas) > 1 ? array_values($stanzas) : array_chunk($ids, 4);
        $hook = match ($style) {
            'lullaby' => [0],
            'charbeta', 'badala' => $groups[0],
            default => array_slice($ids, 0, 2),
        };
        $add('Intro');
        if ($seconds !== 180) {
            $words = static fn ($indices) => SongContentRetry::words(implode("\n", array_map(fn ($i) => $lines[$i], $indices)), 'ps');
            if ($seconds === 60) {
                while (count($hook) > 2 && $words([...$hook, ...$hook]) > $guide) {
                    array_pop($hook);
                }
            }
            [$sourceLines] = self::socialLines($source);
            $body = self::fit(count($sourceLines) === count($lines) ? $sourceLines : $lines, $stanzas, 'ps', $guide,
                $seconds === 60 && !(count($stanzas) === 1 && count($lines) % 2) ? $words($hook) : 0);
            $add('Verse', $body);
            if ($seconds === 60 && $words([...$body, ...$hook]) <= $guide) {
                $add('Refrain', $hook);
                $add('Outro');
            }

            return $result($blocks, $sections);
        }

        switch ($style) {
            case 'charbeta':
            case 'badala':
                $add('Refrain', $hook);
                foreach (array_slice($groups, 1) as $group) {
                    $add('Instrumental');
                    $add('Verse', $group);
                    $add('Refrain', [end($hook)]);
                }
                $add('Refrain', $hook);
                if ($style === 'charbeta') {
                    $add('Refrain', $hook);
                }
                break;
            case 'pashto_folk':
            case 'attan_wedding':
                $chunks = count($stanzas) > 1 ? array_values($stanzas) : array_chunk($ids, $style === 'attan_wedding' ? 2 : 4);
                foreach ($chunks as $i => $chunk) {
                    if ($i && ($style !== 'attan_wedding' || $i === intdiv(count($chunks), 2))) {
                        $add('Instrumental');
                    }
                    $add('Verse', $chunk);
                    $add('Refrain', $hook);
                }
                break;
            case 'wedding_song':
            case 'sufi_kalam':
                foreach (self::stanzaForm($source, $stanzas) ? $stanzas : self::units($stanzas, self::socialLines($source)[0]) as $unit) {
                    $add('Verse', $unit);
                    if ($style === 'wedding_song') {
                        $add('Refrain', $hook);
                    } else {
                        $add('Verse', $unit);
                    }
                }
                break;
            default:
                $verses = array_values($stanzas);
                if (count($verses) === 1 && count($ids) > 2) {
                    $half = (int) ceil(count($ids) / 2);
                    if (count($ids) % 2 === 0 && $half % 2 !== 0) {
                        $half++;
                    }
                    $verses = array_chunk($ids, $half);
                }
                foreach ($verses as $i => $verse) {
                    $add('Verse', $verse);
                    $add('Refrain', $hook);
                    if ($i === 0 && $style === 'rubab_tabla') {
                        $add('Instrumental');
                    }
                }
                if ($style === 'modern_emotional') {
                    $add('Instrumental');
                    $add('Refrain', $hook);
                }
        }
        $add('Outro');

        return $result($blocks, $sections);
    }

    private static function poemLines(string $text): array
    {
        $lines = preg_split('/\R/u', $text);

        return array_values(array_filter($lines, static fn ($line) => trim($line) !== ''
            && ! preg_match(self::SECTION, $line)));
    }

    /** Estimate unwritten short vowels from word length, counting visible vowel groups too. */
    public static function ghazalLimit(string $source, int $limit): int
    {
        $lines = self::poemLines($source);
        $syllables = 0;
        foreach ($lines as $line) {
            preg_match_all('/[\p{L}\p{N}]+/u', preg_replace('/[\p{M}ـ]/u', '', $line), $words);
            foreach ($words[0] as $word) {
                $syllables += max(ceil(mb_strlen($word) / 3), preg_match_all('/[اآویيېۍئهےؤaeiou]+/iu', $word));
            }
        }

        return max(2, $limit - (int) ($syllables > 16 * count($lines)));
    }

    public static function ghazalPairs(array $lines, int $limit): array
    {
        $pairs = array_chunk(array_slice($lines, 0, count($lines) - count($lines) % 2), 2);
        if ($limit === 1 && $pairs) {
            $pairs = [$pairs[0]];
        } elseif (count($pairs) > $limit) {
            $pairs = [...array_slice($pairs, 0, $limit - 1), end($pairs)];
        }

        return $pairs;
    }

    public static function ghazal(string $marked, string $language = 'ps', string $style = 'slow_ghazal',
        ?string $source = null, array $limits = AdminSettingsService::GHAZAL_LIMITS, bool $singlePair = false, bool $answer = false, bool $triple = false): string
    {
        $lines = self::poemLines(preg_replace('/ {2,}/', ' ', $marked) ?? $marked);
        if (count($lines) < 2) {
            return $marked;
        }
        if ($language === 'fa_ir') {
            return self::numberedVerses($marked);
        }

        $modern = $language === 'ps' && $style === 'modern_ghazal';
        $fast = $modern || $style === 'fast_ghazal';
        $limit = $answer ? $limits['slow'] : ($singlePair ? 1 : self::ghazalLimit($source ?? $marked, $limits[$fast ? 'fast' : 'slow']));
        $pairs = self::ghazalPairs($lines, $limit);

        $intro = '[Intro - short vocal alaap "aaa", about 3 seconds]';
        if ($modern) {
            $sections = [$intro];
            foreach ($pairs as $index => $pair) {
                $sections[] = '[Verse '.($index + 1)."]\n".implode("\n", $pair);
            }
            $sections[] = '[Outro]';

            return implode("\n\n", $sections);
        }

        $matla = implode("\n", $pairs[0]);
        $break = '[Instrumental - harmonium and tabla solo, about '.($fast ? 4 : 8).' seconds]';
        if ($answer) {
            $break = '[Instrumental]';
            $third = $triple ? intdiv(count($pairs), 2) : null;
        }
        $sections = ["[Verse 1]\n".$matla, $break];
        if (!$answer) {
            array_unshift($sections, $intro);
        }
        foreach (array_slice($pairs, 1) as $index => $pair) {
            if ($answer) {
                array_unshift($pair, $pair[0]);
                if ($index + 1 === $third) {
                    array_unshift($pair, $pair[0]);
                }
            }
            $sections[] = '[Verse '.($index + 2)."]\n".implode("\n", $pair);
            $sections[] = "[Refrain]\n".$lines[1];
            if ($answer) {
                $sections[] = $break;
            }
        }
        if (!$answer) {
            $sections[] = $break;
        }
        $sections[] = "[Closing]\n".$matla;
        $sections[] = $answer ? '[Outro]' : '[Outro - gentle fade, at most 5 seconds]';

        return implode("\n\n", $sections);
    }

    public static function arrange(string $sourceLyrics, string $lyrics, string $language, string $styleKey,
        int $seconds, ?string $ghazalStyle, AdminSettingsService $settings): array
    {
        $social = null;
        $ghazal = $ghazalStyle !== null;
        $chaharpareh = self::isChaharpareh($styleKey, $language);
        if ($styleKey === 'recitation') {
            $lyrics = SongShape::numberedVerses($lyrics, byStanza: true);
        } elseif (\App\Services\PromptService::usesFreeArrangement($language, $styleKey)) {
            $lyrics = SongShape::numberedVerses($lyrics, source: $sourceLyrics);
        } elseif ($chaharpareh) {
            $social = SongShape::chaharpareh($lyrics, $seconds);
            $lyrics = $social['lyrics'];
        } elseif (in_array($seconds, [30, 60], true)) {
            $social = SongShape::social($sourceLyrics, $lyrics, $language, $seconds, $settings->lyricWordLimits()[$seconds], $ghazal);
            $lyrics = $social['lyrics'];
        } elseif ($ghazal) {
            $lyrics = SongShape::ghazal($lyrics, $language, $ghazalStyle, $sourceLyrics, $settings->ghazalLimits());
        }

        return [$lyrics, $social];
    }

    public static function numberedVerses(string $lyrics, bool $byStanza = false, ?string $source = null): string
    {
        if ($byStanza) {
            [$lines, , $stanzas] = self::socialLines($lyrics);
            $groups = array_map(static fn ($rows) => array_map(static fn ($i) => $lines[$i], $rows), array_values($stanzas));
        } else {
            $lines = self::poemLines($lyrics);
            $groups = array_chunk($lines, 2);
            if ($source !== null && !self::authored($source)) {
                [$original, , $stanzas] = self::socialLines($source);
                if (count($lines) === count($original) && count($lines) >= 3) {
                    // Free arrangements already run straight through. Move only
                    // a verse label that cuts a stanza or strands one line.
                    if (count($stanzas) === 1 && count($lines) % 2) {
                        $groups = array_map(fn ($ids) => array_intersect_key($lines, array_flip($ids)), self::oddUnits($original));
                    } elseif (count($stanzas) > 1 && min(array_map('count', $stanzas)) >= 2) {
                        $groups = array_map(fn ($ids) => array_intersect_key($lines, array_flip($ids)), array_values($stanzas));
                    }
                }
            }
        }
        $sections = [];
        foreach ($groups as $index => $pair) {
            if ($byStanza && $index > 0) {
                $sections[] = '[Instrumental]';
            }
            $sections[] = '[Verse '.($index + 1)."]\n".implode("\n", $pair);
        }

        return implode("\n\n", $sections);
    }

    public static function sections(string $lyrics): array
    {
        if (str_contains($lyrics, '[Tappa 1]')) {
            preg_match_all('/^\[(?:Intro|Tappa \d+|Call|Instrumental|Outro)\]\r?$/mu', $lyrics, $tags);

            return $tags[0];
        }
        preg_match_all(self::SECTION, $lyrics, $matches);

        return $matches[1];
    }

    /** Choose on authored words, then copy whole prepared lines without re-marking them. */
    public static function social(string $source, string $marked, string $language, int $seconds, int $guide, bool $ghazal): array
    {
        [, $chorus, $stanzas] = self::socialLines($source);
        [$lines] = self::socialLines($marked);
        if (! $lines) {
            return ['lyrics' => $marked, 'sections' => []];
        }

        $chorus = array_values(array_intersect($chorus, array_keys($lines)));
        // A key marks the first line of a pair. Never cut immediately after it.
        if ($ghazal) {
            // A labelled chorus can stand alone between two sets of couplets.
            $before = $chorus ? array_slice(array_keys($lines), 0, $chorus[0]) : array_keys($lines);
            $after = $chorus ? array_slice(array_keys($lines), end($chorus) + 1) : [];
            $stanzas = array_merge(array_chunk($before, 2), array_chunk($chorus, 2), array_chunk($after, 2));
        }
        [$sourceLines] = self::socialLines($source);
        if (count($sourceLines) !== count($lines)) {
            $sourceLines = $lines;
            [, , $stanzas] = self::socialLines($marked);
        }
        $body = self::fit($sourceLines, $stanzas, $language, $guide, strict: $ghazal || count($stanzas) > 1);
        if (!$ghazal && self::stanzaForm($source, $stanzas)) {
            $priorBody = $body;
            $body = self::completePrefix($body, $stanzas);
        }
        $words = static fn ($ids) => SongContentRetry::words(implode("\n", array_map(static fn ($id) => $sourceLines[$id], $ids)), $language);
        $pairs = [];
        foreach ($stanzas as $group) {
            if (count($group) === 2) $pairs[$group[0]] = true;
        }
        $opening = array_slice($body, 0, isset($pairs[1]) ? 1 : 2);
        $fits = true;
        if (isset($priorBody)) {
            $capacity = count($priorBody);
            if ($words([...$priorBody, ...$opening]) <= $guide) {
                $capacity += count($opening);
            }
            if ($chorus && !array_diff($chorus, $body)) {
                $opening = $chorus;
            }
            $fits = count($body) + count($opening) <= $capacity;
        }
        $repeat = $fits && $words([...$body, ...$opening]) <= $guide ? $opening : [];
        $sections = $blocks = [];
        foreach ([$body, $repeat] as $i => $ids) {
            if (! $ids) {
                continue;
            }
            $tag = $i === 0 ? '[Verse]' : '[Chorus]';
            $sections[] = $tag.' '.implode(', ', array_map(static fn ($id) => $id + 1, $ids));
            $blocks[] = $tag."\n".implode("\n", array_map(static fn ($id) => $lines[$id], $ids));
        }

        if (!$ghazal && !self::safeOrder($source, $sections)) {
            return self::straight($source, $marked, $seconds, $guide, $language);
        }
        return ['lyrics' => implode("\n\n", $blocks), 'sections' => $sections];
    }

    private static function socialLines(string $text): array
    {
        $lines = $chorus = $stanzas = [];
        $stanza = 0;
        $inside = false;
        foreach (preg_split('/\R/u', $text) as $line) {
            if (trim($line) === '' || preg_match('/^\h*\[[^\]]+\]\h*$/u', $line)) {
                $stanza++;
                $inside = ! $chorus && preg_match('/^\h*\[(?:chorus|hook|refrain)(?:\h+\d+)?\]\h*$/iu', $line);
                continue;
            }
            if ($inside) {
                $chorus[] = count($lines);
            }
            $stanzas[$stanza][] = count($lines);
            $lines[] = $line;
        }

        return [$lines, $chorus, $stanzas];
    }

    public static function hasDoubledLines(string $lyrics): bool
    {
        [$lines, , $groups] = self::socialLines($lyrics);
        if (count($groups) > 1 && count($groups) % 2 === 0) {
            $verses = array_map(fn ($group) => array_map(fn ($i) => trim($lines[$i]), $group), array_values($groups));
            for ($i = 0; $i < count($verses); $i += 2) {
                if ($verses[$i] !== $verses[$i + 1]) return false;
            }

            return true;
        }
        if (! $lines || count($lines) % 2) {
            return false;
        }
        for ($i = 0; $i < count($lines); $i += 2) {
            if (trim($lines[$i]) !== trim($lines[$i + 1])) {
                return false;
            }
        }

        return true;
    }

    public static function apply(string $marked, int $seconds): string
    {
        if ($seconds === 30) {
            return $marked;
        }

        if ($seconds === 60) {
            // Preserve authored line breaks and add only section labels.
            $lines = preg_split('/(\R)/u', $marked, -1, PREG_SPLIT_DELIM_CAPTURE);
            $nonempty = array_keys(array_filter($lines, fn ($line, $i) => $i % 2 === 0 && trim($line) !== '', ARRAY_FILTER_USE_BOTH));
            $starts = [0];
            if (count($nonempty) > 1) {
                $starts[] = $nonempty[max(1, count($nonempty) - 2)];
            }

            return self::insertShortSongTags($lines, $starts);
        }
        $authoredChorus = preg_match('/^\h*\[Chorus\]\h*\R([^\r\n]+)\R([^\r\n]+)$/imu', $marked, $chorusMatch)
            ? [$chorusMatch[1], $chorusMatch[2]] : null;
        $marked = preg_replace('/^\h*\[(?:Intro|Verse(?:\h+\d+)?|Chorus|Bridge|Instrumental(?:\h+break)?|Outro)\]\h*(?:\R|$)/imu', '', $marked) ?? $marked;
        $stanzas = preg_split('/\R(?:\h*\R)+/u', trim($marked));
        $stanzas = array_map(fn (string $stanza) => preg_split('/\R/u', $stanza, -1, PREG_SPLIT_NO_EMPTY), $stanzas);
        $lines = array_merge(...$stanzas);
        if (! $lines) {
            return '';
        }
        $sections = $seconds === 180 ? [] : ['[Intro]'];

        if (count($lines) > 6) {
            $sections[] = "[Chorus]\n".implode("\n", array_slice($lines, 0, 2));
            $consumed = 2;
            $verse = 0;
            foreach ($stanzas as $index => $stanza) {
                $originalCount = count($stanza);
                $stanza = array_slice($stanza, $consumed);
                $consumed = max(0, $consumed - $originalCount);
                if ($stanza) {
                    if ($index > 0) {
                        $sections[] = '[Instrumental break]';
                    }
                    $sections[] = '[Verse '.++$verse."]\n".implode("\n", $stanza);
                }
            }
        } else {
            $couplet = array_slice($lines, 0, 2);
            if ($authoredChorus && self::coupletOccurrences($lines, $authoredChorus)) {
                $couplet = $authoredChorus;
            } else {
                $repeats = 1;
                foreach (array_keys($lines) as $index) {
                    $candidate = array_slice($lines, $index, 2);
                    if (count($candidate) === 2 && ($count = self::coupletOccurrences($lines, $candidate)) > $repeats) {
                        $couplet = $candidate;
                        $repeats = $count;
                    }
                }
            }
            $chorus = "[Chorus]\n".implode("\n", $couplet);
            foreach (array_chunk($lines, 2) as $index => $couplet) {
                if ($index > 0) {
                    $sections[] = '[Instrumental break]';
                }
                $sections[] = '[Verse '.($index + 1)."]\n".implode("\n", $couplet);
                $sections[] = $chorus;
            }
        }
        if ($seconds !== 180) {
            $sections[] = '[Outro]';
        }

        return implode("\n\n", $sections);
    }

    public static function tagStanzas(string $lyrics): string
    {
        $lines = preg_split('/(\R)/u', $lyrics, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($lines === false) {
            return $lyrics;
        }

        $starts = $nonempty = [];
        $afterBreak = true;
        for ($i = 0, $count = count($lines); $i < $count; $i += 2) {
            if (preg_match('/\A\h*\z/u', $lines[$i])) {
                $afterBreak = true;
                continue;
            }

            $nonempty[] = $i;
            if ($afterBreak) {
                $starts[] = $i;
                $afterBreak = false;
            }
        }

        if (count($starts) === 1) {
            $starts = array_column(array_chunk($nonempty, 2), 0);
        }

        return self::insertShortSongTags($lines, $starts, $lines[1] ?? "\n");
    }

    private static function insertShortSongTags(array $lines, array $starts, string $lineBreak = "\n"): string
    {
        foreach ($starts as $index => $start) {
            $tag = $index % 2 === 0 ? '[Verse]' : '[Chorus]';
            $lines[$start] = $tag.$lineBreak.$lines[$start];
        }

        return implode('', $lines);
    }

    private static function coupletOccurrences(array $lines, array $couplet): int
    {
        $count = 0;
        foreach ($lines as $index => $line) {
            if ($line === $couplet[0] && ($lines[$index + 1] ?? null) === $couplet[1]) {
                $count++;
            }
        }

        return $count;
    }
}
