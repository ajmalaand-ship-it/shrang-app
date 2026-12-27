<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Jobs\SingLine;
use App\Models\Clip;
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
        abort_unless($clip->user_id === $request->user()->id, 403);
    }

    public function sing(Request $request, Clip $clip)
    {
        $this->check($request, $clip);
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

    public function keep(Request $request, Clip $clip)
    {
        $this->check($request, $clip);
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
