<?php

namespace App\Services\Pashto;

final class SingingPipeline
{
    public const MODEL = 'lyria-3.5';

    public function __construct(private readonly Harakat $harakat) {}

    public static function applies(string $language, int $seconds): bool
    {
        return $language === 'ps' && in_array($seconds, [60, 180], true);
    }

    public function prepare(string $original, int $seconds, string $style, ?string $voice, array $context): array
    {
        $marking = $this->harakat->apply(Clean::apply($original), $context);
        $lyrics = SongShape::apply(SingingLetters::apply($marking['text']), $seconds);
        unset($marking['text']);

        return [
            'original' => $original, 'lyrics' => $lyrics,
            'prompt' => Prompt::build($lyrics, $seconds, $style, $voice),
            'marking' => $marking,
        ];
    }
}
