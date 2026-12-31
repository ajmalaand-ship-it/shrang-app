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

    public static function digits(string $label): string
    {
        $digits = match (app()->getLocale()) {
            'ps','fa','fa-ir','ur'=>'۰۱۲۳۴۵۶۷۸۹',
            'ar'=>'٠١٢٣٤٥٦٧٨٩',
            default=>'0123456789',
        };
        return strtr($label, array_combine(mb_str_split('0123456789۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩'),mb_str_split(str_repeat($digits,3))));
    }

    public static function timeline(string $plan,string $words,float $seconds,string $style): array
    {
        // Start-only section labels end at the next timed entry. Never infer a chorus from repeated words.
        $plan=preg_replace('/^#{1,6}\h+([^\[\n]+?)\h+(\[\d+:[^\]]+\])\h*$/mu','$2 $1',$plan);
        $rows=preg_split('/\R/u',$plan);
        $next=$seconds;
        for ($i=count($rows)-1;$i>=0;--$i) {
            if (!preg_match('/^\s*\[?(\d+):([0-5]\d(?:\.\d+)?)(.*)$/u',$rows[$i],$stamp)) continue;
            $start=60*$stamp[1]+$stamp[2];
            if (preg_match('/^\]?\s+((?:intro(?:duction)?|opening|instrumental(?: break)?|music break|interlude|chorus|refrain|outro|ending|coda)\b.*)$/iu',$stamp[3],$label) && $start<$next && $next<=$seconds) {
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

    public static function earlierNative(Clip $clip): ?MediaAsset
    {
        $assets=$clip->mediaAssets()->whereUserId($clip->user_id)->whereType('song_audio')
            ->whereIsPrimary(false)->whereIsTemp(false)->whereLifecycleStatus('ready')
            ->whereNotNull('generation_job_id')->whereNotNull('metadata->take')->latest()->get();
        foreach ($assets as $asset) {
            $job=$clip->generationJobs()->whereUserId($clip->user_id)->whereStatus('done')->find($asset->generation_job_id);
            if (!$job || ($job->request_metadata['effective_model']??null)!=='lyria-4') continue;
            $take=SongTakes::snapshot($clip,$asset,$job);
            if (empty($take['local_mix']) && empty($take['joined']) && SongTakes::interaction($take)
                && SongTakes::matchesAudio($take,$asset)) return $asset;
        }
        return null;
    }

    public static function tools(Clip $clip, MediaAsset $audio,array $options): array
    {
        $job=$clip->generationJobs()->find($audio->generation_job_id);
        if (!$job) return ['reason'=>'older','price'=>0,'groups'=>['part'=>['ending']],
            'sections'=>['ending'=>null],'local_only'=>['ending'],'cues'=>[]];
        $take=SongTakes::snapshot($clip,$audio,$job);
        $plan=rescue(fn()=>decrypt($take['edit'])['plan']??'','',false);
        $style=$job->request_metadata['style']??'';
        if (!$style && $clip->language==='ps' && \App\Services\Pashto\SongShape::tappaPairs($take['poem'])) $style='tappa';
        $time=self::timeline((string)$plan,$take['words'],(float)$audio->duration_seconds,$style);
        $cache=$clip->ai_metadata['reel_lyric_timing_v1']??[];
        if (!empty($cache['signature']) && (!empty($cache['mms']) || !empty($cache['reel_checked_v2'])) && SongTakes::matchesAudio($take,$audio)) {
            $path=app(MediaStorageService::class)->path($audio);
            $duration=app(AudioValidationService::class)->probeMp3($path)['duration_seconds']??0;
            $lines=ClipLyricTiming::reelLines($clip);
            $signature=hash('sha256',json_encode([$audio->id,$clip->language,$lines,round($duration,3)],JSON_THROW_ON_ERROR));
            if ($duration && hash_equals($signature,$cache['signature'])) {
                $cues=LyricTiming::merge($lines,$cache['gemini']??[],$cache['reel_checked_v2']??$cache['mms'],$duration,0);
                if ($cues && $cues[0]['line_id']===1 && $cues[0]['start']>=1) $time['sections']['beginning']=[0,$cues[0]['start']];
                if ($cues && $cues[0]['line_id']===1) $time['first_voice']=$cues[0]['words'][0]['start']??$cues[0]['start'];
                if (SingingTiming::complete($lines,$cues)) {
                    $time['cues']=$cues;
                    if ($cues[0]['start']>=1) $time['sections']['beginning']=[0,$cues[0]['start']];
                    if ($duration-end($cues)['end']>=1) $time['sections']['ending']=[end($cues)['end'],$duration];
                }
            }
        }
        if (!empty($take['timeline'])) $time=['sections'=>[],'cues'=>$take['timeline']];
        $cues=$time['cues'];
        if ($cues && $cues[0]['start']>=1 && $cues[0]['line_id']===1) {
            $time['sections']['beginning']=[0,$cues[0]['start']];
        }
        // Only an explicitly named instrumental gap between aligned lines is a break.
        $last=null;
        $gap=false;
        $rowIndex=0;
        $planRows=array_filter(preg_split('/\R/u',(string)$plan),fn($row)=>trim($row)!=='' && !preg_match('/^[#>]/',trim($row)));
        // Repeated or phonetically respelled lyrics still have an unambiguous ordinal
        // when every row has a matching audio cue. Require a real vocal gap below.
        $byOrder=count($planRows)===count($cues) && count($cues)>1;
        $ordered=ClipLyricTiming::reelLines($clip);
        $keys=array_map(fn($line)=>LyricTiming::lineKey($line['text']),$ordered);
        foreach (preg_split('/\R/u',(string)$plan) as $row) {
            if (preg_match('/^##\h+(?:instrumental(?: break)?|interlude|music break)\h*$/iu',trim($row))) $gap=true;
            if (!trim($row) || preg_match('/^[#>]/',trim($row))) continue;
            $key=LyricTiming::lineKey(preg_replace('/^\[\d+:[^\]]+\]\s*/u','',trim($row)));
            $matches=array_keys($keys,$key,true);
            $index=$byOrder?$rowIndex:(count($matches)===1?$matches[0]:null);
            ++$rowIndex;
            if ($gap && $last!==null && $index===$last+1 && isset($cues[$last],$cues[$index])
                && $cues[$last]['line_id']===$last+1 && $cues[$index]['line_id']===$index+1
                && $cues[$index]['start']-$cues[$last]['end']>=($byOrder?5:2)) {
                $time['sections']['break']??=[ceil($cues[$last]['end']),floor($cues[$index]['start'])];
            }
            $last=$index;
            $gap=false;
        }
        $time['first_voice']??=$time['cues'][0]['words'][0]['start']??$time['cues'][0]['start']??null;
        $time['words']=array_column($ordered,'text','id');
        $local=!empty($take['joined']) || !empty($take['local_mix']);
        if ($local) $options=['reason'=>'incompatible'];
        $time['local_only']=[];
        if (!isset($options['groups'])) {
            $time['sections']=array_intersect_key($time['sections'],['beginning'=>true]);
            if (($time['first_voice']??0)<1) unset($time['sections']['beginning']);
            $time['local_only']=['beginning','ending'];
        }
        if (!isset($time['sections']['ending']) && $audio->duration_seconds>0) {
            if (!in_array('ending',$time['local_only'],true)) $time['local_only'][]='ending';
            $time['sections']['ending']=null;
        }
        $groups=$options['groups']??[];
        $options+=['price'=>0,'missing'=>'','full'=>true];
        $parts=array_values(array_intersect(SongChanges::GROUPS['part'],array_keys($time['sections'])));
        $groups['part']=array_values(array_filter($parts,fn($key)=>app(SongControls::class)->permits($key,true)));
        if (isset($options['groups']) && $audio->duration_seconds>0 && array_filter(
            SongChanges::GROUPS['part'], fn($key)=>app(SongControls::class)->permits($key,true)
        )) $groups['part'][]='passage';
        if (in_array('extend_ending',$groups['longer']??[],true)) $groups['longer'][]='prepend';
        if (!trim($options['missing'])) $groups['longer']=array_values(array_diff($groups['longer']??[],['omitted']));
        $groups['instruments']=array_values(array_intersect(self::INSTRUMENTS,$groups['music']??[]));
        $groups['music']=in_array('style',$groups['music']??[],true) ? ['style'] : [];
        $catalog = array_keys(require resource_path('lang/en/instruments.php'));
        $regional = in_array($clip->language,['ps','fa_af','fa_ir','ur','hi','ar'],true);
        $priority = $regional ? ['rubab','tabla','sitar','mangay','harmonium','dhol','oud','ney','santoor'] : [];
        $priority = match ($style) {
            'sitar_mangay'=>['sitar','mangay',...$priority],
            'qawwali'=>['harmonium','tabla','dhol',...$priority],
            'pop','soft_pop','modern_pop'=>['piano','guitar','drums','bass',...$priority],
            default=>$priority,
        };
        $catalog = array_values(array_unique([...$priority,...$catalog]));
        $attempt = collect($job->request_metadata['song_outbound_attempts']??[])->last();
        $instructions = $attempt['prompt']??'';
        // A later native version may have a different arrangement. Never merge in an ancestor's instruments.
        $known = self::instruments($catalog, $instructions, (string)$plan);
        $available = array_values(array_diff($catalog,$known));
        if (!$known) {
            $groups['instruments']=array_values(array_diff($groups['instruments'],['remove','swap']));
            $groups['stems']=array_values(array_diff($groups['stems']??[],['isolate']));
        }
        if (!$available) $groups['instruments']=array_values(array_diff($groups['instruments'],['add','swap']));
        if ($clip->language==='ps' && $style==='voice_only') {
            $groups = !empty($options['voice_only']) ? [] : $groups;
            $groups['instruments']=[];
            $groups['stems']=array_values(array_diff($groups['stems']??[],['instrumental','isolate']));
            $options['voice_only']=true;
        }
        $styles=app(PromptService::class)->createChoices($clip->language);
        if ($clip->language==='ps' && isset($styles['modern_chaharpareh'])) $styles['soft_pop']=$styles['modern_chaharpareh'];
        $simple=array_intersect_key($styles,array_flip(['soft_pop','pop','folk','acoustic','cinematic','traditional','modern_pop','dance','rock','jazz','ballad','rnb','rubab_tabla','attan_wedding','afghan_folk','afghan_classical','classical','wedding_song','patriotic']));
        return [...$options,...$time,'groups'=>array_filter($groups),'styles'=>$simple,
            'instruments'=>$known,'available_instruments'=>$available];
    }

    public static function instruments(array $catalog, string ...$sources): array
    {
        $found=[];
        $names = static function ($fragment) use ($catalog) {
            return array_filter($catalog, static fn($name)=>preg_match('/\b'.preg_quote($name,'/').'s?\b/u',$fragment));
        };
        foreach ($sources as $text) {
            foreach (preg_split('/[.!?;\n]+/u', mb_strtolower($text)) as $clause) {
                $clause=preg_replace_callback('/\b(?:replac(?:e|ing)|swap(?:ping)?)\s+(.+?)\s+(?:with|for|by)\s+/u',
                    static function ($m) use (&$found,$names) {
                        foreach ($names($m[1]) as $name) unset($found[$name]);
                        return ' ';
                    },$clause);
                $pieces=preg_split('/\b(?:without|no|not|never|avoid|remov(?:e|ing)|exclude|excluding|instead of)\b/u',$clause,2);
                foreach ($names($pieces[0]) as $name) $found[$name]=true;
                foreach ($names($pieces[1]??'') as $name) unset($found[$name]);
            }
        }
        return array_keys($found);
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
        $part=in_array($action,$tools['groups']['part']??[],true);
        if (!$part && $action!=='style' && $mode!=='') $invalid();
        if ($part && in_array($action,$tools['local_only'],true) && !in_array($mode,self::CUTS,true)) $invalid();
        $price=$tools['price'];
        $range=null;
        $target=$seconds;
        if (in_array($action,$tools['groups']['longer']??[],true)) {
            $target=(int)($fields['target']??0);
            if ($target<=$seconds || $target>300) $invalid();
            if ($action==='omitted') $detail=$tools['missing'];
            if (in_array($action,['omitted','lines']) && !preg_match('/\pL/u',$detail)) $invalid();
        } elseif ($part) {
            $range=$tools['sections'][$action]??[max(0,$seconds-4),$seconds];
            if ($action==='passage') {
                $marks=$r->validate(['part_start'=>'required|numeric|min:0','part_end'=>'required|numeric|gt:part_start|max:'.$audio->duration_seconds]);
                $range=[(float)$marks['part_start'],(float)$marks['part_end']];
            }
            if (in_array($mode,self::CUTS,true)) {
                if (($mode==='start_voice' && ($action!=='beginning'||($tools['first_voice']??0)<1))
                    || ($mode==='fade' && $action!=='ending')) $invalid();
                $price=0;
            } elseif (!in_array($mode,['soft','strong','different','custom'],true)) $invalid();
        } elseif ($action==='style') {
            if (!in_array($mode,['soft','lively','custom','style'],true)) $invalid();
            if ($mode==='style' && !isset($tools['styles'][$detail])) $invalid();
        } elseif (in_array($action,[...self::INSTRUMENTS,'isolate'],true)) {
            $resolve=static function ($value,$choices) use ($invalid) {
                foreach ($choices as $name) {
                    if (in_array(mb_strtolower(trim($value)),[$name,mb_strtolower(__('instruments.'.$name))],true)) return $name;
                }
                $invalid();
            };
            // Validate against the arrangement, retaining the accepted display spelling.
            $name=$resolve($detail,$action==='add'?$tools['available_instruments']:$tools['instruments']);
            if ($action==='swap') $detail=$name.' → '.$resolve($fields['other']??'',$tools['available_instruments']);
        }
        if ($mode==='custom' && ($detail==='' || mb_strlen($detail)>500)) $invalid();
        if ((int)$fields['quoted_cost']!==$price) throw ValidationException::withMessages(['credits'=>__('ui.pricing_live.changed')]);
        return ['song_change'=>$action,'direction'=>$mode,'playing'=>$tools['instruments']??[],'target'=>$target,'range'=>$range,'detail'=>$detail,
            'audio'=>$audio->id,'quoted_cost'=>$price,'studio_preview'=>true];
    }

    public static function instruction(array $input,string $task,int $seconds): string
    {
        $mode=$input['direction'];
        $action=$input['song_change'];
        $extra=$input['target']-$seconds;
        $instrument=$input['detail']??'';
        if ($action==='swap') return 'Swap the '.str_replace(' → ',' for ',$instrument).'.';
        if (in_array($action,self::STEMS,true)) return $task.' Preserve duration and timing exactly.';
        if ($action==='prepend') return "Prepend a {$extra}-second instrumental opening before 0:00. Keep the entire original recording intact after it.";
        if ($extra>0) return "Extend the end by {$extra} seconds to {$input['target']} seconds total. Preserve all original audio. ".$task;
        if ($mode==='style') $task='Restyle the music as '.str_replace('_',' ',$input['detail']).'.';
        $direction=match($mode) {
            'soft'=>'Make it softer.', 'strong'=>'Make it stronger.', 'lively'=>'Make it livelier.',
            'different'=>'Use different instrumentation.', 'custom'=>$input['detail'],default=>$task,
        };
        if ($input['range']) {
            [$a,$b]=$input['range'];
            $clock=static fn($t)=>intdiv((int)$t,60).gmdate(':s',(int)$t);
            $playing=$input['playing']??[];
            $lead=$playing[0]??'existing instruments';
            $beat=array_values(array_intersect(['drums','tabla','mangay','dhol'],$playing))[0]??$lead;
            $wish=match($mode) {
                'soft'=>count($playing)>1 ? "Thin the arrangement to gently played {$lead}." : "Play the {$lead} gently at a lower volume.",
                'strong'=>"Play the {$beat} with fuller, louder accents and higher energy.",
                'different'=>'Change only the instrumental arrangement.',
                default=>$direction,
            };
            return 'From '.$clock(floor($a)).' to '.$clock(ceil($b)).', '.lcfirst($wish)
                .' Keep the singing and lyrics intact. Preserve the vocal melody. Keep everything before and after completely unchanged.';
        }
        return 'Return the full recording with identical length, word order, vocal timing and lyrics. Keep all unrelated audio unchanged. '
            .($action==='style'||$input['range']?$direction:$task);
    }

    public static function checkPlan(string $words,string $plan): bool
    {
        $allowed=[];
        foreach (LyricTiming::lines($words) as $line) $allowed[LyricTiming::lineKey($line['text'])]=true;
        foreach (preg_split('/\R/u',$plan) as $line) {
            $text=trim(preg_replace('/^\s*\[?\d+:[\d.]+(?:\s*(?:-|–|-->)\s*\d+:[\d.]+)?\]?\s*/u','',$line));
            if (!$text || preg_match('/^(?:#{1,6}\s|>|<[^>]+>$)/u',$text)) continue;
            if (preg_match('/^\[?(?:intro|verse|chorus|refrain|instrumental(?: break)?|bridge|interlude|outro|ending|music break)\s*\d*\]?$/iu',$text)) continue;
            if (!isset($allowed[LyricTiming::lineKey($text)])) return false;
        }
        return true;
    }

    public static function verify(GenerationJob $job,array $input,string $path,float $duration): ?string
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
            $parent,$path,$action,(string)$from,(string)$to,$input['direction']??''],null,['PYTHONDONTWRITEBYTECODE'=>'1']);
        $run->setTimeout(40)->run();
        $check=$run->isSuccessful()?json_decode($run->getOutput(),true):null;
        $problem=$check ? $check['problem'] : 'broken';
        if ($input['range']) {
            $base=SongTakes::snapshot($source,$audio,$source->generationJobs()->findOrFail($audio->generation_job_id));
            $words=$base['words']."\n".$base['poem'];
            if (!self::checkPlan($words,decrypt($meta['lyria_edit'])['plan']??'')) $problem='foreign';
        }
        $meta['studio_check']=$check??['original'=>$meta['source_seconds'],'returned'=>$duration,'exit'=>$run->getExitCode()];
        $joined = isset($check['join']);
        $render = null;
        if ($input['range'] && ($problem || $joined)) {
            $written=[];
            $meta['studio_return']=LineJoin::store($source,$path,'mp3',$written);
            if ($joined && !$problem) {
                $render=$path.'.part.mp3';
                if (!app(AudioValidationService::class)->probeMp3($render)) $problem='broken';
            }
        }
        if ($problem) {
            $job->update(['request_metadata'=>[...$meta,'studio_problem'=>$problem]]);
            throw new \RuntimeException('Studio audio check failed');
        }
        $at=$action==='prepend'?0:($input['target']>$meta['source_seconds']?$meta['source_seconds']:$from);
        $timeline=$meta['source_cues']??[];
        if ($action==='prepend') $timeline=self::shift($timeline,$check['shift']);
        unset($meta['source_cues']);
        $job->update(['request_metadata'=>[...$meta,'studio_audit'=>[
            'source'=>$audio->id,'local'=>$joined,'join'=>$check['join']??null,'shift'=>$check['shift'],'outside'=>!$check['preserved'],'at'=>$at,
            'end'=>$input['range'][1]??null,'verified_at'=>now()->toIso8601String()],
            ...(($check['preserved'] && in_array($action,['prepend','extend_ending'],true) || $check['same_timing'] && in_array($action,self::STEMS,true))?['studio_timeline'=>$timeline]:[])]]);
        return $render;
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

    public static function identity(Clip $clip,MediaAsset $asset): array
    {
        $seen=[];
        $identity=[];
        while ($asset && !isset($seen[$asset->id])) {
            $seen[$asset->id]=true;
            $job=$clip->generationJobs()->find($asset->generation_job_id);
            if (!$job) break;
            foreach (['style','voice'] as $key) {
                $value=$job->request_metadata[$key]??$job->retry_request['input'][$key]??null;
                if (is_string($value) && $value!=='') $identity[$key]??=$value;
            }
            $old=$job->request_metadata['studio_change']['old']??null;
            if (!$old || count($identity)===2) break;
            $asset=$clip->mediaAssets()->where('user_id',$clip->user_id)->find($old);
            if (!$asset && !empty($job->request_metadata['version_source'])) {
                $parent=Clip::whereUserId($clip->user_id)->where('moderation_status','active')->find($job->request_metadata['version_source']);
                if (!$parent || $parent->filesUnavailable()) break;
                $clip=$parent;
                $asset=$clip->mediaAssets()->where('user_id',$clip->user_id)->find($old);
            }
        }
        return $identity;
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
            $baseJob=$clip->generationJobs()->find($fresh->generation_job_id);
            if (!$baseJob) {
                $baseJob=new GenerationJob();
                $baseJob->created_at=$fresh->created_at??now();
            }
            $take=SongTakes::snapshot($clip,$fresh,$baseJob);
            $voice=$input['direction']==='start_voice';
            $start=$voice?max(0,$tools['first_voice']-.18):0.;
            $end=app(AudioValidationService::class)->probeMp3(app(MediaStorageService::class)->path($fresh))['duration_seconds']??$fresh->duration_seconds;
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
                ...self::identity($clip,$fresh),'studio_audit'=>['source'=>$audio->id,'at'=>$at,'shift'=>-$start,'fade'=>$fade,'local'=>true]]]);
            StudioChange::attach($job,$clip,$input['direction']);
            $key='songs/'.$job->id.'.mp3';
            if (!\Illuminate\Support\Facades\Storage::disk($storage->writeDisk())->put($key,$bytes,'private')) throw new \RuntimeException('Storage failure');
            if (!$baseJob->exists) {
                $fresh->update(['metadata'=>[...($fresh->metadata??[]),'take'=>encrypt($take),'unlinked_original'=>true]]);
            }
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
