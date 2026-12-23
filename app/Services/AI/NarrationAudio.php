<?php

namespace App\Services\AI;

use App\Models\GenerationJob;
use App\Models\MusicLabSong;
use App\Services\Narration;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;

final class NarrationAudio
{
    public function __construct(private PoemVoice $voice, private PoemMusic $music) {}

    public function render(GenerationJob $job, string $text): array
    {
        $options = $job->request_metadata['narration'];
        $language = $job->clip->language;
        $text = Narration::spoken($text, $language);
        $job->update(['request_metadata' => [...$job->request_metadata, 'narration_sent' => encrypt($text)]]);
        // Transient lab input. Member recordings must never appear in the Admin library.
        $recording = new MusicLabSong([
            'id' => $job->id, 'admin_id' => $job->user_id, 'language' => $language,
            'source' => $text, 'exposure_key' => hash('sha256', 'narration:'.$job->id),
        ]);
        $disk = Storage::disk(config('media.private_disk'));
        $base = "admin/music-lab/{$job->id}";
        try {
            $this->voice->generate($recording, [
                'lyrics' => $text, 'text_mode' => 'written', 'music' => 'none',
                'direction' => Narration::direction($language, $options['type'], $options['feeling']),
                'voice' => Narration::VOICES[$options['voice']], 'seconds' => $options['seconds'],
            ]);
            if ($recording->status !== 'ready') {
                throw new RuntimeException('Speech unavailable');
            }
            $file = $recording->storage_key;
            if ($options['music'] !== 'none') {
                $this->music->create($recording, $options['music'] === 'rubab'
                    ? 'Quiet instrumental rubab solo underneath spoken narration, no voices.'
                    : 'Soft instrumental accompaniment underneath spoken narration, no voices.');
                $file = $this->music->mix($recording, $file, $job->id, 'low')['storage_key'];
            }
            $convert = new Process(['/usr/bin/ffmpeg', '-nostdin', '-v', 'error', '-i', $disk->path($file),
                '-vn', '-codec:a', 'libmp3lame', '-b:a', '192k', '-f', 'mp3', 'pipe:1']);
            $convert->setTimeout(90)->mustRun();

            return ['bytes' => $convert->getOutput(), 'provider' => 'gemini_tts', 'status' => 'done'];
        } finally {
            $disk->delete(["$base.voice", "$base.wav", "$base.music.mp3", "$base.mix.wav"]);
        }
    }
}
