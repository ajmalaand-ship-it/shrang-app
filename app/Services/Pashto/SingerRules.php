<?php

namespace App\Services\Pashto;

final class SingerRules
{
    public static function cards(array $controls, string $language): array
    {
        $rows = SingingLetters::rows($controls, $language);
        foreach ($rows as &$row) {
            $row['four'] ??= $row['enabled'] && !($language === 'ps' && $row['action'] === 'silent');
        }
        unset($row);
        if ($language === 'ps' && !isset($controls['singer_rules']) && !in_array('initial_o', array_column($rows, 'action'), true)) {
            $rows[] = [
                'letter'=>'اُ', 'position'=>'start', 'action'=>'initial_o', 'after'=>'',
                'except'=>'اوږد اوږده اوږدې اوښ', 'example'=>'', 'note'=>'', 'eastern'=>'', 'kandahari'=>'',
                'order'=>min(9999, max([0, ...array_column($rows, 'order')]) + 10), 'enabled'=>false, 'four'=>false,
            ];
        }

        return $rows;
    }

    // Keep old cache keys and marking inputs intact until an actual rule changes.
    public static function controls(array $controls, string $language, bool $four): array
    {
        unset($controls['singer_rules']);
        if (!$four && !isset($controls['sound_rows'])) {
            return $controls;
        }
        $rows = [];
        foreach (SingingLetters::rows($controls, $language) as $row) {
            if ($four) {
                $row['enabled'] = $row['four'] ?? ($row['enabled'] && !($language === 'ps' && $row['action'] === 'silent'));
                if ($row['action'] === 'silent' && !$row['enabled']) {
                    $row['keep_heh'] = true;
                }
            }
            unset($row['four']);
            if ($row['action'] !== 'initial_o' || $row['enabled']) {
                $rows[] = $row;
            }
        }
        $controls['sound_rows'] = $rows;

        return $controls;
    }

    public static function withHelp(array $controls, string $language, array $mix): array
    {
        // Work on the rendering copy only. Keep the shared table and each singer's flags.
        $controls['help'] = $mix;
        $controls['sound_rows'] = array_values(array_filter(SingingLetters::rows($controls, $language),
            static fn ($row) => $mix[$row['position'] === 'end' || $row['action'] === 'silent' ? 'endings' : 'letters']));
        $disabled = [];
        if (!$mix['letters']) {
            $disabled = ['clusters','onset','alif','deep','aynMarks','prefix','readings','phrases','zer-before-e','spoken-cluster','spoken-initial'];
        }
        if (!$mix['endings']) {
            array_push($disabled, 'silent', 'final-vowel-jazm', 'final-zwarakai', 'spoken-ending');
        }
        foreach ($disabled as $key) {
            $controls['safety'][$key] = false;
            $controls['deleted'][$key] = true;
            if (isset($controls['rules'][$key])) {
                $controls['rules'][$key]['enabled'] = false;
            }
        }

        return $controls;
    }

    public static function changes(array $old, array $new): array
    {
        // Match rows by their stable rule fields when adding or removing a card.
        if (count($old) !== count($new)) {
            $match = static function (array $rows): array {
                $keyed = [];
                foreach ($rows as $row) {
                    $key = implode('|', [$row['letter'], $row['position'], $row['action'], $row['order']]);
                    while (isset($keyed[$key])) {
                        $key .= '+';
                    }
                    $keyed[$key] = $row;
                }
                return $keyed;
            };
            $old = $match($old);
            $new = $match($new);
        }
        $changes = [];
        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $i) {
            $previous = $old[$i] ?? [];
            $current = $new[$i] ?? [];
            $name = ($current['letter'] ?? $previous['letter']).' · '.($current['position'] ?? $previous['position'] ?? '');
            if (!$current || !$previous) {
                $changes[] = $name.' · '.($current ? 'Absent → Added' : 'Present → Removed');
                continue;
            }
            foreach ($current as $key => $value) {
                $from = $previous[$key] ?? '';
                if ((string) $from === (string) $value) {
                    continue;
                }
                if (in_array($key, ['enabled','four'], true)) {
                    $key = $key === 'four' ? 'New singer' : 'Old singer';
                    $from = $from ? 'On' : 'Off';
                    $value = $value ? 'On' : 'Off';
                }
                $changes[] = $name.' · '.$key.' · '.($from === '' ? '—' : $from).' → '.($value === '' ? '—' : $value);
            }
        }
        return $changes;
    }

    public static function group(array $row): string
    {
        if ($row['position'] === 'end') {
            return 'endings';
        }
        return preg_match('/^[عحذثصضطظؤئء]/u', $row['letter']) ? 'arabic' : 'pashto';
    }

    public static function title(array $row, string $preset): string
    {
        $letter = $row['letter'];
        $where = match ($row['position']) {
            'middle' => ' in the middle', 'start' => ' at the start', 'end' => ' at the end', default => '',
        };
        $to = $row['action'] === 'preset' ? ($row[$preset] ?? '') : $row['eastern'];

        return match (true) {
            $row['action'] === 'initial_o' => 'او at the start is sung as o, not oo',
            $row['action'] === 'silent' => 'The last ه is not sung',
            $row['action'] === 'zabar' => "$letter$where gives the previous letter a short a",
            in_array($row['action'], ['long','remove']) => "$letter$where is not sung".($row['after'] ? ' after '.$row['after'] : ''),
            str_starts_with($to, 'ء') => "$letter$where becomes a short stop",
            $to === '' || $to === $letter => "$letter$where keeps its own sound",
            in_array($to, ['ٹ','ڈ']) => "$letter$where is sung like the Urdu $to",
            default => "$letter$where is sung like $to",
        };
    }
}
