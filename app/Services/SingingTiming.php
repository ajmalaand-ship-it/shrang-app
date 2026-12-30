<?php

namespace App\Services;

use App\Models\{Clip, MediaAsset};
use App\Services\AI\{AIUsageTracker, GeminiLyricsProvider};
use App\Services\Reels\LyricTiming;
use Illuminate\Support\Facades\{Cache, DB, File, Process};
use Symfony\Component\Process\Process as Command;

final class SingingTiming
{
    public static function complete(array $lines, array $cues): bool
    {
        $end = 0;
        foreach ($cues as $cue) {
            if ($cue['start'] < $end || $cue['end'] <= $cue['start']) return false;
            $end = $cue['end'];
        }
        return $lines && !array_diff(array_column($lines,'id'), array_column($cues,'line_id'));
    }

    public function prepare(Clip $clip, MediaAsset $audio, MediaAsset $backing, array $lines,
        string $signature, array $known, MediaStorageService $storage): array
    {
        return Cache::lock('sing-timing:'.$clip->id, 210)->block(3, function () use (
            $clip,$audio,$backing,$lines,$signature,$known,$storage
        ) {
            $saved = $clip->refresh()->ai_metadata['sing_timing'] ?? [];
            if (($saved['signature'] ?? null) === $signature && ($saved['track'] ?? null) === $backing->id
                && self::complete($lines,$saved['cues'] ?? [])) {
                return $saved['cues'];
            }
            $path = $storage->path($audio);
            if (!$lines || !$this->synchronized($path,$storage->path($backing))) return [];
            $cues = ($saved['signature'] ?? null) === $signature ? $saved['cues'] : $known;
            if (!self::complete($lines,$cues)) {
                $cues = $this->align($clip,$audio,$path,$lines,$cues);
            }
            if (!self::complete($lines,$cues)) return [];
            $track = $backing->id;
            $cues = array_map(fn($cue)=>array_intersect_key($cue,array_flip(['line_id','start','end'])), $cues);
            DB::transaction(function () use ($clip,$audio,$signature,$track,$cues) {
                AccountWriteGuard::lock($clip->user_id);
                $current = Clip::where('user_id',$clip->user_id)->lockForUpdate()->findOrFail($clip->id);
                abort_unless($current->status === 'ready' && $current->moderation_status === 'active'
                    && !$current->filesUnavailable() && SongTakes::primary($current)->is($audio),409);
                $current->update(['ai_metadata'=>[...($current->ai_metadata ?? []),
                    'sing_timing'=>compact('signature','track','cues')]]);
            });
            return $cues;
        });
    }

    // The separated track must retain the original waveform at zero lag throughout.
    private function synchronized(string $original, string $music): bool
    {
        $samples = static function ($path) {
            $cmd = new Command(['/usr/bin/ffmpeg','-v','error','-nostdin','-i',$path,
                '-vn','-ac','1','-ar','1000','-f','s16le','pipe:1']);
            return $cmd->setTimeout(12)->mustRun()->getOutput();
        };
        $a = $samples($original);
        $b = $samples($music);
        if (abs(strlen($a)-strlen($b)) > 160) return false;
        $checked = 0;
        for ($i=0; $i<min(strlen($a),strlen($b)); $i+=30000) {
            $x = unpack('v*',substr($a,$i,30000));
            $y = unpack('v*',substr($b,$i,30000));
            $xx = $yy = $xy = 0;
            foreach ($x as $j=>$u) {
                if (!isset($y[$j])) break;
                $v = $y[$j];
                if ($u >= 32768) $u -= 65536;
                if ($v >= 32768) $v -= 65536;
                $xx += $u*$u;
                $yy += $v*$v;
                $xy += $u*$v;
            }
            if ($yy < count($y)*100) continue;
            if (!$xx || $xy < .25*sqrt($xx*$yy)) return false;
            $checked++;
        }
        return $checked > 0;
    }

    private function align(Clip $clip, MediaAsset $audio, string $path, array $lines, array $known): array
    {
        $dir = storage_path('app/runtime-temp/sing-'.bin2hex(random_bytes(16)));
        File::ensureDirectoryExists($dir,0700);
        try {
            $wave = $dir.'/align.wav';
            (new Command(['/usr/bin/ffmpeg','-v','error','-nostdin','-i',$path,'-vn',
                '-ac','1','-ar','16000','-c:a','pcm_s16le',$wave]))->setTimeout(12)->mustRun();
            $duration = (float)$audio->duration_seconds;
            if (!$known) {
                $model = app(AdminSettingsService::class)->get('lyrics_model','gemini-flash-latest');
                $started = hrtime(true);
                $result = app(GeminiLyricsProvider::class)->alignKnownLyrics($wave,$lines,$model,$duration,65);
                if ($result['request_sent'] ?? true) {
                    app(AIUsageTracker::class)->track([
                        'user_id'=>$clip->user_id,'generation_job_id'=>$audio->generation_job_id,
                        'provider'=>'gemini','model'=>$model,'capability'=>'lyrics','attempt_number'=>1,
                        'latency_ms'=>(int)round((hrtime(true)-$started)/1000000),
                        ...array_intersect_key($result,array_flip(['status','finish_reason','error_code',
                            'prompt_tokens','output_tokens','thinking_tokens'])),
                    ]);
                }
                $segments = $result['segments'] ?? [];
                $cues = LyricTiming::merge($lines,$segments,[],$duration);
                if (self::complete($lines,$cues)) return $cues;
            }

            // Same local word aligner used by reels for missing lines.
            $runtime = rtrim(config('reels.mms_runtime'),'/');
            file_put_contents($dir.'/input.json',json_encode(['lines'=>$lines,'language'=>$clip->language],JSON_THROW_ON_ERROR));
            $process = Process::env(['PYTHONDONTWRITEBYTECODE'=>'1','TMPDIR'=>$dir])->quietly()->timeout(85)
                ->run([$runtime.'/venv/bin/python',resource_path('reels/mms-align.py'),
                    $runtime,$wave,$dir.'/input.json',$dir.'/output.json']);
            if (!$process->successful()) return [];
            $local = json_decode(file_get_contents($dir.'/output.json'),true,512,JSON_THROW_ON_ERROR);
            // Mixing partial time axes can light two lines at once.
            $merged = LyricTiming::merge($lines,$segments ?? [],$local,$duration);
            if (self::complete($lines,$merged)) return $merged;
            if (count(array_unique(array_column($segments ?? [],'line_id'))) < count($segments ?? [])) return [];
            return LyricTiming::merge($lines,[],$local,$duration);
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
