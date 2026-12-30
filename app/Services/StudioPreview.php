<?php

namespace App\Services;

use App\Models\{Clip,GenerationJob,MediaAsset};
use App\Services\Reels\{ClipLyricTiming,LyricTiming};
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

final class StudioPreview
{
    public const STEMS = ['instrumental','vocals','isolate'];
    public const INSTRUMENTS = ['add','remove','swap'];
    public const CUTS = ['start_voice','fade'];

    public static function enabled(Clip $clip): bool
    {
        return auth()->user()?->isAdmin() && StudioAccess::enabled(auth()->user()) && StudioChange::enabled($clip);
    }

    public static function timeline(string $plan,string $words,float $seconds,string $style): array
    {
        // Start-only section labels end at the next timed entry. Never infer a chorus from repeated words.
        $rows=preg_split('/\R/u',$plan);
        $next=$seconds;
        for ($i=count($rows)-1;$i>=0;--$i) {
            if (!preg_match('/^\s*\[?(\d+):([0-5]\d(?:\.\d+)?)(.*)$/u',$rows[$i],$stamp)) continue;
            $start=60*$stamp[1]+$stamp[2];
            if (preg_match('/^\]?\s+([^–-].*)$/u',$stamp[3],$label) && $start<$next && $next<=$seconds) {
                $rows[$i]=sprintf('[%s:%s - %d:%06.3f] %s',$stamp[1],$stamp[2],floor($next/60),fmod($next,60),$label[1]);
            }
            $next=$start;
        }
        $plan=implode("\n",$rows);
        $lines=LyricTiming::lines($words);
        $cues=$lines ? ClipLyricTiming::sungLines($lines,$plan,$seconds) : [];
        $sections=[];
        $labels=['beginning'=>'intro(?:duction)?|opening','break'=>'instrumental(?: break| interlude)?|interlude|music break',
            'chorus'=>'chorus|refrain','ending'=>'outro|ending|coda'];
        foreach (preg_split('/\R/u',$plan) as $line) {
            if (!preg_match('/^\s*\[?(\d+):([0-5]\d(?:\.\d+)?)\s*(?:-|–|-->)\s*(\d+):([0-5]\d(?:\.\d+)?)\]?\s+\[?(.+)$/u',$line,$m)) continue;
            $a=60*$m[1]+$m[2]; $b=60*$m[3]+$m[4];
            if ($b<=$a || $b>$seconds+.5) continue;
            foreach ($labels as $key=>$pattern) {
                if ($key==='chorus' && str_contains($style,'tappa')) continue;
                if (preg_match('/^(?:'.$pattern.')(?:\s*\d+)?(?:\]|:|$|\s+[-–])/iu',trim($m[5]))) {
                    $sections[$key]??=[$a,min($seconds,$b)];
                }
            }
        }
        if ($cues) {
            if ($cues[0]['start']>=1) $sections['beginning']??=[0,$cues[0]['start']];
            $end=end($cues)['end'];
            if ($seconds-$end>=1) $sections['ending']??=[$end,$seconds];
        }
        return compact('sections','cues');
    }

    public static function tools(Clip $clip, MediaAsset $audio,array $options): array
    {
        $job=$clip->generationJobs()->find($audio->generation_job_id);
        if (!$job) return ['reason'=>'older'];
        $take=SongTakes::snapshot($clip,$audio,$job);
        $plan=rescue(fn()=>decrypt($take['edit'])['plan']??'','',false);
        $style=$job->request_metadata['style']??'';
        if (!$style && $clip->language==='ps' && \App\Services\Pashto\SongShape::tappaPairs($take['poem'])) $style='tappa';
        $time=self::timeline((string)$plan,$take['words'],(float)$audio->duration_seconds,$style);
        $cache=$clip->ai_metadata['reel_lyric_timing_v1']??[];
        if (!empty($cache['signature']) && !empty($cache['mms']) && SongTakes::matchesAudio($take,$audio)) {
            $path=app(MediaStorageService::class)->path($audio);
            $duration=app(AudioValidationService::class)->probeMp3($path)['duration_seconds']??0;
            $lines=LyricTiming::lines($take['words']);
            $signature=hash('sha256',json_encode([$audio->id,$clip->language,$lines,round($duration,3)],JSON_THROW_ON_ERROR));
            if ($duration && hash_equals($signature,$cache['signature'])) {
                $cues=LyricTiming::merge($lines,$cache['gemini']??[],$cache['mms'],$duration,0);
                if (SingingTiming::complete($lines,$cues)) {
                    $time['cues']=$cues;
                    if ($cues[0]['start']>=1) $time['sections']['beginning']=[0,$cues[0]['start']];
                    if ($duration-end($cues)['end']>=1) $time['sections']['ending']=[end($cues)['end'],$duration];
                }
            }
        }
        if (!empty($take['timeline'])) $time['cues']=$take['timeline'];
        $time['words']=array_column(LyricTiming::lines($take['words']),'text','id');
        if (!empty($take['joined']) || !empty($take['local_mix'])) return ['reason'=>'incompatible',...$time];
        if (!isset($options['groups'])) return $options+$time;
        $groups=$options['groups'];
        $parts=array_values(array_intersect(SongChanges::GROUPS['part'],array_keys($time['sections'])));
        $groups['part']=array_values(array_filter($parts,fn($key)=>app(SongControls::class)->permits($key,true)));
        if (in_array('extend_ending',$groups['longer']??[],true)) $groups['longer'][]='prepend';
        if (!trim($options['missing'])) $groups['longer']=array_values(array_diff($groups['longer']??[],['omitted']));
        $groups['instruments']=array_values(array_intersect(self::INSTRUMENTS,$groups['music']??[]));
        $groups['music']=in_array('style',$groups['music']??[],true) ? ['style'] : [];
        $instruments=['piano','guitar','violin','flute','drums','bass','cello','saxophone','trumpet','harp','accordion','synthesizer'];
        if (in_array($clip->language,['ps','fa_af','fa_ir','ur','hi','ar'])) {
            $instruments=[...['rubab','tabla','sitar','mangay','harmonium','dhol','oud','ney','santoor'],...$instruments];
        }
        preg_match_all('/\b('.implode('|',$instruments).')\b/i',$plan,$m);
        $known=array_unique(array_map('strtolower',$m[1]));
        $styles=app(PromptService::class)->createChoices($clip->language);
        $simple=array_intersect_key($styles,array_flip(['romantic','soft_pop','pop','folk','acoustic','cinematic','traditional','sad','happy','modern_pop','dance','rock','jazz','ballad']));
        return [...$options,...$time,'groups'=>array_filter($groups),'styles'=>$simple,
            'instruments'=>array_values(array_unique([...$known,...$instruments]))];
    }

    public static function validate(Request $r,Clip $clip,MediaAsset $audio,array $options): array
    {
        abort_unless(self::enabled($clip),403);
        $tools=self::tools($clip,$audio,$options);
        $action=$r->input('song_change');
        $invalid=static fn()=>throw ValidationException::withMessages(['song_change'=>__('ui.create_v2.option_unavailable')]);
        if (!is_string($action) || !in_array($action,array_merge(...array_values($tools['groups']??[])),true)
            || $audio->id!==$r->input('audio')) $invalid();
        $fields=$r->validate(['detail'=>'nullable|string|max:5000','direction'=>'nullable|string|max:32',
            'target'=>'nullable|integer|min:1|max:300','other'=>'nullable|string|max:45','quoted_cost'=>'required|integer|min:0']);
        $detail=trim($fields['detail']??'');
        $mode=$fields['direction']??'';
        $seconds=(int)$audio->duration_seconds;
        if (!isset($tools['sections'][$action]) && $action!=='style' && $mode!=='') $invalid();
        $price=$tools['price'];
        $range=null;
        $target=$seconds;
        if (in_array($action,$tools['groups']['longer']??[],true)) {
            $target=(int)($fields['target']??0);
            if ($target<=$seconds || $target>300) $invalid();
            if ($action==='omitted') $detail=$tools['missing'];
            if (in_array($action,['omitted','lines']) && !preg_match('/\pL/u',$detail)) $invalid();
        } elseif (isset($tools['sections'][$action])) {
            $range=$tools['sections'][$action];
            if (in_array($mode,self::CUTS,true)) {
                if (($mode==='start_voice' && ($action!=='beginning'||empty($tools['cues'])||$tools['cues'][0]['start']<1))
                    || ($mode==='fade' && $action!=='ending')) $invalid();
                $price=0;
            } elseif (!in_array($mode,['soft','strong','different','custom'],true)) $invalid();
        } elseif ($action==='style') {
            if (!in_array($mode,['soft','lively','custom','style'],true)) $invalid();
            if ($mode==='style' && !isset($tools['styles'][$detail])) $invalid();
        } elseif (in_array($action,[...self::INSTRUMENTS,'isolate'],true)) {
            $valid=static fn($s)=>preg_match('/^[\pL\pM][\pL\pM\x{200C} -]{0,44}$/uD',$s) && !preg_match('/\b(and|or|with|then|plus|und|et|y|و|او|اور)\b/iu',$s);
            if (!$valid($detail)) $invalid();
            if ($action==='swap') {
                $other=trim($fields['other']??'');
                if (!$valid($other) || mb_strtolower($detail)===mb_strtolower($other)) $invalid();
                $detail.=' → '.$other;
            }
        }
        if ($mode==='custom' && ($detail==='' || mb_strlen($detail)>500)) $invalid();
        if ((int)$fields['quoted_cost']!==$price) throw ValidationException::withMessages(['credits'=>__('ui.pricing_live.changed')]);
        return ['song_change'=>$action,'direction'=>$mode,'target'=>$target,'range'=>$range,'detail'=>$detail,
            'audio'=>$audio->id,'quoted_cost'=>$price,'studio_preview'=>true];
    }

    public static function instruction(array $input,string $task,int $seconds): string
    {
        $mode=$input['direction'];
        $action=$input['song_change'];
        $extra=$input['target']-$seconds;
        if (in_array($action,self::STEMS,true)) return $task.' Preserve duration and timing exactly.';
        if ($action==='prepend') return "Prepend a {$extra}-second instrumental opening before 0:00. Keep the entire original recording intact after it.";
        if ($extra>0) return "Extend the end by {$extra} seconds to {$input['target']} seconds total. Preserve all original audio. ".$task;
        $direction=match($mode) {
            'soft'=>'Make it softer.', 'strong'=>'Make it stronger.', 'lively'=>'Make it livelier.',
            'different'=>'Use different instrumentation.', 'custom'=>$input['detail'],default=>$task,
        };
        if ($input['range']) {
            [$a,$b]=$input['range'];
            $direction='Edit only '.gmdate('i:s',(int)$a).' to '.gmdate('i:s',(int)ceil($b)).' ('.$action.'). '.$direction;
        }
        return 'Return the full recording with identical length, word order, vocal timing and lyrics. Keep all unrelated audio unchanged. '
            .($action==='style'||$input['range']?$direction:$task);
    }

    public static function checkPlan(string $words,string $plan): bool
    {
        $allowed=[];
        foreach (LyricTiming::lines($words) as $line) $allowed[LyricTiming::lineKey($line['text'])]=true;
        $seen=false;
        foreach (preg_split('/\R/u',$plan) as $line) {
            $text=trim(preg_replace('/^\s*\[?\d+:[\d.]+(?:\s*(?:-|–|-->)\s*\d+:[\d.]+)?\]?\s*/u','',$line));
            if (!$text || preg_match('/^\[?(?:intro|verse|chorus|refrain|instrumental(?: break)?|bridge|interlude|outro|ending|music break)\s*\d*\]?$/iu',$text)) continue;
            if (!isset($allowed[LyricTiming::lineKey($text)])) return false;
            $seen=true;
        }
        return $seen || !trim($words);
    }

    public static function verify(GenerationJob $job,array $input,string $path,float $duration): void
    {
        $meta=$job->request_metadata;
        $source=Clip::where('user_id',$job->user_id)->findOrFail($meta['version_source']);
        $audio=SongTakes::primary($source);
        if ($audio->id!==$input['audio']) throw new \RuntimeException('Stale audio');
        $parent=app(MediaStorageService::class)->path($audio);
        if (!hash_equals($meta['preview_parent_hash'],hash_file('sha256',$parent))) throw new \RuntimeException('Changed source');
        $action=$input['song_change'];
        [$from,$to]=$input['range']??[0,$duration];
        $run=new Process([rtrim(config('reels.mms_runtime'),'/').'/venv/bin/python',resource_path('reels/studio-check.py'),
            $parent,$path,$action,(string)$from,(string)$to],null,['PYTHONDONTWRITEBYTECODE'=>'1']);
        $run->setTimeout(40)->run();
        if (!$run->isSuccessful()) {
            $job->update(['request_metadata'=>[...$meta,'studio_problem'=>'preserve']]);
            throw new \RuntimeException('Incompatible recording');
        }
        $check=json_decode($run->getOutput(),true,flags:JSON_THROW_ON_ERROR);
        if (in_array($action,['lines','omitted','prepend','extend_ending'],true) && (!$check['preserved'] || $duration>300.5)) {
            $job->update(['request_metadata'=>[...$meta,'studio_problem'=>'preserve']]);
            throw new \RuntimeException('Original audio changed');
        }
        $at=$action==='prepend'?0:($input['target']>$meta['source_seconds']?$meta['source_seconds']:$from);
        $timeline=$meta['source_cues']??[];
        if ($action==='prepend') $timeline=self::shift($timeline,$check['shift']);
        unset($meta['source_cues']);
        $job->update(['request_metadata'=>[...$meta,'studio_audit'=>[
            'source'=>$audio->id,'shift'=>$check['shift'],'outside'=>!$check['preserved'],'at'=>$at,
            'end'=>$input['range'][1]??null,'verified_at'=>now()->toIso8601String()],
            ...(in_array($action,['prepend','extend_ending',...self::STEMS],true)?['studio_timeline'=>$timeline]:[])]]);
    }

    public static function shift(array $cues,float $delta): array
    {
        foreach ($cues as &$cue) {
            foreach (['start','end'] as $key) $cue[$key]=max(0,$cue[$key]+$delta);
            if (isset($cue['words'])) {
                foreach ($cue['words'] as &$word) foreach (['start','end','reference_start','reference_end'] as $key) {
                    if (isset($word[$key])) $word[$key]=max(0,$word[$key]+$delta);
                }
            }
        }
        return $cues;
    }

    public static function cut(Clip $clip,MediaAsset $audio,array $input): GenerationJob
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($clip,$audio,$input) {
            AccountWriteGuard::lock($clip->user_id);
            if ($active=StudioChange::active($clip,true)) return $active;
            $clip->refresh();
            $fresh=SongTakes::primary($clip);
            $tools=self::tools($clip,$fresh,SongChanges::options($clip,$fresh,auth()->user()));
            if (!$fresh->is($audio) || !isset($tools['groups']['part']) || !$input['range'] || $input['quoted_cost']!==0)
                throw ValidationException::withMessages(['song_change'=>__('studio_change.incompatible')]);
            $take=SongTakes::snapshot($clip,$fresh,$clip->generationJobs()->findOrFail($fresh->generation_job_id));
            $voice=$input['direction']==='start_voice';
            $start=$voice?max(0,$tools['cues'][0]['start']-.18):0.;
            $end=$fresh->duration_seconds;
            $fade=$voice?.08:min(4,max(.3,$end-$input['range'][0]));
            $filter=$voice?'afade=t=in:d=0.08':'afade=t=out:st='.max(0,$end-$fade).':d='.$fade;
            $storage=app(MediaStorageService::class);
            $process=new Process(['/usr/bin/ffmpeg','-v','error','-nostdin','-protocol_whitelist','file','-ss',(string)$start,'-i',$storage->path($audio),
                '-vn','-af',$filter,'-map_metadata','-1','-c:a','libmp3lame','-q:a','1','-f','mp3','pipe:1']);
            $process->setTimeout(30)->run();
            $bytes=$process->getOutput();
            if (!$process->isSuccessful() || strlen($bytes)<1000) throw ValidationException::withMessages(['song_change'=>__('studio_change.failed')]);
            $at=$voice?0:max(0,$end-$fade);
            $job=GenerationJob::create(['user_id'=>$clip->user_id,'clip_id'=>$clip->id,'job_class'=>self::class,
                'ai_provider'=>'local','status'=>'done','started_at'=>now(),'completed_at'=>now(),'progress_pct'=>100,
                'credits_reserved'=>0,'credits_charged'=>0,'request_metadata'=>['studio_preview'=>true,
                'studio_audit'=>['source'=>$audio->id,'at'=>$at,'shift'=>-$start,'fade'=>$fade,'local'=>true]]]);
            StudioChange::attach($job,$clip,$input['direction']);
            $key='songs/'.$job->id.'.mp3';
            if (!\Illuminate\Support\Facades\Storage::disk($storage->writeDisk())->put($key,$bytes,'private')) throw new \RuntimeException('Storage failure');
            $take['local_mix']=true;
            $take['parent_asset']=$audio->id;
            $take['timeline']=self::shift($tools['cues'],-$start);
            $take['operations'][]=$job->request_metadata['studio_audit'];
            $take['local_sha256']=hash('sha256',$bytes);
            unset($take['native_sha256']);
            $clip->mediaAssets()->create(['type'=>'song_audio','generation_job_id'=>$job->id,'user_id'=>$clip->user_id,
                ...$storage->canonicalAssetAttributes($clip,$key),'mime_type'=>'audio/mpeg','file_size_bytes'=>strlen($bytes),
                'is_primary'=>false,'is_temp'=>false,'metadata'=>['take'=>encrypt($take),'local_mix'=>true],
                'duration_seconds'=>(int)round($end-$start)]);
            return $job;
        });
    }
}
