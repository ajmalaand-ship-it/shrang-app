<?php

namespace App\Services;

use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Services\AI\LyriaModeResolver;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

final class SongLengthResolver
{
    public function forAudio(MediaAsset $audio): ?int
    {
        if ($audio->type !== 'song_audio') {
            return null;
        }
        $job = $audio->generation_job_id ? GenerationJob::find($audio->generation_job_id) : null;
        $metadata = $job?->request_metadata ?? [];
        $duration = (int) ($metadata['requested_duration'] ?? 0);
        if (in_array($duration, SongControls::LENGTHS, true)) {
            return $duration;
        }
        if (isset($metadata['mode']) && in_array($metadata['mode'], array_values(LyriaModeResolver::SONG_LENGTH_MODES), true)) {
            return (int) array_search($metadata['mode'], LyriaModeResolver::SONG_LENGTH_MODES, true);
        }
        foreach (array_reverse($metadata['music_generation_attempts'] ?? []) as $trace) {
            $duration = (int) ($trace['duration_requested_seconds'] ?? 0);
            if (in_array($duration, SongControls::LENGTHS, true)) {
                return $duration;
            }
        }
        $seconds = (float) $audio->duration_seconds;
        if ($seconds <= 0) {
            try {
                $path = Storage::disk($audio->storage_disk)->path($audio->storage_key);
                $probe = new Process(['/usr/bin/ffprobe', '-v', 'error', '-show_entries', 'format=duration', '-of', 'default=noprint_wrappers=1:nokey=1', $path]);
                $probe->setTimeout(5);
                $probe->run();
                $seconds = $probe->isSuccessful() ? (float) trim($probe->getOutput()) : 0;
            } catch (\Throwable) {
                $seconds = 0;
            }
        }

        return $seconds > 0 ? ($seconds <= 40 ? 30 : ($seconds <= 120 ? 60 : 180)) : null;
    }
}
