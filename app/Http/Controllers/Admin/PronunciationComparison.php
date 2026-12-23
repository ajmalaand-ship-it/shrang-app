<?php

namespace App\Http\Controllers\Admin;

use App\Services\AdminSettingsService;
use App\Services\Pashto\FinalReadings;
use App\Services\Pashto\Marks;
use App\Services\Pashto\SingingLetters;
use App\Services\Pashto\WordDictionary;
use LogicException;

/** Fixed Music lab passage. Never writes a dictionary or handles customer text. */
final class PronunciationComparison
{
    public const VOICES = ['Orus', 'Algieba', 'Sulafat'];
    public const VERSIONS = ['D', 'E', 'A', 'B', 'C'];
    public const SHORT_STYLE = 'warm and natural, clear, medium speed';

    public static function shortReadings(): array
    {
        $original = VoiceComparisonController::TEXT;

        return ['D' => strtr($original, [
            'سپوږمۍ' => '/spoɡˈməi/',
            'ځنګله' => '/zanˈɡla/',
            'وږمه' => '/waɡˈma/',
            'ښورېدې' => '/xoreˈde/',
            'ژوند' => '/ʒwand/',
            'څومره' => '/ˈsomra/',
            'ښکلی' => '/xkuˈlai/',
            'کېښود' => '/keˈxod/',
            'ویې ویل' => '/wə je waˈjəl/',
        ]), 'E' => $original];
    }

    // Consonant groups in this passage, including consonantal waw and ye in the quoted speech.
    private const CLUSTERS = ['پرون', 'کړکۍ', 'ناسته', 'راختلې', 'ورته', 'وویل', 'هغې',
        'موسکا', 'زما', 'پر', 'ټنډه', 'ویې', 'ویل', 'خپله', 'هېروه', 'همدې', 'درته', 'لومړۍ', 'سندره', 'ویلې'];

    public static function hard(string $original): bool
    {
        return preg_match('/[ځڅښږژ]/u', $original) || in_array($original, self::CLUSTERS, true);
    }

    /** Match by position even when song rules change a letter. */
    public static function map(string $text, callable $replace): string
    {
        $original = WordDictionary::words(VoiceComparisonController::TEXT);
        $index = 0;
        if (count(WordDictionary::words($text)) !== count($original)) {
            throw new LogicException('Unexpected comparison word count');
        }

        return preg_replace_callback(WordDictionary::WORD, function ($m) use (&$index, $original, $replace) {
            return $replace($original[$index], $m[0], $index++);
        }, $text);
    }

    public static function highlight(string $text): string
    {
        // The IPA phrase spans two original words, so positional matching is unsuitable.
        if (str_contains($text, '/')) {
            return preg_replace('~/[^/]+/~u', '<mark dir="ltr"><bdi dir="ltr">$0</bdi></mark>', e($text));
        }

        return self::map(e($text), fn ($word, $sent) => self::hard($word) ? "<mark>$sent</mark>" : $sent);
    }

    /** One-off preparation from SingingPipeline's after_dictionary snapshot, never run by the page. */
    public static function versions(string $marked, string $retry): array
    {
        $owner = ['ځنګله' => 'ځَنْګْلَه', 'ښکلی' => 'ښْکُلَی'];
        $marked = self::map($marked, function ($word, $reading) use ($owner, $retry) {
            return $owner[$word] ?? ($word === 'ویې' && $reading === $word ? $retry : $reading);
        });
        $original = VoiceComparisonController::TEXT;
        $a = self::map($marked, function ($word, $reading) {
            if (!self::hard($word)) {
                return $word;
            }
            if (Marks::additions($word, $reading, true) === null) {
                throw new LogicException('Comparison spelling changed');
            }

            return $reading;
        });
        $controls = app(AdminSettingsService::class)->pashtoControls('ps');
        $dictionary = app(WordDictionary::class);
        $entries = $dictionary->lookup($original);
        foreach ($owner as $word => $reading) {
            $entries[$word] = ['source' => 'admin', 'word' => $word, 'marked' => $reading];
        }
        $final = new FinalReadings;
        $protected = $final->protect($marked, $original, $dictionary, $entries, pashto: true);
        $c = $final->restore(SingingLetters::spoken($protected, $entries, $controls['spoken_heh'], $controls));
        $b = self::map($c, fn ($word, $reading) => self::hard($word) ? $reading : $word);

        return ['A' => $a, 'B' => $b, 'C' => $c];
    }
}
