<?php

namespace App\Services\Pashto;

final class SingingLetters
{
    public const PRESETS = ['eastern' => 'Eastern', 'kandahari' => 'Kandahari', 'off' => 'Off'];

    public const DEFAULTS = [
        ['letter' => 'ږ', 'note' => "Eastern: like g in 'go'. Kandahari: like s in 'measure'.", 'eastern' => 'ګ', 'kandahari' => 'ژ', 'enabled' => true],
        ['letter' => 'ښ', 'note' => 'Eastern: like kh. Kandahari: like sh.', 'eastern' => 'خ', 'kandahari' => 'ش', 'enabled' => true],
        ['letter' => 'ځ', 'note' => 'Like z (or dz).', 'eastern' => 'ز', 'kandahari' => 'ز', 'enabled' => true],
        ['letter' => 'څ', 'note' => 'Like s (or ts).', 'eastern' => 'س', 'kandahari' => 'س', 'enabled' => true],
    ];

    public static function apply(string $text, string $preset = 'eastern', array $rows = self::DEFAULTS, ?int &$count = null): string
    {
        $text = Marks::normaliseZwarakai($text);
        $count = 0;
        $map = [];
        foreach ($rows as $row) {
            $replacement = $row[$preset] ?? null;
            if ($row['enabled'] && $row['letter'] !== 'ۀ' && $replacement && $replacement !== $row['letter']) {
                $map[$row['letter']] = $replacement;
            }
        }

        if ($map === []) {
            return $text;
        }

        return preg_replace_callback('/\p{L}/u', function (array $match) use ($map, &$count): string {
            $letter = $match[0];
            if (isset($map[$letter])) {
                $count++;
            }

            return $map[$letter] ?? $letter;
        }, $text);
    }
}
