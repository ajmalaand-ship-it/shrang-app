<?php

namespace App\Services\Reels;

use Symfony\Component\Process\Process;

final class ReelEnding
{
    public static function probe(string $audio): array
    {
        $probe = new Process(['/usr/bin/ffprobe', '-v', 'error', '-show_entries', 'format=duration',
            '-of', 'default=noprint_wrappers=1:nokey=1', $audio]);
        $probe->setTimeout(10)->mustRun();
        $duration = (float) trim($probe->getOutput());
        if (! is_finite($duration) || $duration <= 0) {
            throw new \RuntimeException('Reel audio duration is unavailable.');
        }

        $detect = new Process(['/usr/bin/ffmpeg', '-hide_banner', '-nostdin', '-nostats', '-i', $audio,
            '-map', '0:a:0', '-af', 'silencedetect=n=-50dB:d=0.1', '-f', 'null', '-']);
        $detect->setTimeout(15)->mustRun();
        preg_match_all('/silence_end: ([\d.]+) \| silence_duration: ([\d.]+)/', $detect->getErrorOutput(), $silences, PREG_SET_ORDER);
        $last = end($silences);
        $audibleEnd = $last && (float) $last[1] >= $duration - 0.04
            ? max(0.0, (float) $last[1] - (float) $last[2])
            : $duration;

        return [$duration, $audibleEnd];
    }

    public static function plan(float $audibleEnd, array $cues, bool $showCard, bool $untrackedLyrics = false): array
    {
        // Alignment protects low-volume final syllables from the silence threshold.
        $lastLyric = $cues ? max(array_column($cues, 'end')) : 0.0;
        $audibleEnd = max($audibleEnd, $lastLyric);
        $duration = $audibleEnd + 0.5;
        $card = $showCard ? max(0.0, $audibleEnd - 4, $lastLyric, $untrackedLyrics ? $audibleEnd : 0.0) : null;
        $video = '';
        if ($card !== null) {
            $video = sprintf(
                ';movie=end-card.png,loop=-1:1:0,settb=1/30,setpts=N,format=rgba,fade=t=in:st=%.6F:d=0.25:alpha=1[ending-card];'.
                '[reel-main][ending-card]overlay=0:0[reel-ending]',
                $card
            );
        }
        $video .= sprintf('%sfade=t=out:st=%.6F:d=0.25[v]',
            $card === null ? ';[reel-main]' : ';[reel-ending]', $duration - 0.25);

        return [
            'duration' => $duration,
            'card_start' => $card,
            'video' => $video,
            'audio' => sprintf('apad,afade=t=out:st=%.6F:d=0.25', max(0, $audibleEnd - 0.25, $lastLyric)),
        ];
    }
}
