<?php

namespace App\Services\Pashto;

use App\Services\PromptService;
use App\Services\SongVoices;

final class Prompt
{
    public static function build(string $lyrics, int $seconds, string $style, ?string $voice, ?string $intro = null, string $creativeDirection = '', bool $ghazal = false): string
    {
        $style = preg_replace('/[\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+|\b(?:Hindi|Arabic|Urdu|Persian)\b/iu', ' ', $style);
        $style = trim($style ?? '');
        $direction = "Create a song of about {$seconds} seconds in the musical tradition of the Pashto region."
            .' Music style: '.($style !== '' ? $style : 'traditional Pashto folk, rubab, tabla').'.';
        $voice = SongVoices::normalize($voice);
        $direction .= match ($voice) {
            'male' => ' Use one male singer only.',
            'female' => ' Use one female singer only.',
            default => isset(SongVoices::PROMPTS[$voice]) ? ' '.SongVoices::PROMPTS[$voice] : '',
        };
        $direction .= ' Use native Pashto singing with clear Pashto diction.';
        if ($ghazal && $seconds === 180) {
            $direction .= ' Sing the supplied Pashto words exactly as marked. Leave section labels unsung.';
        } else {
            $direction .=' Sing the lyrics exactly as written, word for word, in the given order.'
                .' Follow the written sections. Use only instrumental playing for the intro, breaks and outro when present.'
                .' Only sing the supplied words.';
        }

        $introLine = $intro === null ? '' : $intro."\n";

        return $direction."\n\n".PromptService::creativeDirectionLine($creativeDirection).$introLine."Lyrics:\n".$lyrics;
    }
}
