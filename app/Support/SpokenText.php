<?php

namespace App\Support;

final class SpokenText
{
    public const METHODS = ['PLAIN', 'LETTERS', 'WORDS', 'DZ'];
    private const LETTERS = [
        'ځ' => '/d͡z/', 'څ' => '/t͡s/', 'ښ' => '/x/', 'ږ' => '/ɡ/',
        'ټ' => '/ʈ/', 'ډ' => '/ɖ/', 'ړ' => '/ɽ/', 'ڼ' => '/ɳ/',
    ];
    private const WORDS = [
        'ځنګله' => '/d͡zanˈɡla/', 'ځوان' => '/d͡zwan/', 'ځمکې' => '/ˈd͡zməke/',
        'ځای' => '/d͡zai/', 'ورځ' => '/wrad͡z/',
    ];

    public static function prepare(string $text, string $method, array $readings = []): string
    {
        // Apply each override once, to a whole word. Never transform its replacement.
        return preg_replace_callback('/[\p{L}\p{M}\x{200C}]+/u', static function ($match) use ($method, $readings) {
            $word = $match[0];

            return $readings[$word] ?? match ($method) {
                'LETTERS' => strtr($word, self::LETTERS),
                'WORDS' => self::WORDS[$word] ?? $word,
                'DZ' => str_replace('ځ', 'دز', $word),
                default => $word,
            };
        }, $text);
    }

    public static function style(string $type, string $feeling): string
    {
        $style = match ($type) {
            'poem' => 'slow poetry reading, natural pauses',
            'story' => 'natural storytelling',
            'podcast' => 'friendly conversation',
            'news' => 'clear, steady news reading',
        };
        return $style.', '.match ($feeling) {
            'calm' => 'calm and quiet',
            'warm' => 'warm and natural',
            'deep' => 'deeply emotional',
        };
    }
}
