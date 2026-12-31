<?php

namespace App\Services;

use App\Models\Clip;
use App\Models\GenerationJob;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\AI\LyriaProvider;
use App\Services\Reels\LyricTiming;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class SongChanges
{
    public const GROUPS = [
        'longer'=>['omitted','lines','extend_ending'],
        'part'=>['beginning','chorus','break','ending'],
        'music'=>['add','remove','swap','style'],
        'stems'=>['instrumental','vocals','isolate'],
    ];

    public static function actions(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    public static function options(Clip $clip, ?MediaAsset $audio, User $user): array
    {
        if (!$user->is_active || $clip->user_id !== $user->id || $clip->status !== 'ready'
            || $clip->moderation_status !== 'active' || $clip->filesUnavailable()
            || $clip->isNarration() || $audio?->type !== 'song_audio' || !$audio->is_primary
            || $audio->lifecycle_status !== 'ready' || $audio->is_temp) return [];
        $controls = app(SongControls::class);
        $groups = [];
        foreach (self::GROUPS as $group=>$actions) {
            $visible = array_filter($actions, fn ($action) => ($action !== 'isolate' || ($user->isAdmin() && $controls->permits('instrumental',true)))
                && $controls->permits($action, $user->isAdmin()));
            if ($visible) $groups[$group] = array_values($visible);
        }
        if (!$groups && !$controls->permits('fix', $user->isAdmin())) return [];
        $job = $clip->generationJobs()->where('user_id',$user->id)->where('status','done')->find($audio->generation_job_id);
        if ($user->isAdmin() && $clip->language === 'ps' && ($job?->request_metadata['style'] ?? '') === 'voice_only') {
            return ['reason'=>'incompatible', 'voice_only'=>true];
        }
        if (!$job || ($job->request_metadata['effective_model'] ?? '') !== 'lyria-4') return ['reason'=>'older'];
        $take = SongTakes::snapshot($clip,$audio,$job);
        if ($take['date'] <= now()->subDays(55)->timestamp) return ['reason'=>'expired'];
        if ($user->isAdmin() && (!empty($take['local_mix']) || !SongTakes::matchesAudio($take,$audio))) return ['reason'=>'incompatible'];
        if (!SongTakes::interaction($take)) return ['reason'=>'older'];
        if ($user->isAdmin() && isset($groups['part'])) {
            $plan = decrypt($take['edit'])['plan'] ?? '';
            $style = $job->request_metadata['style'] ?? '';
            if ($clip->language === 'ps' && !$style && \App\Services\Pashto\SongShape::tappaPairs($take['poem'])) {
                $style = 'tappa';
            }
            $groups['part'] = self::parts($groups['part'], $style, $plan, $take['words']);
            if (!$groups['part']) unset($groups['part']);
        }
        $missing = array_column(LyricTiming::lines(LyricsFormatting::forSinging($take['poem'])), 'text');
        foreach (LyricTiming::lines($take['words']) as $line) {
            $index = array_search($line['text'],$missing,true);
            if ($index !== false) unset($missing[$index]);
        }
        return ['groups'=>$groups,'joined'=>!empty($take['joined']), 'price'=>$controls->values()['edit_price'] ?? 6,
            'missing'=>implode("\n",$missing), 'full'=>$audio->duration_seconds >= 300];
    }

    public static function parts(array $actions, string $style, string $plan, string $words): array
    {
        $labels = preg_replace('/^\h*\[?\d+:\d[\d.: –>\-]*\]?\h*/mu', '', $plan);
        $performed = [];
        foreach (preg_split('/\R/u', $plan) as $row) {
            if (preg_match('/^\h*\[?\d+:[\d.]+\h*(?:-|–|-->)\h*\d+:[\d.]+\]?\h+(.+)$/u', $row, $match)) {
                $performed[] = trim($match[1]);
            }
        }
        $lines = array_column(LyricTiming::lines($words), 'text');
        $sung = array_values(array_intersect($performed, $lines));
        if (count($sung) >= 2) $lines = $sung;
        $repeat = false;
        for ($i = 0; $i + 1 < count($lines); $i++) {
            $pair = $lines[$i]."\n".$lines[$i+1];
            if (isset($seen[$pair]) && $i - $seen[$pair] >= 2) $repeat = true;
            $seen[$pair] ??= $i;
        }
        $chorus = !str_contains($style,'tappa') && ($repeat ||
            preg_match_all('/^\h*\[?(?:chorus|refrain)\b/im',$labels) >= 2);
        $break = preg_match('/^\h*\[?(?:instrumental (?:break|interlude)|music break|interlude|instrumental(?=\]|\h*[-–]|$))\b/im',$labels);
        return array_values(array_filter($actions, fn ($item) =>
            ($item !== 'chorus' || $chorus) && ($item !== 'break' || $break)));
    }

    public static function validate(Request $request, Clip $clip, MediaAsset $audio): array
    {
        $options = self::options($clip, $audio, $request->user());
        if ($request->boolean('studio_preview')) return StudioPreview::validate($request,$clip,$audio,$options);
        $action = $request->string('song_change')->toString();
        if (isset($options['reason'])) throw ValidationException::withMessages(['song_change'=>__('changes.'.$options['reason'])]);
        abort_unless(in_array($action,array_merge(...array_values($options['groups'] ?? [])),true),403);
        if ($request->input('audio') !== $audio->id || ($options['full'] && in_array($action,self::GROUPS['longer'],true))) {
            throw ValidationException::withMessages(['song_change'=>__('ui.create_v2.option_unavailable')]);
        }
        if ($request->integer('quoted_cost') !== $options['price']) {
            throw ValidationException::withMessages(['credits'=>__('ui.pricing_live.changed')]);
        }
        $required = in_array($action,['omitted','lines','isolate',...self::GROUPS['music']],true);
        $detail = $request->validate(['detail'=>[$required ? 'required':'nullable','string',
            in_array($action,['omitted','lines'],true) ? 'max:3000' : 'max:100']])['detail'] ?? '';
        return ['song_change'=>$action,'audio'=>$audio->id,'detail'=>$detail,'quoted_cost'=>$options['price']];
    }

    public static function task(string $action, string $detail): string
    {
        return match ($action) {
            'lines','omitted'=>"Continue with the same singer. Sing exactly these additional lines once:\n".$detail,
            'prepend'=>'Prepend an instrumental intro.',
            'extend_ending'=>'Append a new instrumental outro with a natural resolution.',
            'passage'=>'Change only the selected passage.',
            'beginning'=>'Replace only the intro with a new musical opening.',
            'chorus'=>'Change only the chorus arrangement and melody.',
            'break'=>'Change only the instrumental break.',
            'ending'=>'Replace only the ending with a new musical resolution.',
            'add'=>'Add just this instrument: '.$detail,
            'remove'=>'Remove just this instrument: '.$detail,
            'swap'=>'Swap one instrument as follows: '.$detail,
            'style'=>'Restyle this recording in this style: '.$detail,
            'isolate'=>'Isolate only the existing '.json_encode($detail,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE).' instrument. Remove all other sounds including vocals. Keep silence wherever this instrument is absent.',
            'instrumental'=>'Isolate the instrumental backing. Remove all lead and backing vocals, humming and speech. Do not recreate the performance.',
            'vocals'=>'Isolate only the original vocals, a cappella. Remove all instruments. Keep silent gaps in place.',
        };
    }

    public static function perform(GenerationJob $job, array $input): array
    {
        $source = Clip::where('user_id',$job->user_id)->findOrFail($job->request_metadata['version_source']);
        $audio = SongTakes::primary($source);
        $options = self::options($source,$audio,$job->user);
        $action = $input['song_change'];
        $preview=!empty($input['studio_preview']) && $job->user->isAdmin();
        if ($preview) $options=StudioPreview::tools($source,$audio,$options);
        if ($audio->id !== $input['audio'] || !in_array($action,array_merge(...array_values($options['groups'] ?? [])),true)
            || (!$preview && $input['quoted_cost'] !== $options['price'])) throw new \RuntimeException('Unavailable change');
        $take = SongTakes::snapshot($source,$audio,$source->generationJobs()->findOrFail($audio->generation_job_id));
        $seconds = (int)round($audio->duration_seconds);
        $detail = $input['detail'];
        $extended = $action==='prepend' || in_array($action,self::GROUPS['longer'],true);
        if ($extended && $seconds >= 300) throw new \RuntimeException('Duration limit');
        $poem = $take['poem'];
        $words = $take['words'];
        if (in_array($action,['lines','omitted'],true)) {
            $words = trim($words."\n".$detail);
            if ($action === 'lines') $poem = trim($poem."\n".$detail);
            $detail = OwnerSongs::readings($detail,$source->language,$preview || ($source->ai_metadata['owner_pronounce'] ?? true),
                $job->user_id,180,admin: $source->language === 'ps' && $job->user?->isAdmin(),
                completeReading: $preview && $source->language==='ps');
        }
        $task = self::task($action,$detail);
        $instruction = $extended
            ? 'Extend the song past its current end. Do not restart or repeat earlier sections. Preserve all existing audio. Return the full song, at most 300 seconds total. '
            : 'Return the full song. Preserve the exact duration, timing and all unaffected sounds and words. ';
        if ($preview) {
            $hash=hash_file('sha256',app(MediaStorageService::class)->path($audio));
            if (!hash_equals($job->request_metadata['preview_parent_hash']??'',$hash)) throw new \RuntimeException('Stale recording');
            $job->update(['request_metadata'=>[...$job->request_metadata,'source_cues'=>$options['cues'],
                'studio_sent'=>now()->toIso8601String(),'studio_problem'=>'unknown']]);
        }
        $prompt=$preview?StudioPreview::instruction($input,$task,$seconds):$instruction.$task;
        if ($job->progress_stage === 'preparing') AccountWriteGuard::progress($job->id, 'generating');
        $result = app(LyriaProvider::class)->editSong($job->id,SongTakes::interaction($take),$seconds,$prompt,$job->user_id,$job->id);
        if ($preview) {
            $problem=match(true) {
                ($result['status']??'')==='done'=>null,
                !empty($result['interaction_rejected'])=>'incompatible',
                in_array($result['error_category']??'',['provider_rejected','copyright'],true)=>'refused',
                ($result['http_status']??0)>0 && $result['http_status']!==408=>'failed',
                default=>'unknown',
            };
            if (($result['error_category']??'')==='no_audio' || (!$problem && empty($result['audio_data']))) $problem='empty';
            $job->update(['request_metadata'=>[...$job->request_metadata,
                'studio_received'=>now()->toIso8601String(),'studio_problem'=>$problem,'studio_http'=>$result['http_status']??null,
                'studio_reply'=>encrypt($result['studio_reply']??[]),
                ...($problem ? ['studio_failure'=>GenerationFailureDiagnostics::fromResult(
                    $result,$result['error_category']??'provider_unavailable',(int)$job->attempts,song:true)] : []),
            ]]);
            if ($problem) throw new \RuntimeException('Cannot verify result');
        }
        if (($result['status'] ?? '') !== 'done' || empty($result['audio_data'])) throw new \RuntimeException('Edit failed');
        if ($job->user->isAdmin() && !empty($take['joined'])) {
            $carry=!in_array($action,self::GROUPS['stems'],true) && LineJoin::carry($source,$take,$result,$words);
            if (!$carry) {
                $mix=$take['composition'];
                $words=$mix['words'].substr($words,strlen($take['words']));
                $poem=($mix['poem']??$take['poem']).substr($poem,strlen($take['poem']));
            }
        }
        $job->update(['request_metadata'=>[...(isset($carry)?['carried_lines'=>$carry]:[]),...$job->request_metadata,'effective_model'=>'lyria-4',
            'lyria_edit'=>$result['lyria_edit'],'song_change'=>$action,...($action === 'instrumental' ? ['source_audio'=>$audio->id] : []),'source_seconds'=>$seconds]]);
        if (in_array($action,['instrumental','isolate'],true)) $words = $poem = '';
        return [$result,$poem,$words];
    }

    public static function copyCover(Clip $clip, GenerationJob $job, MediaStorageService $storage): void
    {
        $cover = MediaAsset::where('clip_id',$job->request_metadata['version_source'])->where('user_id',$job->user_id)
            ->where('type','cover_image')->where('is_primary',true)->where('lifecycle_status','ready')->first();
        if (!$cover) return;
        $key = 'covers/'.$job->id.'.'.pathinfo($cover->storage_key,PATHINFO_EXTENSION);
        $bytes = file_get_contents($storage->path($cover));
        if (!$bytes || !Storage::disk($storage->writeDisk())->put($key,$bytes)) throw new \RuntimeException('Cover copy failed');
        MediaAsset::create(['type'=>'cover_image','clip_id'=>$clip->id,'user_id'=>$clip->user_id,
            ...$storage->canonicalAssetAttributes($clip,$key),'mime_type'=>$cover->mime_type,
            'file_size_bytes'=>strlen($bytes),'is_primary'=>true,'is_temp'=>false]);
    }
}
