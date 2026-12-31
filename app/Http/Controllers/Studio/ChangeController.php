<?php

namespace App\Http\Controllers\Studio;

use App\Http\Controllers\Controller;
use App\Models\{Clip, GenerationJob, MediaAsset};
use App\Services\{AccountWriteGuard, SongTakes, StudioChange};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ChangeController extends Controller
{
    public function result(Request $request, GenerationJob $generationJob)
    {
        $job = $generationJob;
        $data = $job->request_metadata['studio_change'] ?? null;
        abort_unless($data && $request->user()->isAdmin() && $job->user_id === auth()->id(),404);
        $clip = Clip::where('user_id',auth()->id())->findOrFail($data['source']);
        $this->authorize('update',$clip);
        abort_if($clip->filesUnavailable() || $clip->moderation_status !== 'active',404);
        if ($job->status !== 'done' || isset($data['choice'])) return redirect(StudioChange::destination($job));
        if ($request->isMethod('post')) {
            $choice = $request->validate(['choice'=>'required|in:old,new,both'])['choice'];
            StudioChange::choose($job,$clip,$choice);
            return to_route('studio.show',$clip);
        }
        [$old,$new] = StudioChange::pair($job,$clip);
        return response()->view('pages.studio.change',compact('clip','job','old','new','data'))
            ->header('Cache-Control','private, no-store');
    }

    public function restore(Clip $clip, MediaAsset $asset)
    {
        $this->authorize('update',$clip);
        abort_unless(StudioChange::enabled($clip),404);
        return DB::transaction(function () use ($clip,$asset) {
            AccountWriteGuard::lock($clip->user_id);
            if ($active = StudioChange::active($clip,true)) return redirect(StudioChange::destination($active));
            $clip->refresh();
            abort_if($clip->filesUnavailable() || $clip->moderation_status !== 'active',404);
            $asset = $clip->mediaAssets()->where('user_id',$clip->user_id)->where('type','song_audio')
                ->where('lifecycle_status','ready')->where(fn($q)=>$q->whereNotNull('generation_job_id')->orWhere('metadata->unlinked_original',true))->findOrFail($asset->id);
            if (!$asset->is_primary) StudioChange::activate($clip,SongTakes::primary($clip),$asset);
            return to_route('studio.show',$clip);
        });
    }
}
