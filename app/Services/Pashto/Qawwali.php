<?php

namespace App\Services\Pashto;

use App\Models\GenerationJob;
use App\Models\User;
use App\Services\MusicGuide;
use App\Services\Reels\LyricTiming;
use App\Services\SongControls;
use App\Services\SongVoices;

final class Qawwali
{
    public static function lengths(?User $user): array
    {
        if (!$user?->isAdmin()) return [];
        $controls = app(SongControls::class);
        $lengths = OpenMusic::mangayLengths($user);
        if ($controls->useFour('ps', 30, true, false) && $controls->available('ps', 30, true)) {
            array_unshift($lengths, 30);
        }
        return $lengths;
    }

    public static function seconds(string $source): int
    {
        $poem = implode(' ', array_column(LyricTiming::lines($source), 'text'));
        $words = preg_match_all('/[\p{L}\p{N}][\p{L}\p{M}\p{N}\x{200c}]*/u', $poem);
        return min(300, 30 + (int) ceil($words / 0.8));
    }

    public static function prompt(string $lyrics, string $voice, string $sound, int $seconds): string
    {
        $lead = match (SongVoices::normalize($voice)) {
            'female' => 'Strong female lead; a big choir repeats the refrain.',
            'duet' => 'Male and female lead; a big choir repeats the refrain.',
            default => "Strong, high male lead; a big men's choir repeats the refrain.",
        };
        return ($sound === '' ? '' : $sound."\n")
            .'Pashto qawwali party. Opens with a complete, slow alap "aaa", sung two or three times over harmonium. '
            ."Then tabla and hand claps. $lead In the style of this recording. About $seconds seconds.\nLyrics:\n".$lyrics;
    }

    public static function send(GenerationJob $job, array &$params, int $seconds, callable $send): array
    {
        while (isset($params['music_reference'])) {
            $result = $send();
            if (($result['error'] ?? null) !== 'reference_refused') return $result;
            $meta = $job->request_metadata;
            $meta['guide_refused'][] = $meta['music_library']['id'];
            $meta['music_library']['reason'] = 'declined';
            $job->update(['request_metadata' => $meta]);
            $params = app(MusicGuide::class)->prepare($job, OpenMusic::QAWWALI, $seconds, false, $params, true);
            $params['provider_retry_number'] = count($meta['guide_refused']) + 1;
        }
        return $result ?? ['status'=>'error', 'error'=>'missing_recording'];
    }
}
