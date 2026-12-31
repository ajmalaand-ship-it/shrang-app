<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Jobs\SingLine;
use App\Models\Clip;
use App\Models\GenerationJob;
use App\Services\{AccountWriteGuard,StudioChange};
use Illuminate\Support\Facades\DB;
use App\Services\OwnerSongs;
use App\Services\Reels\LyricTiming;
use App\Services\SongTakes;
use Illuminate\Http\Request;

final class LineController extends Controller
{
    private function check(Request $request, Clip $clip): void
    {
        abort_unless(OwnerSongs::enabled($request->user(), OwnerSongs::FIX), 403);
        $this->authorize('update', $clip);
        if ($clip->language === 'ps' && $request->user()->isAdmin()) {
            $source = $clip->generationJobs()->find(SongTakes::primary($clip)->generation_job_id);
            abort_if(($source?->request_metadata['style'] ?? '') === 'voice_only',403);
        }
        abort_unless($clip->user_id === $request->user()->id, 403);
    }

    public function sing(Request $request, Clip $clip)
    {
        $this->check($request, $clip);
        if (StudioChange::enabled($clip)) return $this->batch($request,$clip);
        $data = $request->validate(['audio'=>'required|uuid','token'=>'required|uuid','index'=>'required|integer|min:0',
            'last'=>'sometimes|integer|gte:index',
            'words'=>['required','string','max:5000','not_regex:/[\[\]]/u']]);
        $words = array_map('trim',preg_split('/\R/u',$data['words']));
        abort_unless(count($words) === ($data['last'] ?? $data['index']) - $data['index'] + 1,422);
        foreach ($words as $word) abort_unless(preg_match('/[\pL\pN]/u',$word) && mb_strlen($word)<=1000,422);
        $work = null;
        SongTakes::write($clip->user_id, $clip->id, $data['audio'], function ($current,$audio,$job,$state) use ($data,&$work) {
            $take = SongTakes::snapshot($current,$audio,$job);
            abort_unless(($job->request_metadata['effective_model'] ?? '') === 'lyria-4' && SongTakes::interaction($take), 404);
            $lines = LyricTiming::lines($take['words']);
            abort_unless(isset($lines[$data['last'] ?? $data['index']]), 422);
            if (in_array($state['status'] ?? '', ['working','ready'], true) || in_array($data['token'], $state['used'] ?? [], true)) {
                return $state;
            }
            $work = new SingLine($current->user_id, $current->id, $audio->id, $data['token'], (int) $data['index'], $data['words']);
            return ['status'=>'working','token'=>$data['token'],'used'=>[...($state['used'] ?? []),$data['token']]];
        });
        if ($work) {
            try {
                dispatch($work)->onQueue('ai-generation');
            } catch (\Throwable $error) {
                $work->failed($error);
            }
        }

        return redirect(route('studio.show',$clip).'#fix-line');
    }

    private function batch(Request $request, Clip $clip)
    {
        if ($pending = StudioChange::active($clip)) return redirect(StudioChange::destination($pending));
        $data = $request->validate(['audio'=>'required|uuid','token'=>'required|uuid',
            'join_lines'=>'sometimes|in:1','mark_line'=>'nullable|integer|min:1|required_with:mark_from,mark_to',
            'mark_from'=>'nullable|numeric|min:0|required_with:mark_to','mark_to'=>'nullable|numeric|gt:mark_from|required_with:mark_from',
            'pronounce'=>'sometimes|array','pronounce.*'=>'boolean',
            'passage'=>'sometimes|boolean','native_lyrics'=>'sometimes|boolean','single_window'=>'sometimes|boolean','changes'=>'sometimes|array|min:1','changes.*'=>'required|string|max:1000|not_regex:/[\[\]\r\n]/u',
            'index'=>'required_without:changes|integer|min:0','last'=>'sometimes|integer|gte:index',
            'words'=>'required_without:changes|string|max:5000|not_regex:/[\[\]]/u']);
        $changes = $data['changes'] ?? [];
        if (!$changes) {
            $words = preg_split('/\R/u',$data['words']);
            abort_unless(count($words) === ($data['last'] ?? $data['index']) - $data['index'] + 1,422);
            foreach ($words as $i=>$word) $changes[$data['index']+$i] = $word;
        }
        // New admin submissions edit directly unless timing was explicitly requested.
        $data['native_lyrics'] = (bool) ($data['native_lyrics'] ?? (isset($data['changes']) && empty($data['single_window'])));
        $join=!empty($data['join_lines']);
        if ($join) {
            $data['native_lyrics']=true;
            unset($data['passage'],$data['single_window']);
        }
        ksort($changes,SORT_NUMERIC);
        if (!empty($data['passage']) && (int)array_key_last($changes) - (int)array_key_first($changes) + 1 !== count($changes)) {
            return back()->withInput()->withErrors(['changes'=>__('changes.passage')]);
        }
        $job = DB::transaction(function () use ($clip,$changes,$data) {
            AccountWriteGuard::lock($clip->user_id);
            if ($pending = StudioChange::active($clip,true)) return $pending;
            $id = \Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,"fix:$clip->id:".$data['token'])->toString();
            if ($existing = GenerationJob::where('user_id',$clip->user_id)->find($id)) return $existing;
            $audio = SongTakes::primary($clip);
            if ($audio->id !== $data['audio']) return null;
            $editor = SongTakes::panel($clip,$audio);
            if ((!$editor || $editor['local']) && $data['native_lyrics']) return null;
            abort_unless($editor,404);
            if (!empty($editor['joined']) && empty($data['join_lines'])) return null;
            $marks=[];
            if (isset($data['mark_from'],$data['mark_to'])) {
                $number=(int)$data['mark_line'];
                if (!isset($changes[$number-1]) || $data['mark_to']>$audio->duration_seconds+.5) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['changes'=>__('changes.mark_help')]);
                }
                $marks[$number]=[(float)$data['mark_from'],(float)$data['mark_to']];
            }
            $diff = [];
            foreach ($changes as $index=>$value) {
                $new = trim($value);
                abort_unless(is_int($index) && isset($editor['lines'][$index]) && preg_match('/[\pL\pN]/u',$new) && mb_strlen($new)<=1000,422);
                $old = $editor['lines'][$index]['text'];
                // A checked line can carry a reading without changing the written poem.
                if (!empty($data['pronounce'][$index]) && $old !== $new) {
                    $diff[] = ['index'=>$index,'old'=>$old,'new'=>$old,'reading'=>$new];
                    continue;
                }
                if ($old !== $new || isset($data['changes'])) $diff[] = compact('index','old','new');
            }
            abort_unless($diff,422);
            $job = new GenerationJob(['user_id'=>$clip->user_id,'clip_id'=>$clip->id,'job_class'=>SingLine::class,
                'request_metadata'=>['join_lines'=>!empty($data['join_lines']),'marks'=>$marks,'native_lyrics'=>$data['native_lyrics'],
                    'single_window'=>isset($data['passage']) && !$data['native_lyrics'] || (bool)($data['single_window'] ?? false)],
                'ai_provider'=>'lyria','status'=>'pending','progress_stage'=>'queued','credits_reserved'=>0]);
            $job->id = $id;
            $job->save();
            StudioChange::attach($job,$clip,'fix',$diff);
            return $job;
        });
        if (!$job) return redirect(route('studio.show',$clip).'#fix-line')
            ->with('error',__($data['native_lyrics'] ? 'studio_change.incompatible' : 'studio_change.failed'));
        if ($job->wasRecentlyCreated) {
            $work = new SingLine($clip->user_id,$clip->id,$data['audio'],$job->id,0,'',$job->id);
            try {
                dispatch($work)->onQueue('ai-generation');
            } catch (\Throwable $error) {
                $work->failed($error);
            }
        }
        return redirect(StudioChange::destination($job));
    }

    public function keep(Request $request, Clip $clip)
    {
        $this->check($request, $clip);
        if ($pending = StudioChange::active($clip)) return redirect(StudioChange::destination($pending));
        $data = $request->validate(['audio'=>'required|uuid','choice'=>'required|in:old,new,back',
            'version'=>'required|uuid']);
        SongTakes::write($clip->user_id, $clip->id, $data['audio'], function ($current,$audio,$job,$state) use ($data) {
            $back = $data['choice'] === 'back';
            abort_if(($state['status'] ?? '') === 'working',409);
            if ($back) {
                abort_if(isset($state['candidate']),409);
            } else {
                abort_unless(($state['candidate'] ?? null) === $data['version'],409);
            }
            if ($data['choice'] !== 'old') {
                SongTakes::activate($current,$audio,$job,$data['version'],$back);
            }

            return ['used'=>$state['used'] ?? []];
        });

        return to_route('studio.show',$clip);
    }
}
