<?php

namespace App\Services;

use App\Services\Reels\LyricTiming;
use Symfony\Component\Process\Process;

class LineJoin
{
    // Ignore unrelated plan lyrics. Use the plan for identity and the local word evidence
    // for this written occurrence on both recordings. Never pick the nearest repeat.
    public static function locate(array $change,array $lines,string $plan,array $old,array $new,float $duration,?array $manual=null): array|string
    {
        $id=$change['index']+1;
        $a=$old[$id]??null;
        $b=$new[$id]??null;
        if (!$a || !$b || empty($a['words']) || empty($b['words'])) return 'place';
        if (max($a['start'],$b['start'])>=min($a['end'],$b['end'])) return 'timing';
        $before=0.; $after=$duration;
        foreach ([$old,$new] as $cues) {
            if (($id>1 && !isset($cues[$id-1]['end'])) ||
                (isset($lines[$id]) && !isset($cues[$id+1]['start']))) return 'place';
            if (isset($cues[$id-1])) $before=max($before,$cues[$id-1]['end']);
            if (isset($cues[$id+1])) $after=min($after,$cues[$id+1]['start']);
        }
        if ($manual) {
            [$x,$y]=$manual;
            if ($x<max($before,min($a['start'],$b['start'])-1.5) || $y>min($after,max($a['end'],$b['end'])+1.5) || $y<=$x || $y-$x>25) return 'place';
            foreach ([$a,$b] as $cue) {
                if ($cue['end']<$x || $cue['start']>$y) return 'place';
                foreach ($cue['words'] as $word) {
                    if (($x<$word['end'] && $x+.06>$word['start']) || ($y>$word['start'] && $y-.06<$word['end'])) return 'join';
                }
            }
            return ['bounds'=>[$before,$after],'manual'=>$manual];
        }
        $start=min($a['start'],$b['start']);
        $end=max($a['end'],$b['end']);
        if ($end-$start<.3 || $end-$start>25 || $start<$before || $end>$after) return 'place';
        $norm=static fn($s)=>preg_replace('/[^\pL\pN]/u','',mb_strtolower(LyricTiming::lineKey($s)));
        $wanted=array_map($norm,[$change['new'],$change['reading']??$change['new']]);
        $parts=[];
        $window=['words'=>array_map(static fn($w)=>[$w['start'],$w['end']],array_merge($a['words'],$b['words'])),
            'bounds'=>[$before,$after],'sing'=>[$start,$end],
            'common'=>[max($a['start'],$b['start']),min($a['end'],$b['end'])]];
        foreach (preg_split('/\R/u',$plan) as $s) {
            if (!preg_match('/^\s*\[(\d+):(\d+(?:\.\d+)?)(?:\s*[-–]\s*\d+:\d+(?:\.\d+)?)?\]\s*(.+)$/u',$s,$m)) continue;
            $t=60*$m[1]+$m[2];
            if ($t<$start-2 || $t>=$end) continue;
            $line=$norm($m[3]);
            if (!$line || strlen($line)>1024) continue;
            $parts[]=$line;
        }
        // One written line can occupy consecutive entries in the plan.
        $hits=0;
        foreach (array_keys($parts) as $i) {
            $line='';
            foreach (array_slice($parts,$i,3) as $piece) {
                $line.=$piece;
                $score=static fn($txt)=>1-levenshtein($line,$txt)/max(strlen($line),strlen($txt));
                $fit=max(array_map($score,$wanted));
                if ($fit<.72) continue;
                foreach ($lines as $k=>$other) {
                    if ($k!==$change['index'] && $score($norm($other['text']))>=$fit) return $window+['uncertain'=>true];
                }
                $hits++;
                break;
            }
        }
        return $window+['uncertain'=>$hits!==1];
    }

    public static function render(string $dir,string $base,array $donors,array $kept=[],?string $prior=null,?string $carry=null): array
    {
        $python=rtrim(config('reels.mms_runtime'),'/').'/venv/bin/python';
        $run=new Process([$python,resource_path('reels/line-join.py')],$dir,['PYTHONDONTWRITEBYTECODE'=>'1','OPENBLAS_NUM_THREADS'=>'1']);
        $run->setInput(json_encode(compact('base','donors','kept','prior','carry'),JSON_THROW_ON_ERROR))->setTimeout(75)->mustRun();
        return json_decode($run->getOutput(),true,flags:JSON_THROW_ON_ERROR);
    }

    public function times(string $path,string $dir,array $lines,string $language): array
    {
        // Isolate aligner outputs. A failed alignment must never reuse another take.
        $work=$dir.'/align-'.bin2hex(random_bytes(6));
        mkdir($work,0700);
        return app(\App\Services\Reels\ClipLyricTiming::class)->lineTimes($path,$work,$lines,$language);
    }

    public static function asset($clip,string $id): \App\Models\MediaAsset
    {
        return $clip->mediaAssets()->where('user_id',$clip->user_id)->where('type','song_audio')
            ->where('is_temp',false)->where('lifecycle_status','ready')->findOrFail($id);
    }

    public static function path($clip,string $id,string $hash): string
    {
        $path=app(MediaStorageService::class)->path(self::asset($clip,$id));
        if (!$hash || !is_file($path) || !hash_equals($hash,hash_file('sha256',$path))) {
            throw new \RuntimeException('Recording changed');
        }
        return $path;
    }

    // Historic native fixes used the child interaction. Walk the actual accepted
    // branch to its full provider source. Never send a mixed or corrected parent.
    public static function origin($clip,$audio,array $take,$source): array
    {
        if (isset($take['composition'])) {
            $mix=$take['composition'];
            self::path($clip,$mix['origin'],$mix['origin_hash']);
            return $mix;
        }
        $original=$audio;
        $seen=[];
        while (!isset($seen[$audio->id])) {
            $seen[$audio->id]=true;
            $prior=$clip->generationJobs()->where('user_id',$clip->user_id)
                ->where('job_class',\App\Jobs\SingLine::class)->where('status','done')
                ->where('request_metadata->studio_change->new',$audio->id)->first();
            if (!$prior) break;
            $audio=self::asset($clip,$prior->request_metadata['studio_change']['old']);
        }
        $root=SongTakes::snapshot($clip,$audio,$source);
        if (empty($root['native_sha256']) || !empty($root['local_mix']) ||
            ($root['edit']??null)!==($source->request_metadata['lyria_edit']??null)
            || !SongTakes::matchesAudio($root,$audio) || !SongTakes::matchesAudio($take,$original)) {
            throw new \RuntimeException('Unverified origin');
        }
        // A pre-upgrade accepted version is the immutable bed for audible history.
        return ['origin'=>$audio->id,'origin_hash'=>$root['native_sha256'],'edit'=>$root['edit'],'date'=>$root['date'],
            'words'=>SongTakes::editWords($clip,$root),'poem'=>$root['poem'],'bed'=>$original->id,
            'bed_hash'=>hash_file('sha256',app(MediaStorageService::class)->path($original)),'kept'=>[]];
    }

    public static function store($clip,string $file,string $extension,array &$written): array
    {
        $media=app(MediaStorageService::class);
        $key='audio/'.\Illuminate\Support\Str::uuid().'.'.$extension;
        $stream=fopen($file,'rb');
        try {
            if (!\Illuminate\Support\Facades\Storage::disk($media->writeDisk())->put($key,$stream,'private')) {
                throw new \RuntimeException('Write failed');
            }
        } finally { if (is_resource($stream)) fclose($stream); }
        $written[]=$key;
        $row=\App\Models\MediaAsset::create(['clip_id'=>$clip->id,'user_id'=>$clip->user_id,
            'is_primary'=>false,'is_temp'=>false,'type'=>'song_audio','mime_type'=>'application/octet-stream',
            'metadata'=>['line_material'=>true],...$media->canonicalAssetAttributes($clip,$key)]);
        return [$row->id,$row->checksum_sha256];
    }

    public static function carry($clip,array $take,array &$result,string $words): bool
    {
        $mix=$take['composition'];
        $dir=getenv('TMPDIR');
        if (!is_string($dir) || !is_file($dir.'/.active.lock')) throw new \RuntimeException('Missing workspace');
        $raw=$dir.'/provider.mp3';
        $bytes=app(AudioValidationService::class)->decode($result['audio_data']);
        if (!$bytes || file_put_contents($raw,$bytes)!==strlen($bytes)) throw new \RuntimeException('Missing audio');
        $prior=self::path($clip,...$mix['archive']);
        $bed=self::path($clip,$mix['bed'],$mix['bed_hash']);
        $out=self::render($dir,$raw,[],$mix['kept'],$prior,$bed);
        if (empty($out['carried'])) return false;
        $mix['edit']=$result['lyria_edit'];
        $mix['date']=time();
        $mix['words']=$mix['words'].substr($words,strlen($take['words']));
        $result['line_mix']=['composition'=>$mix,'line_readings'=>$take['line_readings']??[]];
        $result['audio_data']=base64_encode(file_get_contents($dir.'/take.mp3'));
        return true;
    }

    public static function carriedMetadata($clip,array $carry,string $hash): array
    {
        $mix=$carry['composition'];
        $dir=getenv('TMPDIR');
        $keys=[];
        try {
            [$mix['origin'],$mix['origin_hash']]=self::store($clip,$dir.'/provider.mp3','mp3',$keys);
            $mix['bed']=$mix['origin'];
            $mix['bed_hash']=$mix['origin_hash'];
            $mix['archive']=self::store($clip,$dir.'/lines.pcm','pcm',$keys);
        } catch (\Throwable $e) {
            if ($keys) \Illuminate\Support\Facades\Storage::disk(app(MediaStorageService::class)->writeDisk())->delete($keys);
            throw $e;
        }
        return ['joined'=>true,'joined_sha256'=>$hash,'line_mix'=>encrypt([
            'composition'=>$mix,'line_readings'=>$carry['line_readings']])];
    }
}
