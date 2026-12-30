<?php

namespace App\Services;

use App\Jobs\SingLine;
use App\Models\{GenerationJob,MediaAsset};
use App\Services\AI\LyriaProvider;
use App\Services\Pashto\{SongPronunciation,WordDictionary};
use App\Services\Reels\{ClipLyricTiming,LyricTiming};
use Illuminate\Support\Facades\{Crypt,Storage};
use Illuminate\Support\Str;

final class LineChanges
{
    public function __construct(private ClipLyricTiming $timing, private MediaStorageService $media,
        private AudioValidationService $validation, private LyriaProvider $provider) {}

    public function run(string $id, SingLine $worker): void
    {
        $job = AccountWriteGuard::startGeneration($id);
        if (!$job) return;
        $workspace = app(GenerationTemporaryStorage::class)->begin($id);
        $began = hrtime(true);
        $elapsed = static fn () => (int)round((hrtime(true)-$began)/1e6);
        $native = $job->request_metadata['native_lyrics'] ?? false;
        $trace = ['model'=>'lyria-4','native_lyrics'=>$native,'single_window'=>$job->request_metadata['single_window'] ?? false];
        $reason = 'invalid_input';
        try {
            $clip = $job->clip;
            $data = $job->request_metadata['studio_change'];
            $audio = SongTakes::primary($clip);
            abort_unless($job->user->isAdmin() && OwnerSongs::enabled($job->user, OwnerSongs::FIX)
                && $clip->user_id === $job->user_id && $clip->moderation_status === 'active'
                && !$clip->filesUnavailable() && $audio->id === $data['old'],409);
            if ($native) $reason = 'incompatible_interaction';
            $source = $clip->generationJobs()->findOrFail($audio->generation_job_id);
            if ($native && ($source->request_metadata['effective_model'] ?? null) !== 'lyria-4') {
                throw new \RuntimeException('Incompatible source');
            }
            $take = SongTakes::snapshot($clip,$audio,$source);
            if ($native && !empty($take['local_mix'])) throw new \RuntimeException('Local mix');
            $previous = SongTakes::interaction($take);
            abort_unless($previous,409);
            $reason = 'invalid_input';
            $dir = $workspace->directory;
            $original = $this->media->path($audio);
            $duration = $this->validation->probeMp3($original)['duration_seconds'];
            if ($take['words'] === '') {
                $take['words'] = SongTakes::editWords($clip,$take);
                $take['unconfirmed'] = true;
            }
            $lines = LyricTiming::lines($take['words']);
            $trace['source_sha256'] = hash_file('sha256',$original);
            foreach ($data['lines'] as $change) {
                abort_unless(($lines[$change['index']]['text'] ?? null) === $change['old'],409);
            }
            if (!empty($job->request_metadata['join_lines'])) {
                $this->joined($job,$clip,$audio,$source,$take,$lines,$data,$dir,$duration,$trace,$reason);
                return;
            }
            abort_if(!empty($take['joined']),409);
            if (!$native && !SongTakes::matchesAudio($take,$audio)) {
                $reason = 'incompatible_interaction';
                throw new \RuntimeException('Version mismatch');
            }
            if ($native) {
                // Old local mixes have a provider parent but no matching provider audio digest.
                $trace['source_verified'] = isset($take['native_sha256']);
                if ($trace['source_verified'] && !hash_equals($take['native_sha256'],$trace['source_sha256'])) {
                    $reason = 'incompatible_interaction';
                    $trace['source_verified'] = false;
                    throw new \RuntimeException('Version mismatch');
                }
                $spans = [['targets'=>array_column($data['lines'],'index')]];
            } else {
                $reason = 'alignment_failed';
                $heard = $this->timing->resolve($clip,$audio->id,$id,$original,$dir,$duration,editLines:$lines);
                $trace['heard'] = array_map(fn ($cue)=>array_intersect_key($cue,array_flip(['line_id','start','end'])),$heard);
                $trace['aligned_ms'] = $elapsed();
                $spans = LineEditPlan::windows($heard,$data['lines'],$duration,$trace['single_window']);
            }
            unset($take['native_sha256']);
            $take['poem'] = self::replace($take['poem'],$lines,$data['lines']);
            $take['words'] = self::replace($take['words'],$lines,$data['lines']);
            $updated = array_column(LyricTiming::lines($take['words']),'text');
            $reason = 'invalid_lyrics';
            $saved = $take['line_readings'] ?? self::priorReadings($audio,$previous,$trace['source_sha256']);
            [$readings,$take['line_readings']] = LineEditPlan::prepareReadings(
                $lines,$data['lines'],$this->read($job,$updated,$clip->language),$saved
            );
            $trace['prepared_ms'] = $elapsed();
            $path = $original;
            foreach ($spans as $n=>$span) {
                $reason = 'provider_unavailable';
                $prompt = $native ? LineEditPlan::lyrics($lines,$data['lines'],$readings,$take['line_readings'])
                    : LineEditPlan::instruction($span,$heard,$readings);
                $trace['calls'][$n] = ['previous_interaction_id'=>$previous,'input'=>$prompt,
                    ...($native ? [] : ['start'=>$span['start'],'end'=>$span['end']]),
                    'targets'=>$span['targets'],'started_ms'=>$elapsed()];
                $this->record($job,$trace);
                $result = [];
                $result = $this->provider->editSong("$id-$n",$previous,(int)round($duration),$prompt,$job->user_id,$id);
                $trace['calls'][$n]['received_ms'] = $elapsed();
                $trace['calls'][$n]['status'] = $result['status'] ?? 'error';
                if ($native && ($result['interaction_rejected'] ?? false)) {
                    $reason = 'incompatible_interaction';
                    throw new \RuntimeException('Incompatible interaction');
                }
                if (self::refused($result)) {
                    $result['provider_block_reason'] = 'PROHIBITED_CONTENT';
                }
                $take['edit'] = $result['lyria_edit'] ?? null;
                $take['date'] = time();
                $previous = SongTakes::interaction($take);
                $bytes = $this->validation->decode($result['audio_data'] ?? '');
                $trace['calls'][$n]['interaction_id'] = $previous;
                if ($bytes) $trace['calls'][$n]['returned_sha256'] = hash('sha256',$bytes);
                if ($previous) $trace['calls'][$n]['returned_plan'] = Crypt::decrypt($take['edit'])['plan'] ?? null;
                if (!$bytes || !$previous) throw new \RuntimeException('Edit failed');
                $reason = 'media_processing_failure';
                file_put_contents("$dir/edited.mp3",$bytes);
                $length = $this->validation->probeMp3("$dir/edited.mp3")['duration_seconds'] ?? 0;
                $trace['calls'][$n]['returned_seconds'] = $length;
                if ($native) {
                    $path = "$dir/edited.mp3";
                    if (!$length || abs($duration-$length)>2 || hash_file('sha256',$path) !== $trace['calls'][$n]['returned_sha256']) {
                        throw new \RuntimeException('Invalid native edit');
                    }
                    $duration = $length;
                    $take['native_sha256'] = $trace['calls'][$n]['output_sha256'] = $trace['calls'][$n]['returned_sha256'];
                    $trace['calls'][$n]['processed_ms'] = $elapsed();
                    continue;
                }
                if (abs($duration-$length)>2 || $length < $span['end']-.1) throw new \RuntimeException('Invalid edit');
                // Context is for the singer only. Copy back precisely the heard targets.
                $worker->spliceTargets($path,$dir,$span['targets']);
                $path = "$dir/part-$n.mp3";
                rename("$dir/take.mp3",$path);
                $trace['calls'][$n]['replaced'] = array_column($span['targets'],'occurrence');
                $trace['calls'][$n]['output_sha256'] = hash_file('sha256',$path);
                $trace['calls'][$n]['processed_ms'] = $elapsed();
                $probe = $this->validation->probeMp3($path);
                if (!$probe || abs($probe['duration_seconds']-$duration)>.2) throw new \RuntimeException('Invalid duration');
            }
            if (!$native) $take['local_mix'] = true;
            $this->record($job,$trace);
            $reason = 'storage_error';
            $key = 'audio/'.Str::uuid().'.mp3';
            $disk = Storage::disk($this->media->writeDisk());
            if (!$disk->put($key,file_get_contents($path),'private')) throw new \RuntimeException('Storage failed');
            try {
                $saved = AccountWriteGuard::generationOutput($id,function () use ($clip,$audio,$job,$take,$key,$duration) {
                    abort_unless(SongTakes::primary($clip)->is($audio),409);
                    MediaAsset::create(['user_id'=>$clip->user_id,'clip_id'=>$clip->id,'generation_job_id'=>$job->id,
                        'type'=>'song_audio','mime_type'=>'audio/mpeg','is_primary'=>false,'is_temp'=>false,
                        'duration_seconds'=>(int)round($duration),'metadata'=>['take'=>Crypt::encrypt($take)],
                        ...$this->media->canonicalAssetAttributes($clip,$key)]);
                    $job->update(['status'=>'done','progress_stage'=>'done','progress_pct'=>100,'completed_at'=>now()]);
                });
                if (!$saved) $disk->delete($key);
            } catch (\Throwable $e) {
                $disk->delete($key);
                throw $e;
            }
        } catch (\Throwable $e) {
            $trace['stopped_at'] = $reason;
            $trace['stopped_ms'] = $elapsed();
            rescue(fn () => $this->record($job,$trace),report:false);
            $info = GenerationFailureDiagnostics::fromResult($result ?? [],$reason,1,$e);
            if ($reason !== 'provider_unavailable' || $info['error_code'] === 'unexpected_error') {
                $info = GenerationFailureDiagnostics::make(GenerationErrorCatalog::code($reason),$reason,1);
            }
            app(GenerationTerminalService::class)->failOrDefer($id,$reason,null,null,$info);
        } finally {
            $workspace->close();
        }
    }

    private function joined(GenerationJob $job,$clip,MediaAsset $audio,$source,array $take,array $lines,
        array $data,string $dir,float $duration,array &$trace,string &$reason): void
    {
        $id=$job->id;
        $reason='incompatible_interaction';
        $composition=LineJoin::origin($clip,$audio,$take,$source);
        $previous=SongTakes::interaction($composition);
        abort_unless($previous && SongTakes::matchesAudio($take,$audio),409);
        $bed=LineJoin::path($clip,$composition['bed'],$composition['bed_hash']);
        $baseLines=LyricTiming::lines($composition['words']);
        abort_unless(count($baseLines)===count($lines),409);
        $prior=isset($composition['archive']) ? LineJoin::path($clip,...$composition['archive']) : null;
        $trace['source_verified']=true;
        $trace['base_sha256']=$composition['origin_hash'];
        $trace['joined']=true;
        $reason='invalid_lyrics';
        $saved=$take['line_readings']??self::priorReadings($audio,SongTakes::interaction($take)??'',$trace['source_sha256']);
        $updated=array_column($lines,'text');
        foreach ($data['lines'] as $v) $updated[$v['index']]=$v['new'];
        $prepared=$this->read($job,$updated,$clip->language);
        [$readings]=LineEditPlan::prepareReadings($lines,$data['lines'],$prepared,$saved);
        $groups=LineEditPlan::groups($data['lines']);
        $inputs=[];
        foreach ($groups as $n=>$group) {
            $targets=$group;
            foreach ($targets as &$row) $row['old']=$baseLines[$row['index']]['text'];
            unset($row);
            $inputs[$n]=LineEditPlan::lyrics($baseLines,$targets,$readings);
            $trace['calls'][$n]=['previous_interaction_id'=>$previous,'input'=>$inputs[$n],
                'targets'=>array_column($group,'index')];
        }
        $this->record($job,$trace);
        $reason='provider_unavailable';
        $failed=$returns=$donors=[];
        $deadline=microtime(true)+470;
        foreach ($this->provider->editLines($id,$previous,(int)round($duration),$inputs,$job->user_id) as $n=>$result) {
            $call=&$trace['calls'][$n];
            $call['status']=$result['status']??'error';
            $bytes=$this->validation->decode($result['audio_data']??'');
            $edit=isset($result['lyria_edit']) ? Crypt::decrypt($result['lyria_edit']) : [];
            $path="$dir/response-$n.mp3";
            if (!$bytes || empty($edit['id']) || file_put_contents($path,$bytes)!==strlen($bytes)) {
                foreach ($groups[$n] as $v) $failed[$v['index']+1]='provider';
                if ($result['interaction_rejected']??false) $reason='incompatible_interaction';
                continue;
            }
            $call['interaction_id']=$edit['id'];
            $call['returned_plan']=$edit['plan']??'';
            $call['returned_sha256']=hash('sha256',$bytes);
            $call['returned_seconds']=$this->validation->probeMp3($path)['duration_seconds']??0;
            if (abs($call['returned_seconds']-$duration)>.15) {
                foreach ($groups[$n] as $v) $failed[$v['index']+1]='timing';
                continue;
            }
            $returns[$n]=$path;
        }
        unset($call,$bytes,$result);
        $reason=$returns?'alignment_failed':$reason;
        $join=app(LineJoin::class);
        $old=$returns ? rescue(fn()=>$join->times($bed,$dir,$lines,$clip->language),[],false) : [];
        foreach ($returns as $n=>$path) {
            $expected=$baseLines;
            foreach ($groups[$n] as $v) $expected[$v['index']]['text']=$v['reading']??$v['new'];
            $rows=[];
            try {
                if (microtime(true)>$deadline-80) throw new \RuntimeException('Time budget');
                $new=$join->times($path,$dir,$expected,$clip->language);
                foreach ($groups[$n] as $v) {
                    $number=$v['index']+1;
                    $row=LineJoin::locate($v,$expected,$trace['calls'][$n]['returned_plan'],$old,$new,$duration,
                        $job->request_metadata['marks'][$number]??null);
                    if (is_string($row)) $failed[$number]=$row;
                    else $rows[$number]=$row;
                }
            } catch (\Throwable) {
                foreach ($groups[$n] as $v) $failed[$v['index']+1]='place';
            }
            if ($rows) $donors[]=compact('path','rows');
        }
        $mix=$donors ? LineJoin::render($dir,$bed,$donors,$composition['kept'],$prior) : ['added'=>[],'failed'=>[]];
        $failed+=$mix['failed'];
        $success=array_values(array_filter($data['lines'],fn($v)=>isset($mix['added'][$v['index']+1])));
        $state=[...$data,'skipped'=>$failed,'ranges'=>$mix['added']];
        if ($success) $state['lines']=$success;
        $job->update(['request_metadata'=>[...$job->request_metadata,'studio_change'=>$state]]);
        if (!$success) throw new \RuntimeException('No safe join');
        $reason='media_processing_failure';
        $path="$dir/take.mp3";
        $probe=$this->validation->probeMp3($path);
        if (!$probe || abs($probe['duration_seconds']-$duration)>.12) throw new \RuntimeException('Duration mismatch');
        $composition['kept']=$mix['kept'];
        $take['poem']=self::replace($take['poem'],$lines,$success);
        $take['words']=self::replace($take['words'],$lines,$success);
        [, $take['line_readings']]=LineEditPlan::prepareReadings($lines,$success,$prepared,$saved);
        foreach ($success as $v) $composition['fixes'][$v['index']+1]=$v;
        unset($take['native_sha256'],$take['local_mix']);
        $take['edit']=$composition['edit'];
        $take['date']=$composition['date'];
        $take['joined']=true;
        $take['joined_sha256']=$trace['output_sha256']=hash_file('sha256',$path);
        $this->record($job,$trace);
        $reason='storage_error';
        $written=[];
        $disk=Storage::disk($this->media->writeDisk());
        try {
            $done=AccountWriteGuard::generationOutput($id,function () use ($clip,$audio,$job,$path,$dir,$duration,
                $take,$composition,$disk,&$written) {
                abort_unless(SongTakes::primary($clip)->is($audio),409);
                $composition['archive']=LineJoin::store($clip,"$dir/lines.pcm",'pcm',$written);
                $take['composition']=$composition;
                $key='audio/'.Str::uuid().'.mp3';
                $written[]=$key;
                if (!$disk->put($key,file_get_contents($path),'private')) throw new \RuntimeException('Write failed');
                MediaAsset::create(['user_id'=>$clip->user_id,'clip_id'=>$clip->id,'generation_job_id'=>$job->id,
                    'type'=>'song_audio','mime_type'=>'audio/mpeg','is_primary'=>false,'is_temp'=>false,
                    'duration_seconds'=>(int)round($duration),'metadata'=>['joined'=>true,'take'=>Crypt::encrypt($take)],
                    ...$this->media->canonicalAssetAttributes($clip,$key)]);
                $job->update(['status'=>'done','progress_stage'=>'done','progress_pct'=>100,'completed_at'=>now()]);
            });
        } finally {
            if (empty($done) && $written) $disk->delete($written);
        }
    }

    // Older native takes lack a reading map. Follow exact output assets backwards,
    // verifying both the recorded audio and interaction at each step. Never infer by date.
    private static function priorReadings(MediaAsset $audio, string $interaction, string $digest): array
    {
        if (!isset($audio->metadata['take'])) return [];
        $saved = $seen = [];
        $id = $audio->id;
        while ($id && !isset($seen[$id])) {
            $seen[$id] = true;
            $job = GenerationJob::where('clip_id',$audio->clip_id)->where('user_id',$audio->user_id)
                ->where('job_class',SingLine::class)->where('status','done')
                ->where('request_metadata->studio_change->new',$id)->first();
            $meta = $job?->request_metadata;
            if (empty($meta['native_lyrics']) || empty($meta['line_trace'])) break;
            $trace = Crypt::decrypt($meta['line_trace']);
            $call = $trace['calls'][0] ?? [];
            if (($call['returned_sha256'] ?? null) !== $digest || ($call['interaction_id'] ?? null) !== $interaction) break;
            $input = $call['input'] ?? '';
            $start = strpos($input,'[{');
            $targets = $start === false ? null : json_decode(substr($input,$start),true);
            $data = $meta['studio_change'];
            if (!is_array($targets) || count($targets) !== count($data['lines'])) break;
            $version = [];
            foreach ($data['lines'] as $n=>$line) {
                $target = $targets[$n];
                if (($target['original'] ?? null) !== $line['old'] || !is_string($target['pronunciation'] ?? null)) break 2;
                $version[$line['index']] = ['text'=>$line['new'],'reading'=>$target['pronunciation']];
            }
            $saved += $version; // A later edit of the same occurrence wins.
            $id = $data['old'];
            $digest = $trace['source_sha256'] ?? null;
            $interaction = $call['previous_interaction_id'] ?? null;
            if (!$digest || !$interaction) break;
        }
        return $saved;
    }

    private function record(GenerationJob $job, array $trace): void
    {
        $trace['usage'] = \App\Models\AiUsageLog::where('generation_job_id',$job->id)->orderBy('created_at')
            ->get(['provider','model','status','latency_ms','provider_cost_usd'])->toArray();
        $job->update(['request_metadata'=>[...$job->request_metadata,'line_trace'=>Crypt::encrypt($trace)]]);
    }

    private static function refused(array $result): bool
    {
        $fields = $result['diagnostic_fields'] ?? [];
        foreach ([$result['provider_block_reason'] ?? '', $fields['provider_code'] ?? '', $fields['provider_status'] ?? ''] as $code) {
            if (strtoupper((string)$code) === 'PROHIBITED_CONTENT') return true;
        }
        return false;
    }

    // Locate each occurrence against the unmodified text, including repeated refrains.
    public static function replace(string $text,array $lines,array $changes): string
    {
        $parts = preg_split('/(\R)/u',$text,-1,PREG_SPLIT_DELIM_CAPTURE);
        $positions = array_map('trim',$parts);
        foreach ($changes as ['index'=>$index,'old'=>$old,'new'=>$new]) {
            if ($old === $new) continue;
            $nth = array_count_values(array_column(array_slice($lines,0,$index+1),'text'))[$old];
            $matches = array_keys($positions,$old,true);
            if (isset($matches[$nth-1])) $parts[$matches[$nth-1]] = $new;
        }
        return implode('', $parts);
    }

    private function read(GenerationJob $job,array $lines,string $language): array
    {
        $context = ['generation_job_id'=>$job->id,'user_id'=>$job->user_id,'pashto_admin'=>true,'whole_poem'=>true];
        $text = implode("\n",$lines);
        $pronunciation = new SongPronunciation($text,$language,180,true,$context,['poem_language'=>['language'=>$language]]);
        $metadata = $job->request_metadata;
        if ($pronunciation->enabled) {
            $prepared = $pronunciation->prepare($text,180,'',null,$context,language:$language,four:true);
            $sung = $prepared['sung_lines'];
            unset($prepared['prompt'],$prepared['alternate_lines'],$prepared['after_harakat']);
            if ($language === 'ps') {
                $metadata['pashto_singing'] = $prepared;
            } else {
                $metadata['dari_pronunciation'] = ['status'=>$prepared['marking']['applied'] ? 'marked' : 'unmarked',
                    'fallback'=>$prepared['marking']['fallback'],'dictionary_hits'=>count($prepared['dictionary_words']),
                    'letter_rule_words'=>$prepared['letters_swapped'],'ai_harakat'=>$prepared['ai_harakat'],
                    'line_readings'=>$prepared['line_readings'],'lyrics'=>$sung];
            }
            if (app(SongControls::class)->profile($language,true)['dictionary'] ?? true) {
                (new WordDictionary($language))->recordAI($job->id,$text,$prepared['ai_harakat'],$prepared['dictionary_words'],$text);
            }
        } elseif ($language === 'fa_ir') {
            $sung = app(Pashto\Harakat::class)->tehran($text,$context)['text'];
        } else {
            $sung = in_array($language,['ps','fa_af'],true) ? $pronunciation->localReadings($text,four:true) : $text;
        }
        $job->update(['request_metadata'=>[...$metadata,'pronunciation'=>$pronunciation->report()]]);
        $out = preg_split('/\R/u',$sung);
        abort_unless(count($out) === count($lines),422);
        return $out;
    }
}
