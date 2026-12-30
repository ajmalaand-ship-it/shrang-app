<?php

namespace App\Services\Pashto;

use App\Models\GenerationJob;
use App\Services\AccountWriteGuard;
use App\Services\AI\PoemReading;
use App\Services\PromptService;
use App\Services\SongVoices;
use Illuminate\Support\Facades\DB;

/** Pashto only. The song builder owns the words, sections, timing and opening limits. */
final class Performance
{
    // Stored band IDs are stable across retries. Add new entries without reordering.
    // Style, pulse, Afghan palette, instrumentation, rhythm, character.
    public const BANDS = [
        ['modern_emotional', 108, true, 'rubab leading over harmonium and tabla, light drums, bass and keyboard', 'steady lilting six-eight', 'bright'],
        ['modern_emotional', 104, true, 'rubab answering the singer over harmonium and tabla, light drums, bass and keyboard', 'steady lifted four-beat pulse', 'hopeful'],
        ['modern_emotional', 112, true, 'rubab leading short phrases with harmonium and tabla, light drums, walking bass and keyboard', 'steady rolling pulse', 'confident'],
        ['modern_emotional', 88, true, 'rubab answering softly over harmonium and tabla, light drums, rounded bass and keyboard', 'steady gently lifted pulse', 'reflective'],
        ['modern_emotional', 96, true, 'rubab alternating with the singer over harmonium and tabla, light drums, bass and keyboard chords', 'steady flowing six-eight', 'warm'],
        ['modern_chaharpareh', 78, true, 'harmonium with rubab replies, very soft tabla and light strings', 'calm flowing six-eight', 'tender'],
        ['modern_chaharpareh', 70, true, 'piano chords beneath rubab, very soft tabla and light strings', 'calm swaying triplets', 'reflective'],
        ['modern_chaharpareh', 88, true, 'rubab melody over sustained harmonium, very soft tabla and light strings', 'calm even pulse', 'warm'],
        ['modern_chaharpareh', 84, true, 'piano arpeggios with rubab echoes, very soft tabla and light strings', 'calm four-beat pulse', 'intimate'],
        ['romantic', 90, true, 'rubab, tabla and light strings', 'lilting six-eight rhythm', 'affectionate'],
        ['romantic', 96, false, 'Spanish guitar', 'syncopated strumming', 'passionate'],
        ['romantic', 72, false, 'piano and cello', 'slow triple meter', 'yearning'],
        ['romantic', 86, false, 'oud and hand percussion', 'rolling six-eight rhythm', 'tender'],
        ['sad_migration', 66, true, 'rubab and sarinda', 'spacious duple pulse', 'wistful'],
        ['sad_migration', 60, true, 'solo flute and low drone', 'long measured breaths', 'plaintive'],
        ['sad_migration', 64, false, 'cello and piano', 'sparse triple meter', 'grieving'],
        ['sad_migration', 72, false, 'guitar and ambient pads', 'slow broken chords', 'distant'],
        ['modern_ghazal', 85, true, 'rubab, tabla and bass', 'flowing tabla cycle', 'expressive'],
        ['modern_ghazal', 74, false, 'piano and strings', 'soft triplet pulse', 'yearning'],
        ['modern_ghazal', 92, false, 'nylon guitar and cajon', 'syncopated six-eight pulse', 'warm'],
        ['modern_ghazal', 80, false, 'electric piano and soft drums', 'restrained backbeat', 'intimate'],
        ['rubab_tabla', 80, true, 'rubab and tabla', 'unhurried first phrase settling into a groove', 'contemplative'],
        ['rubab_tabla', 100, true, 'rubab and tabla', 'medium folk pulse', 'earthy'],
        ['rubab_tabla', 120, true, 'rubab and tabla', 'lively interlocking accents', 'spirited'],
        ['wedding_song', 125, true, 'dhol, harmonium, rubab and claps', 'Neemakai dance beat', 'festive'],
        ['wedding_song', 118, true, 'mangay and handclaps', 'bouncing wedding rhythm', 'joyful'],
        ['wedding_song', 124, false, 'Afghan melody over electronic drums', 'modern dance pulse', 'celebratory'],
        ['attan_wedding', 104, true, 'dhol and surnai', 'steady Attan cycle accelerating in stages', 'exultant'],
        ['attan_wedding', 112, true, 'dhol and rubab', 'rising circle-dance pulse', 'vigorous'],
        ['patriotic', 100, true, 'dhol and rubab', 'steady march', 'resolute'],
        ['patriotic', 80, true, 'rubab and choral answers', 'broad measured pulse', 'proud'],
        ['patriotic', 92, false, 'orchestra and drums', 'firm marching accents', 'heroic'],
        // Band IDs 32–34 are retired. Saved jobs use these numeric keys.
        35 => ['cinematic', 76, false, 'cinematic strings', 'arching triple meter', 'expansive'],
        ['acoustic', 94, false, 'acoustic folk guitar and brushed percussion', 'swinging folk pulse', 'easygoing'],
        ['rock', 114, false, 'soft rock guitar, bass and drums', 'steady backbeat', 'hopeful'],
        ['lofi', 82, false, 'muted keys and warm bass', 'lo-fi swing', 'relaxed'],
        ['charbeta', 116, true, 'rubab and tabla', 'fast unison accents', 'bold'],
        ['charbeta', 122, true, 'rubab and tabla', 'fast alternating accents', 'energetic'],
        ['charbeta', 126, true, 'rubab and tabla', 'fast galloping rhythm', 'urgent'],
        ['badala', 86, true, 'harmonium and light tabla', 'even duple pulse', 'reflective'],
        ['badala', 92, true, 'harmonium and light tabla', 'rolling triplets', 'warm'],
        ['badala', 98, true, 'harmonium and light tabla', 'syncopated responses', 'dramatic'],
        ['pashto_folk', 88, true, 'rubab, mangay and tabla', 'rubab-led lilt', 'pastoral'],
        ['pashto_folk', 96, true, 'rubab, mangay and tabla', 'mangay-led swing', 'playful'],
        ['pashto_folk', 104, true, 'rubab, mangay and tabla', 'tabla-led bounce', 'spirited'],
        ['lullaby', 54, true, 'very light rubab', 'gentle rocking pairs', 'soothing'],
        ['lullaby', 58, true, 'very light rubab', 'slow soft triplets', 'sleepy'],
        ['lullaby', 62, true, 'very light rubab', 'quiet alternating notes', 'tender'],
        ['chaharpareh', 86, true, 'rubab, light dholak and tabla', 'even eighth notes', 'gentle'],
        ['chaharpareh', 94, true, 'rubab, light dholak and tabla', 'lilting six-eight rhythm', 'inviting'],
        ['chaharpareh', 102, true, 'rubab, light dholak and tabla', 'light syncopation', 'bright'],
        ['ghazal', null, true, 'harmonium and tabla', '', ''],
        ['ghazal', null, true, 'rubab and tabla', '', ''],
        ['ghazal', null, true, 'sarinda and tabla', '', ''],
        ['tappas', null, true, 'mangay and rubab', '', ''],
        ['tappas', null, true, 'rubab and tabla', '', ''],
        ['tappas', null, true, 'sarinda and tabla', '', ''],
        ['tappas', null, true, 'harmonium and tabla', '', ''],
        ['modern_ghazal', 74, true, 'harmonium and tabla', 'soft triplet pulse', 'yearning'],
        ['modern_ghazal', 92, true, 'sarinda and tabla', 'flowing six-eight pulse', 'warm'],
        ['wedding_song', 125, true, 'dhol, harmonium and rubab', 'rolling wedding rhythm', 'festive'],
    ];

    private const LOCKED = ['slow_ghazal' => 'ghazal', 'fast_ghazal' => 'ghazal', 'tappa' => 'tappas', 'modern_tappa' => 'tappas'];

    private const STYLES = [
        'modern_emotional' => 'New Pashto music', 'modern_chaharpareh' => 'Soft Pashto music',
        'modern_ghazal' => 'Modern Pashto ghazal', 'romantic' => 'Romantic Pashto song',
        'sad_migration' => 'Pashto lament', 'rubab_tabla' => 'Pashto rubab and tabla folk song',
        'wedding_song' => 'Pashto wedding song', 'attan_wedding' => 'Traditional Pashtun Attan',
        'patriotic' => 'Patriotic Pashto song',
        'cinematic' => 'Cinematic Pashto song', 'acoustic' => 'Acoustic Pashto folk song',
        'rock' => 'Pashto soft rock', 'lofi' => 'Pashto lo-fi song',
        'charbeta' => 'Charbeta', 'badala' => 'Badala', 'pashto_folk' => 'Pashto folk', 'lullaby' => 'Pashto lullaby', 'chaharpareh' => 'Pashto nazm',
    ];

    private const FIT = [
        'love' => [9, 10, 11, 12, 3, 5, 7, 20], 'longing' => [6, 11, 17, 18, 20, 5, 13, 35],
        'separation' => [13, 15, 16, 18, 11, 6], 'migration' => [13, 14, 15, 16, 21, 35],
        'family' => [5, 6, 7, 9, 21, 36], 'homeland' => [29, 30, 31, 21, 22, 35],
        'loss' => [13, 14, 15, 16, 30, 35], 'faith' => [17, 21],
        'joy' => [24, 25, 26, 27, 28, 0, 1, 4, 23], 'nature' => [5, 7, 12, 19, 21, 22, 35, 36],
        'hope' => [1, 2, 7, 8, 22, 31, 36, 37], 'protest' => [2, 23, 29, 31, 37],
        'humour' => [0, 1, 4, 7, 22, 36, 38], 'children' => [0, 1, 4, 7, 8, 36, 38],
    ];

    private const KEYS = ['D minor', 'G major', 'B minor', 'E major', 'A minor', 'F major', 'E minor', 'D major'];

    private const OPEN = ['Shape the first phrase around a rising motif.', 'Start the first phrase with a held note.', 'Give the first phrase a lilting pickup.', 'Begin the first phrase with a descending figure.'];

    public static function eligible(string $model, string $language, string $shape): bool
    {
        return $model === 'lyria-4' && $language === 'ps' && ($shape === OpenMusic::MANGAY || isset(self::STYLES[$shape]) || isset(self::LOCKED[$shape]));
    }

    public static function choose(string $style, ?string $voice, string $sound, array $reading, array $recent, ?array $previousAuto = null): array
    {
        $turn = ($recent[0]['turn'] ?? -1) + 1;
        $style = self::LOCKED[$style] ?? $style;
        $auto = $style === '';
        $sound = trim($sound);
        $theme = $reading['theme'] ?? null;
        $energy = $reading['energy'] ?? 'medium';
        $world = $reading['world'] ?? 'mixed';
        if ($world === 'mixed' && in_array($theme, ['homeland', 'loss', 'joy', 'faith'], true)) {
            $world = 'Afghan';
        }
        if ($world === 'mixed' && in_array($theme, ['hope', 'children'], true)) {
            $world = 'international';
        }
        $speaker = $reading['speaker'] ?? 'unknown';
        $voice = SongVoices::normalize($voice);
        $lead = match (true) {
            (bool) preg_match('/\b(female|woman|girl)\b|ښځینه|ښځينه|د ښځې/iu', $sound) => 'female',
            (bool) preg_match('/\b(male|man|boy)\b|نارینه|نارينه|د سړي/iu', $sound) => 'male',
            (bool) preg_match('/\bduet\b/i', $sound) => 'duet',
            (bool) preg_match('/\bchoir\b/i', $sound) => 'choir',
            default => $sound === '' ? $voice : ($reading['lead'] ?? $voice),
        };
        $automaticVoice = $lead === SongVoices::DEFAULT;
        if ($automaticVoice) {
            $previous = $previousAuto['lead'] ?? collect($recent)->first(fn ($r) => ($r['automaticVoice'] ?? true) && in_array($r['lead'], ['male', 'female'], true))['lead'] ?? 'female';
            $lead = $previous === 'male' ? 'female' : 'male';
        }
        $tempo = $reading['tempo'] ?? match (true) {
            (bool) preg_match('/\b(fast|quick|upbeat)\b|چټک|تېز/iu', $sound) => 'fast',
            (bool) preg_match('/\b(slow|quiet)\b|ورو/iu', $sound) => 'slow',
            default => null,
        };
        $bpm = preg_match('/\b(\d{2,3})\s*bpm\b/i', $sound, $m) ? (int) $m[1] : null;
        if ($style === OpenMusic::MANGAY) {
            // The recording supplies the entire arrangement. Never enter the general band pool.
            $last = $recent[0] ?? [];
            $colour = (($last['mangay_colour'] ?? -1) + 1) % 6;
            return compact('automaticVoice','lead','tempo','bpm','colour') + [
                'mangay_colour'=>$colour, 'mangay_turn'=>($last['mangay_turn'] ?? -1) + 1,
                'constraints'=>array_intersect_key($reading, ['vocalTone'=>true]),
            ] + array_intersect_key($reading, array_flip(['feel','singing']));
        }
        $energyTarget = $bpm ? ($bpm >= 105 ? 'high' : ($bpm <= 78 ? 'low' : 'medium')) : (['fast' => 'high', 'slow' => 'low', 'medium' => 'medium'][$tempo] ?? $energy);
        $choices = [];
        // Missing analysis rotates over all suitable entries. The requested style
        // stays fixed even for a poem whose energy is unusual for that style.
        $force = null;
        if (! $auto && isset(self::STYLES[$style])) {
            $speeds = array_column(array_filter(self::BANDS, fn ($row) => $row[0] === $style), 1);
            if ($energyTarget === 'high' && max($speeds) >= 100) {
                $force = 'high';
            }
            if ($energyTarget === 'low' && min($speeds) <= 92) {
                $force = 'low';
            }
        }
        $grief = ($reading['grief'] ?? false) || in_array($theme,['loss','migration','separation','longing'],true);
        $avoid = array_column($recent, 'band');
        foreach (self::BANDS as $id => [$kind,$speed,$local,$instruments]) {
            // Keep historical band numbers stable for saved performances.
            if (($kind === 'modern_ghazal' && !$local) || in_array($id, [24, 26], true)
                || ($auto ? $id > 36 : $kind !== $style)) {
                continue;
            }
            if ($auto && (($energyTarget === 'high' && $speed < 100) || ($energyTarget === 'low' && ($speed > 88 || $kind === 'wedding_song')))) {
                continue;
            }
            if ($force === 'low' && $speed > ($kind === 'modern_emotional' ? 96 : 92)) {
                continue;
            }
            if ($force === 'high' && $speed < 100) {
                continue;
            }
            $score = in_array($id, self::FIT[$theme] ?? [], true) ? 14 : 0;
            if ($kind === 'modern_chaharpareh' && $energyTarget === 'high' && $speed >= 84) {
                $score += 5;
            }
            if ($grief) {
                if ($auto && $kind === 'wedding_song') continue;
                $score += match(self::BANDS[$id][5]) {
                    'plaintive','grieving','distant','reflective','tender','wistful','solemn' => 20,
                    'exuberant','radiant','playful','joyful','festive','cheerful' => -25,
                    default => 0,
                };
            }
            if ($world !== 'mixed' && ($world === 'Afghan') === $local) {
                $score += 4;
            }
            if ($energyTarget === 'high' && $speed >= 105 || $energyTarget === 'low' && $speed <= 78) {
                $score += 5;
            }
            foreach (['guitar' => 'guitar|ګیتار', 'piano' => 'piano|پیانو', 'rubab' => 'rubab|رباب', 'tabla' => 'tabla|طبله', 'flute' => 'flute|شپېلۍ', 'synth' => 'synth'] as $word => $pattern) {
                if (preg_match("/$pattern/iu", $sound) && stripos($instruments, $word) !== false) {
                    $score += 40;
                }
            }
            $age = array_search($id, $avoid, true);
            if ($age !== false) {
                $score -= [100, 13, 11][$age] ?? 0;
            }
            if ($bpm) {
                $score -= min(30, abs($speed - $bpm));
            }
            $choices[$id] = $score;
        }
        $best = array_keys($choices, max($choices), true);
        $band = $best[$turn % count($best)];
        $colour = null;
        if (in_array($lead, ['male', 'female'], true)) {
            $colours = range(0, 3);
            $used = [];
            foreach ($recent as $past) {
                if ($past['lead'] === $lead) {
                    $used[] = $past['colour'];
                }
            }
            $offset = intdiv($turn, 2) % 4;
            $colour = array_values(array_diff(array_merge(array_slice($colours, $offset), array_slice($colours, 0, $offset)), $used))[0] ?? $colours[$offset];
        }
        $major = !$grief && in_array($theme, ['joy', 'hope', 'children', 'humour'], true);
        $minor = $grief || in_array($theme, ['loss', 'longing', 'migration', 'separation'], true);
        $key = self::KEYS[$major || $minor ? 2 * ($turn % 4) + (int) $major : $turn % 8];
        $by = $sound !== '' ? 'user' : ($theme ? 'poem' : 'turn');
        $constraints = array_intersect_key($reading, array_flip(['mood', 'instruments', 'vocalTone', 'rhythm', 'musicalKey', 'artist']));
        if (preg_match('/guitar|piano|synth|tabla|rubab|flute|drum|violin|cello|sax|strings|horn|bass|oud|acoustic|instrument|a cappella|رباب|ګیتار|پیانو|طبله|ډول/iu', $sound)) {
            $constraints['instruments'] = true;
        }
        if (preg_match('/\b(soft voice|baritone|tenor|soprano|alto|breathy|husky|raspy|deep voice)\b/i', $sound)) {
            $constraints['vocalTone'] = true;
        }
        if (preg_match('/quiet|soft|gentle|dark|bright|happy|sad|joy|angry|calm|slow|fast|غم|خوشحاله/iu', $sound)) {
            $constraints['mood'] = true;
        }
        if (preg_match('/\b[A-G][#b]? (major|minor)\b/i', $sound)) {
            $constraints['musicalKey'] = true;
        }
        if (preg_match('/\b(imitate|sound like|similar to|in the style of|like|copy|impersonate)\b|په شان|په غږ|په څېر/iu', $sound)) {
            $constraints['artist'] = true;
        }

        return compact('automaticVoice', 'grief','turn', 'band', 'lead', 'colour', 'theme', 'energy', 'speaker', 'world', 'tempo', 'bpm', 'by', 'key', 'constraints');
    }

    public static function speed(array $pick): ?int
    {
        if (isset($pick['mangay_colour'])) return null;
        $speed = self::BANDS[$pick['band']][1] ?? null;
        if ($speed === null) {
            return null;
        }

        return $pick['bpm'] ?? match ($pick['tempo']) {
            'fast' => max(120, $speed),'slow' => min(70, $speed),'medium' => 94,default => $speed,
        };
    }

    public static function summary(array $pick): string
    {
        $labels = __('performance.labels');
        $sex = ['male' => 0, 'female' => 1, 'duet' => 2, 'choir' => 3][$pick['lead']];
        $voice = $labels[$sex];
        if ($sex < 2) {
            $index = $sex * 6 + $pick['colour'];
            $label = match (isset($pick['automaticVoice']) ? $index : -1) {
                2 => 'rough', 9 => 'strong', default => 'voices.'.$index,
            };
            $voice .= ', '.(isset($pick['constraints']['vocalTone']) ? $labels[11] : __('performance.'.$label));
        }
        if (isset($pick['mangay_colour'])) return $voice.' · '.__('ui.music_style_labels.ps_sitar_mangay');
        $band = $pick['band'];
        if (!isset(self::BANDS[$band])) return $voice;
        $label = match (true) {
            $band < 39 => $band, $band < 54 => 39 + intdiv($band - 39, 3), $band <= 57 => $band - 10,
            default => [58 => 45, 59 => 46, 60 => 44, 61 => 44, 62 => 46, 63 => 24][$band],
        };
        $name = isset($pick['constraints']['instruments']) ? $labels[9] : __('performance.bands.'.$label);
        $theme = $labels[4].': '.($pick['theme'] ? __('performance.themes.'.array_search($pick['theme'], PoemReading::THEMES, true)) : '—').' · ';

        return $voice.' · '.$name.', '.(self::speed($pick) ? self::speed($pick).' BPM' : $labels[10]).' · '.$theme
            .$labels[5].': '.$labels[['poem' => 6, 'user' => 7, 'turn' => 8][$pick['by']]];
    }

    public function forJob(GenerationJob $job, string $model, string $language, string $shape, string $prompt,
        string $poem, string $style, ?string $voice, string $sound, bool $remake): string
    {
        if (! self::eligible($model, $language, $shape)) {
            return $prompt;
        }
        if (isset(self::LOCKED[$shape]) || in_array($shape, ['modern_ghazal', 'attan_wedding'], true)) {
            $style = $shape;
        }
        if (! str_contains($prompt, "Lyrics:\n")) {
            return $prompt;
        }
        $meta = $job->request_metadata ?? [];
        $pick = $meta['performance'] ?? null;
        if (! $pick && isset($meta['recovery_of'])) {
            $previous = GenerationJob::where('user_id', $job->user_id)->find($meta['recovery_of']);
            $prior = $previous?->request_metadata ?? [];
            if (($prior['style'] ?? '') === ($meta['style'] ?? '') && ($prior['voice'] ?? '') === ($meta['voice'] ?? '')
                && ($prior['creative_direction'] ?? '') === ($meta['creative_direction'] ?? '')) {
                $pick = $prior['performance'] ?? null;
            }
        }
        if (! $pick) {
            try {
                $reading = app(PoemReading::class)->read($job, $poem, $sound);
            } catch (\Throwable) {
                $reading = [];
            }
            if (preg_match('/غم|ژړ|اوښک|ټپ|زخم|مات زړه|بېلتون|ویر|درد/u', $poem)) $reading['grief'] = true;
            // Serialize only the local decision, never the text request.
            $pick = DB::transaction(function () use ($job, $remake, $style, $shape, $sound, $voice, $reading, $meta) {
                AccountWriteGuard::lock($job->user_id);
                $job->refresh();
                if (isset($job->request_metadata['performance'])) {
                    return $job->request_metadata['performance'];
                }
                $history = GenerationJob::where('user_id', $job->user_id)->where('job_class', $job->job_class)
                    ->whereNot('id', $job->id)->whereNotNull('request_metadata->performance')
                    ->whereIn('status', ['running', 'done'])
                    ->orderByDesc('request_metadata->performance->chosen_at')->latest()->latest('id');
                $mangay = $shape === OpenMusic::MANGAY;
                if ($mangay) $history->whereNotNull('request_metadata->performance->mangay_colour');
                else $history->whereNull('request_metadata->performance->mangay_colour');
                if (!$mangay && isset($meta['open_music'])) {
                    $last = (clone $history)->whereNotNull('request_metadata->open_music')
                        ->whereNotIn('request_metadata->performance->band', [32, 33, 34])
                        ->first(['request_metadata->performance as choice']);
                    // Before rotation the fixed list started with guitar.
                    $previousFirst = $last ? (json_decode($last->choice, true)['instrument_order'][0] ?? 'guitar') : null;
                    $order = OpenMusic::instrumentOrder($previousFirst);
                }
                $recent = (clone $history)->limit(3)->get(['request_metadata->performance as choice'])
                    ->map(fn ($row) => json_decode($row->choice, true))->filter()->values()->all();
                // A remake may put an older source first. Keep the owner's automatic turn independent.
                $lastAuto = (clone $history)->where('request_metadata->performance->automaticVoice', true)
                    ->first(['request_metadata->performance as choice']);
                $previous = $lastAuto ? json_decode($lastAuto->choice, true) : null;
                if (!$mangay && ($remake || isset($meta['version_source']))) {
                    $source = $history->where('clip_id', $meta['version_source'] ?? $job->clip_id)->first();
                    $original = $source?->request_metadata['performance'] ?? null;
                    if ($original) {
                        array_unshift($recent, $original);
                    }
                }
                $pick = self::choose($style === '' ? '' : $shape, $voice, $sound, $reading, $recent, $previous);
                if (isset($original) && $original['band'] === $pick['band']) {
                    $retry = self::choose($style === '' ? '' : $shape, $voice, $sound, $reading, [$original, ...$recent]);
                    $pick['band'] = $retry['band'];
                    if ($original['band'] === $pick['band']) {
                        // A narrow energy range may have left only the original take.
                        $alternate = self::choose($style === '' ? '' : $shape, $voice, $sound, [], [$original]);
                        if ($alternate['band'] !== $pick['band'] && $style !== '') {
                            $pick['band'] = $alternate['band'];
                        }
                    }
                }
                if (isset($order)) {
                    $pick['instrument_order'] = $order;
                }
                if (isset($meta['open_music'], $reading['form'])) {
                    $pick['form'] = $reading['form'];
                    $pick['stanzaLengths'] = $reading['stanzaLengths'] ?? [];
                }
                $pick['chosen_at'] = now()->format('Y-m-d H:i:s.u');
                $job->update(['request_metadata' => [...($job->request_metadata ?? []), 'performance' => $pick]]);

                return $pick;
            });
        } elseif (! isset($meta['performance']) || (isset($meta['open_music']) && !isset($pick[match ($shape) { OpenMusic::MANGAY => 'mangay_colour', default => 'instrument_order' }]))) {
            // A recovered pre-rotation job has a singer but no instrument order.
            if (isset($meta['open_music'])) {
                if ($shape === OpenMusic::MANGAY) {
                    $pick['mangay_colour'] ??= 0;
                } else {
                    $pick['instrument_order'] ??= OpenMusic::instrumentOrder('guitar');
                }
            }
            $job->update(['request_metadata' => [...$meta, 'performance' => $pick]]);
        }

        return self::render($prompt, $shape, $pick, $sound);
    }

    private static function locked(string $prompt, string $shape, string $lead, ?int $colour, bool $custom, string $instruments, string $sound): string
    {
        [$header,$body] = explode("Lyrics:\n", $prompt, 2);
        $header = preg_replace('/^Creative direction: .*\R?/m', '', $header);
        $backing = $instruments ? 'Under the singing, feature '.$instruments.'.' : 'Use the requested accompaniment under the singing.';
        $header = strtr($header, [
            'Harmonium, tabla and soft rubab; slow to medium.' => $backing.' Slow to medium.',
            'Harmonium, tabla and soft rubab.' => $backing,
            'Rubab and mangay with light tabla and a medium beat.' => $backing.' Keep a medium beat.',
            'warm instruments (piano, acoustic guitar, soft strings, light percussion)' => 'warm '.($instruments ?: 'requested instruments'),
            'Rubab, mangay and tabla; moderate lilting beat.' => $backing.' Moderate lilting beat.',
        ]);
        if (in_array($lead, ['male', 'female'], true)) {
            $header = str_replace([' Use one male singer only.', ' Use one female singer only.'], '', $header);
        }

        return SoloVoice::frame(rtrim($header)."\n".PromptService::creativeDirectionLine($sound), $shape, $lead, $colour, $custom)."Lyrics:\n".$body;
    }

    public static function safeFeatures(string $sound): string
    {
        // Keep concrete requests, discard references to identifiable performers.
        preg_match_all('/\b(?:guitar|piano|flute|cello|violin|synth|bass|drums|tabla|rubab|harmonium|oud|saxophone|sarinda|clapping|joyful|quiet|upbeat|gentle|sad|bright|fast|slow|husky|breathy|soft)\b|ګیتار|رباب|پیانو|طبله|شپېلۍ/iu', $sound, $safe);
        return implode(', ', array_unique($safe[0]));
    }

    public static function render(string $prompt, string $shape, array $pick, string $sound): string
    {
        if ($shape === OpenMusic::MANGAY || isset($pick['mangay_colour'])) return $prompt;
        if (!isset(self::BANDS[$pick['band']])) return $prompt;
        // Recovered jobs may still carry a retired dance or rock arrangement.
        $pick['band'] = [24 => 63, 26 => 25, 37 => 2][$pick['band']] ?? $pick['band'];
        [$kind,$speed,,$instruments,$rhythm,$mood] = self::BANDS[$pick['band']];
        $flags = $pick['constraints'];
        $lead = $pick['lead'];
        $group = isset(SongVoices::PROMPTS[$lead]);
        $sound = trim($sound);
        if (isset($flags['artist'])) {
            $sound = self::safeFeatures($sound);
            if ($sound === '') {
                $flags = [];
            }
        }
        if (isset($flags['instruments'])) {
            $instruments = '';
            $rhythm = '';
        }
        if (isset($flags['mood'])) {
            $mood = '';
        }
        if (isset($flags['rhythm'])) {
            $rhythm = '';
        } elseif ($pick['tempo'] || $pick['bpm']) {
            $rhythm = 'steady pulse';
        }
        if ($pick['tempo'] === 'slow' && $rhythm) {
            $rhythm = 'gentle pulse';
        }
        if (isset(self::LOCKED[$shape])) {
            return self::locked($prompt, $shape, $lead, $pick['colour'], isset($flags['vocalTone']), $instruments, $sound);
        }
        $speed = self::speed($pick);
        $key = isset($flags['musicalKey']) ? '' : ' in '.$pick['key'];
        $genre = $kind === 'rubab_tabla' && isset($flags['instruments'])
            ? 'Pashto folk song with interlocking rhythms' : self::STYLES[$kind];
        $music = $genre.", $speed BPM$key.";
        if ($pick['band'] === 30 && ! $group && $instruments !== '') {
            $instruments = 'rubab with choral answers behind the solo lead';
        }
        // Each arrangement keeps its instruments and pulse, but its emotional
        // direction comes from the poem. Do not alter locked style directions.
        if ($pick['grief'] ?? false) {
            $mood = 'grieving, vulnerable and restrained';
            $rhythm = $rhythm ? 'measured, subdued pulse' : '';
            $instruments = str_ireplace(['dance drums','bright ','lively ','playful ','claps'], ['muted drums','','','','soft percussion'], $instruments);
            $sound = preg_replace('/\b(?:cheerful|playful|party|joyful|happy|festive|upbeat)\b/iu', '', $sound);
        }
        $palette = implode(', ', array_filter([$instruments, $rhythm, $mood]));
        if ($palette !== '') {
            $music .= ' '.ucfirst($palette).'.';
        }
        if (!isset($flags['vocalTone'])) {
            $music .= match ($kind) {
                'modern_emotional' => ' Use a close, natural voice with few ornaments.',
                'modern_chaharpareh' => ' Use a soft, close voice.',
                default => '',
            };
        }
        $music .= ' '.self::OPEN[$pick['turn'] % count(self::OPEN)];

        // Only replace known generated directions. Never search or rewrite the lyric body.
        [$header,$body] = explode("Lyrics:\n", $prompt, 2);
        $header = preg_replace('/^Creative direction: .*\R?/m', '', $header);
        $header = str_replace([' Use one male singer only.', ' Use one female singer only.'], '', $header);
        if (SongShape::isChaharpareh($shape)) {
            foreach (['choir', 'duet'] as $type) {
                if ($lead !== $type) {
                    $header = str_replace(" $type.", '', $header);
                }
            }
        }
        foreach (SongVoices::PROMPTS as $type => $line) {
            if ($lead !== $type) {
                $header = str_replace(' '.$line, '', $header);
            }
        }
        if ($group && ! str_contains($header, SongVoices::PROMPTS[$lead]) && ! str_contains($header, " $lead.")) {
            $music .= ' '.SongVoices::PROMPTS[$lead];
        }
        if (isset(SongShape::CHORUS[$shape])) {
            $tail = match ($shape) {
                'modern_emotional' => ' The chorus is bigger and more melodic than the verses.',
                'modern_chaharpareh' => isset($flags['mood']) ? ' Widen the chorus.' : ' Intimate verses, wide emotional chorus.',
                default => ' A memorable chorus melody.',
            };
            $header = str_replace(SongShape::CHORUS[$shape], $music.$tail, $header);
        } else {
            $header = preg_replace_callback('/ Music style: [^\n]+?\.(?= (?:'.preg_quote(Prompt::backing($shape), '/').'|Begin with a short|A song-like))/u', fn () => ' '.$music, $header, 1);
            if (! in_array($shape, ['charbeta', 'badala', 'pashto_folk', 'lullaby', 'chaharpareh'], true) || $sound !== '') {
                $header = str_replace(Prompt::backing($shape), '', $header);
                if ($shape === 'wedding_song') {
                    $header = str_replace(' Use native Pashto',' Keep the lead calls and replies within the selected voice setting. Use native Pashto',$header);
                }
            }
            if ($kind !== $shape || $sound !== '' || $kind === 'wedding_song' && $pick['band'] !== 24) {
                $header = strtr($header,[
                    'A song-like Pashto nazm, not a ghazal: steady rhythmic beat from the start, rubab leads the melody, light dholak and tabla, a simple clear memorable melody, little ornamentation, no slow free-rhythm parts, no harmonium lead. Medium tempo.' => 'Use a simple clear memorable nazm melody.',
                    'Open with drums and claps and end on the group refrain.' => 'End on the refrain.',
                    'Open with rubab alone, bring in tabla, feature a central instrumental duet, then finish with refrain and brief rubab tail.' => 'Feature a central instrumental duet, then finish with refrain and brief instrumental tail.',
                    'a single central dhol solo, then a fast hard drum stop.' => 'a single central solo, then a firm stop.',
                    'Harmonium opening, brief interludes' => 'Brief interludes',
                    'Rubab opening and brief rubab interludes.' => 'Brief instrumental interludes.',
                ]);
            }
        }

        if ($pick['grief'] ?? false) {
            $header = preg_replace('/\b(?:cheerful|playful|party|joyful|happy|festive|upbeat|exuberant)\b/iu', 'solemn', $header);
        }
        return SoloVoice::frame(rtrim(preg_replace('/ {2,}/',' ',$header))."\n".PromptService::creativeDirectionLine($sound), $shape, $lead, $pick['colour'], isset($flags['vocalTone']))."Lyrics:\n".$body;
    }
}
