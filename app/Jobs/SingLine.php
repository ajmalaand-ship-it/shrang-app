<?php

namespace App\Jobs;

use App\Models\Clip;
use App\Models\MediaAsset;
use App\Services\AI\LyriaProvider;
use App\Services\AudioValidationService;
use App\Services\GenerationTemporaryStorage;
use App\Services\MediaStorageService;
use App\Services\OwnerSongs;
use App\Services\Reels\ClipLyricTiming;
use App\Services\Reels\LyricTiming;
use App\Services\SongTakes;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

final class SingLine implements ShouldQueue, ShouldBeEncrypted
{
    use Dispatchable, Queueable;

    public int $tries = 1;
    public int $timeout = 580;
    public bool $failOnTimeout = true;

    public function __construct(private string $user, private string $clip, private string $audio,
        private string $token, private int $index, private string $words, private ?string $editJob = null) {}

    public function handle(LyriaProvider $provider, ClipLyricTiming $timing, AudioValidationService $validation,
        MediaStorageService $media, GenerationTemporaryStorage $storage): void
    {
        if ($this->editJob ?? null) {
            app(\App\Services\LineChanges::class)->run($this->editJob,$this);
            return;
        }
        $workspace = $storage->begin($this->token);
        try {
            $clip = Clip::where('user_id',$this->user)->findOrFail($this->clip);
            $audio = SongTakes::primary($clip);
            $job = $clip->generationJobs()->findOrFail($audio->generation_job_id);
            if ($audio->id !== $this->audio || !$this->pending($job->request_metadata['line_fix'] ?? [])) {
                return;
            }
            abort_unless(OwnerSongs::enabled($job->user, OwnerSongs::FIX) && !$clip->filesUnavailable()
                && $clip->moderation_status === 'active' && $clip->status === 'ready', 403);
            $snapshot = SongTakes::snapshot($clip, $audio, $job);
            $previous = SongTakes::interaction($snapshot);
            abort_unless($previous,404);
            $lines = LyricTiming::lines($snapshot['words']);
            $original = $media->path($audio);
            $duration = $validation->probeMp3($original)['duration_seconds'];
            $dir = $workspace->directory;
            $changes = array_map('trim',preg_split('/\R/u',$this->words));
            $span = $timing->section($original,$dir,$lines,$clip->language,$this->index,$duration,$this->index+count($changes)-1);
            $snapshot['poem'] = $this->replace($snapshot['poem'], $lines);
            $snapshot['words'] = $this->replace($snapshot['words'], $lines);
            foreach ($changes as $offset=>$word) $lines[$this->index+$offset]['text'] = $word;
            $passage = array_slice($lines,$span['first'],$span['last']-$span['first']+1);
            $text = OwnerSongs::readings(implode("\n",array_column($passage,'text')), $clip->language,
                $clip->ai_metadata['owner_pronounce'] ?? true, $this->user, $job->request_metadata['requested_duration'] ?? 180, admin: $clip->language === 'ps' && $job->user?->isAdmin());
            $result = $provider->fixLine($this->token, $previous, (int) round($duration), $span['start'], $span['end'], $text, $this->user);
            $snapshot['edit'] = $result['lyria_edit'] ?? null;
            $snapshot['date'] = now()->timestamp;
            $bytes = $validation->decode($result['audio_data'] ?? '');
            if (!$bytes || !SongTakes::interaction($snapshot)) {
                throw new \RuntimeException('No usable edit');
            }
            file_put_contents("$dir/edited.mp3",$bytes);
            $length = $validation->probeMp3("$dir/edited.mp3")['duration_seconds'] ?? 0;
            if (abs($length - $duration) > 2 || $length < $span['end'] - 0.1) {
                throw new \RuntimeException('Invalid timing');
            }
            $this->splice($original,$dir,$span['start'],$span['end']);
            $probe = $validation->probeMp3("$dir/take.mp3");
            if (!$probe || abs($probe['duration_seconds'] - $duration) > 0.2) {
                throw new \RuntimeException('Invalid recording');
            }
            SongTakes::write($this->user,$this->clip,$this->audio,function ($clip,$audio,$job,$state) use ($snapshot,$span,$media,$probe,$dir) {
                if (!$this->pending($state)) {
                    return $state;
                }
                $path = 'audio/'.\Illuminate\Support\Str::uuid().'.mp3';
                $disk = Storage::disk($media->writeDisk());
                if (!$disk->put($path,file_get_contents("$dir/take.mp3"),'private')) {
                    throw new \RuntimeException('Storage unavailable');
                }
                try {
                    $candidate = MediaAsset::create([
                        'user_id'=>$this->user,'clip_id'=>$this->clip,'type'=>'song_audio','mime_type'=>'audio/mpeg',
                        'is_primary'=>false,'is_temp'=>false,'duration_seconds'=>(int)round($probe['duration_seconds']),
                        'metadata'=>['take'=>Crypt::encrypt($snapshot)], ...$media->canonicalAssetAttributes($clip,$path),
                    ]);
                } catch (\Throwable $error) {
                    $disk->delete($path);
                    throw $error;
                }
                return array_replace($state, $span, ['status'=>'ready','candidate'=>$candidate->id]);
            });
        } catch (\Throwable $error) {
            $this->failed($error);
        } finally {
            $workspace->close();
        }
    }

    private function pending(array $state): bool
    {
        return ($state['token'] ?? '') === $this->token && ($state['status'] ?? '') === 'working';
    }

    private function replace(string $text, array $lines): string
    {
        $parts = preg_split('/(\R)/u',$text,-1,PREG_SPLIT_DELIM_CAPTURE);
        $original = array_map('trim',$parts);
        foreach (preg_split('/\R/u',$this->words) as $offset=>$word) {
            $index = $this->index + $offset;
            $old = $lines[$index]['text'];
            $nth = array_count_values(array_column(array_slice($lines,0,$index+1),'text'))[$old];
            $matches = array_keys($original, $old, true);
            // A repeated chorus may exist only in the singing copy.
            if (isset($matches[$nth-1])) $parts[$matches[$nth-1]] = trim($word);
        }

        return implode('', $parts);
    }

    // Use the original everywhere except the selected passage. Crossfade just inside both boundaries.
    // One encode per response even when the same line is sung many times.
    public function spliceTargets(string $original, string $dir, array $targets): void
    {
        if (count($targets) === 1) {
            $this->splice($original,$dir,$targets[0]['start'],$targets[0]['end']);
            return;
        }
        $filters = [];
        $from = 0;
        foreach ($targets as $i=>$target) {
            $start = $target['start'];
            $end = $target['end'];
            $until = $start + .03;
            $filters[] = "[0:a]atrim=start=$from:end=$until,asetpts=PTS-STARTPTS[base$i]";
            $filters[] = "[1:a]atrim=start=$start:end=$end,asetpts=PTS-STARTPTS[patch$i]";
            if ($i) $filters[] = '[mix'.($i-1)."][base$i]acrossfade=d=0.03[join$i]";
            $head = $i ? "[join$i]" : '[base0]';
            $filters[] = $head."[patch$i]acrossfade=d=0.03[mix$i]";
            $from = $end - .03;
        }
        $filters[] = "[0:a]atrim=start=$from,asetpts=PTS-STARTPTS[tail]";
        $filters[] = "[mix$i][tail]acrossfade=d=0.03";
        (new Process(['/usr/bin/ffmpeg','-nostdin','-v','error','-i',$original,'-i',"$dir/edited.mp3",
            '-filter_complex',implode(';',$filters),'-c:a','libmp3lame','-q:a','1',"$dir/take.mp3"]))->setTimeout(60)->mustRun();
    }

    public function splice(string $original, string $dir, float $start, float $end): void
    {
        $out = $end - 0.03;
        $in = $start + 0.03;
        $filter = "[0:a]atrim=end=$in,asetpts=PTS-STARTPTS[head];"
            ."[1:a]atrim=start=$start:end=$end,asetpts=PTS-STARTPTS[patch];"
            ."[0:a]atrim=start=$out,asetpts=PTS-STARTPTS[tail];"
            .'[head][patch]acrossfade=d=0.03[middle];[middle][tail]acrossfade=d=0.03';
        (new Process(['/usr/bin/ffmpeg','-nostdin','-v','error','-i',$original,'-i',"$dir/edited.mp3",
            '-filter_complex',$filter,'-c:a','libmp3lame','-q:a','1',"$dir/take.mp3"]))->setTimeout(60)->mustRun();
    }

    public function failed(?\Throwable $error): void
    {
        if ($this->editJob ?? null) {
            app(\App\Services\GenerationTerminalService::class)->failOrDefer($this->editJob,'queue_attempts_exhausted');
            return;
        }
        rescue(fn () => SongTakes::write($this->user,$this->clip,$this->audio,fn ($clip,$audio,$job,$state) =>
            $this->pending($state) ? array_replace($state,['status'=>'failed']) : $state), report:false);
    }
}
