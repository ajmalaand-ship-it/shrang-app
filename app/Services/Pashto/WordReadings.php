<?php

namespace App\Services\Pashto;

use App\Models\AdminSetting;
use App\Services\AdminSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WordReadings
{
    public const SETTING = 'pashto_reading_policy';
    public const KOM = [
        ['marked'=>'کُوم', 'hint'=>'which'],
        ['marked'=>'کَوُم', 'hint'=>'I do'],
    ];

    public static function settings(): array
    {
        return app(AdminSettingsService::class)->get(self::SETTING, []) + ['old'=>false,'choices'=>[]];
    }

    public static function change(?string $actor, callable $change): void
    {
        DB::transaction(function () use ($actor,$change) {
            $setting = AdminSetting::firstOrCreate(['key'=>self::SETTING], [
                'value'=>'{}','cast'=>'json','group'=>'language','label'=>'Pashto readings','is_public'=>false,
            ]);
            $row = AdminSetting::whereKey($setting->id)->lockForUpdate()->firstOrFail();
            $data = json_decode($row->value,true,flags:JSON_THROW_ON_ERROR) + ['old'=>false,'choices'=>['کوم'=>self::KOM]];
            $change($data);
            $value = json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            if (strlen($value)>65000) throw ValidationException::withMessages(['word'=>'Reading settings are full.']);
            $row->update(['value'=>$value,'updated_by'=>$actor,'updated_at'=>now()]);
        },3);
        \Illuminate\Support\Facades\Cache::forget('admin_setting:'.self::SETTING);
    }

    public static function review(array $policy): array
    {
        $pending = $policy['pending'] ?? [];
        if (!$pending) return [];
        $rows = DB::table('generation_jobs')->whereIn('id',array_column($pending,'job'))
            ->select(['id','request_metadata->pashto_singing->ai_harakat as evidence'])->get()->keyBy('id');
        foreach ($pending as $key=>&$pair) {
            $chunks = json_decode($rows[$pair['job']]->evidence ?? '[]',true);
            foreach ($chunks as $chunk) {
                $lineOutput = preg_split('/\R/u',$chunk['output'] ?? '');
                foreach (preg_split('/\R/u',$chunk['input']) as $lineIndex=>$line) {
                    $plain = static fn ($text) => preg_replace('/[ّْ]/u','',$text);
                    if (!in_array($plain($pair['readings'][1]['marked']),array_map($plain,WordDictionary::words($lineOutput[$lineIndex] ?? '')),true)) continue;
                    $tokens = WordDictionary::words($line);
                    $pos = array_search($key,array_map(WordDictionary::key(...),$tokens),true);
                    if ($pos === false) continue;
                    $pair['example'] = implode(' ',array_slice($tokens,max(0,$pos-1),$pos ? 3 : 2));
                    break 2;
                }
            }
        }
        unset($pair);
        return $pending;
    }

    public static function active(string $language, bool $four, bool $admin): ?array
    {
        if ($language !== 'ps' || ($four && !$admin)) return null;
        $policy = self::settings();

        return ($four || $policy['old']) && $policy['choices'] ? $policy : null;
    }

    public static function controls(array $controls, array $policy, bool $four): array
    {
        if (!$four) return $controls;
        $profile = $policy['four'] ?? [];
        foreach (['letters','spoken_heh'] as $key) {
            if (isset($profile[$key])) $controls[$key] = $profile[$key];
        }
        foreach (['rules','extra','safety'] as $key) {
            if (isset($profile[$key])) $controls[$key] = array_replace($controls[$key] ?? [],$profile[$key]);
        }
        foreach ($controls['sound_rows'] ?? [] as $i=>$row) {
            $override = $profile['rows'][self::rowKey($row)] ?? [];
            if ($override) $controls['sound_rows'][$i] = array_replace($row,$override);
        }

        return $controls;
    }

    public static function rowKey(array $row): string
    {
        return hash('sha256',json_encode([$row['letter'],$row['position'],$row['action'],$row['order']]));
    }

    // Use the existing distinct-poem counts. A majority with a competing vote is not unanimity.
    public static function learned(array $keys): array
    {
        if (!$keys) return [];
        return DB::table('pashto_words as w')->join('pashto_word_candidates as c',function ($join) {
            $join->on('w.word','=','c.word')->on('w.marked','=','c.marked');
        })->where('w.source','learned')->whereIn('w.word',$keys)
            ->where('c.song_count','>=',WordDictionary::MIN_POEMS)
            ->whereNotExists(fn ($q)=>$q->from('pashto_word_candidates as other')
                ->whereColumn('other.word','w.word')->whereColumn('other.marked','!=','w.marked')->where('other.song_count','>',0))
            ->whereNotExists(fn ($q)=>$q->from('pashto_words as blocked')->whereColumn('blocked.base_form','w.base_form')
                ->where('blocked.source',WordDictionary::NOT_GUIDED))
            ->pluck('w.marked','w.word')->all();
    }

    public static function inputs(string $clean, array $policy, bool $four, array &$entries, array &$choices): void
    {
        $keys = array_fill_keys(array_map(WordDictionary::key(...),WordDictionary::words($clean)),true);
        $choices += array_intersect_key($policy['choices'],$keys);
        foreach ($choices as $key=>$_) unset($entries[$key]);
        if ($four) {
            foreach ($entries as $key=>&$entry) {
                if (!empty($policy['writing'][$key])) $entry['sing_as'] = $policy['writing'][$key];
            }
            unset($entry);
        }
        foreach (self::learned(array_keys(array_diff_key($keys,$entries,$choices))) as $key=>$reading) {
            $entries[$key] = ['word'=>$key,'marked'=>$reading,'source'=>'learned'];
        }
    }

    private static function vowels(string $word): array
    {
        $out = [];
        $i = 0;
        foreach (mb_str_split($word) as $letter) {
            if (preg_match('/\p{L}/u',$letter)) ++$i;
            elseif (preg_match('/[َُِ]/u',$letter)) $out[$i] = $letter;
        }
        return $out;
    }

    private static function meaning(string $ai, array $options): array
    {
        $vowels = self::vowels($ai);
        $best = $options[0];
        if (!$vowels && !preg_match('/[ّْ]/u',$ai)) return $best;
        foreach ($options as $option) {
            if ($ai === $option['marked']) return $option;
        }
        $score = 0;
        foreach ($options as $option) {
            $candidate = self::vowels($option['marked']);
            if ($candidate === $vowels) return $option;
            $matches = count(array_intersect_assoc($vowels,$candidate));
            if ($matches > $score) {
                $score = $matches;
                $best = $option;
            }
        }
        return $best;
    }

    public static function unmarked(string $text): string
    {
        return preg_replace('/[َُِّْ]/u', '', $text);
    }

    /** Resolve the complete reading first. Apply only distinct, usable vowel corrections. */
    public static function completeReading(string $typed, string $ai, array $entries, array $choices, array &$reasons, array &$meanings, string &$protection): string
    {
        $plain = self::unmarked($typed);
        $full = self::resolve($plain, $ai, $entries, $choices, $reasons, $meanings);
        $source = WordDictionary::words($typed);
        $i = 0;
        $protect = [];
        $result = preg_replace_callback(WordDictionary::WORD, function ($m) use ($source, $choices, &$reasons, &$i, &$protect) {
            $word = $source[$i];
            $key = WordDictionary::key($word);
            $reading = self::correct($word, $m[0], $choices[$key] ?? []);
            $changed = $reading !== $m[0];
            if ($changed) $reasons[$i] = 'writer';
            $protect[] = $changed ? $word : self::unmarked($word);
            ++$i;
            return $reading;
        }, $full);
        $protection = implode(' ', $protect);
        return $result;
    }

    public static function correct(string $typed, string $full, array $options = []): string
    {
        $key = WordDictionary::key($typed);
        if (preg_match('/^([پکبنتزڅ])[هۀ]$/u', $key, $short)) return $short[1].'ۀ';
        if (!preg_match('/[َُِ]/u', $typed)) return $full;
        preg_match_all('/(\p{L})(\p{M}*)/u', $typed, $letters);
        $valid = [];
        foreach ($letters[2] as $i => $mark) {
            if (!in_array($mark, ['َ','ِ','ُ'], true)) continue;
            $next = $letters[1][$i+1] ?? '';
            $letter = $letters[1][$i];
            if (($letter === 'ا' && $i > 0) || ($next === 'ې' && $mark !== 'ُ')
                || ($next === '' && str_contains('اآوویيېۍئهۀ', $letter))) continue;
            $valid[$i+1] = $mark;
        }
        if (!$valid) return $full;
        foreach ($options as $option) {
            if (!array_diff_assoc($valid, self::vowels($option['marked']))) return $option['marked'];
        }
        $i = 0;
        return preg_replace_callback('/\p{L}\p{M}*/u', function ($match) use (&$i, $valid) {
            $mark = $valid[++$i] ?? null;
            if (!$mark || !preg_match('/[َُِ]/u', $match[0])) return $match[0];
            return preg_replace('/[َُِ]/u', $mark, $match[0], 1);
        }, $full);
    }

    public static function resolve(string $clean, string $ai, array $entries, array $choices, array &$reasons, array &$meanings): string
    {
        $tokens = WordDictionary::words($clean);
        $marked = WordDictionary::words($ai);
        if (count($tokens) !== count($marked)) $ai = $clean;
        $first = $lines = [];
        $index = 0;
        $source = preg_split('/\R/u',$clean);
        $parts = preg_split('/(\R)/u',$ai,-1,PREG_SPLIT_DELIM_CAPTURE);
        if (count($source)*2-1 !== count($parts)) $parts = preg_split('/(\R)/u',$clean,-1,PREG_SPLIT_DELIM_CAPTURE);
        foreach ($source as $i=>$line) {
            if (count(WordDictionary::words($line)) !== count(WordDictionary::words($parts[2*$i]))) $parts[2*$i] = $line;
        }
        foreach ($source as $i=>$line) {
            $at = 2*$i;
            $key = trim($line);
            if (isset($lines[$key])) {
                [$parts[$at],$count] = $lines[$key];
                for ($j=0; $j<$count; ++$j) $reasons[$index++] = 'repeat';
                continue;
            }
            $start = $index;
            $parts[$at] = preg_replace_callback(WordDictionary::WORD, function ($m) use (&$index,&$first,&$reasons,&$meanings,$entries,$choices,$tokens,$start) {
                $i = $index++;
                $typed = $tokens[$i];
                $key = WordDictionary::key($typed);
                $word = $m[0];
                if (preg_match('/[َُِّْ]/u',$typed)) {
                    $reasons[$i] = 'writer';
                    // Preserve compatible extra marks, but never replace a supplied vowel.
                    $candidate = $entries[$key]['marked'] ?? $word;
                    return Marks::additions($typed,$candidate,true) !== null ? $candidate : $typed;
                }
                if (isset($choices[$key])) {
                    $reasons[$i] = 'meaning';
                    // A fully covered line can have no AI pass. Keep the owner's
                    // verified verb context within this line in that case.
                    $verb = $key === 'کوم' && !self::vowels($word) && $i > $start
                        && WordDictionary::key($tokens[$i-1]) === 'سلام';
                    $choice = $verb ? self::KOM[1] : self::meaning($word,$choices[$key]);
                    $meanings[] = ['word'=>$key]+$choice;
                    return $choice['marked'];
                }
                if (isset($entries[$key])) {
                    $reasons[$i] = $entries[$key]['source'] === 'learned' ? 'learned' : 'dictionary';
                    return $entries[$key]['marked'];
                }
                $reasons[$i] = isset($first[$key]) ? 'consistent' : 'ai';
                return $first[$key] ??= $word;
            },$parts[$at]);
            $lines[$key] = [$parts[$at],$index-$start];
        }
        return implode('',$parts);
    }
}
