<?php

namespace App\Http\Controllers\Studio;

use App\Services\SingingTiming;
use App\Models\{Clip, GenerationJob, MediaAsset};
use App\Services\{AccountWriteGuard, MediaStorageService, SongChanges, SongControls, SongTakes};
use App\Services\Reels\{ClipLyricTiming, LyricTiming};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt, DB, Storage};
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

final class SingController
{
    public static function card(Clip $clip, MediaAsset $audio, array $tools): ?array
    {
        if ($clip->isNarration() || $clip->user_id !== auth()->id() || $clip->moderation_status !== 'active'
            || $clip->status !== 'ready' || $clip->filesUnavailable()) return null;
        $job = $clip->generationJobs()->where('user_id',$clip->user_id)->find($audio->generation_job_id);
        if (($job?->request_metadata['effective_model'] ?? '') !== 'lyria-4') return null;
        if (($job->request_metadata['song_change'] ?? '') === 'instrumental') {
            $source = Clip::where('user_id',$clip->user_id)->where('status','ready')->where('moderation_status','active')
                ->find($job->request_metadata['version_source'] ?? null);
            if (!$source || $source->filesUnavailable()) return null;
            $original = $source->mediaAssets()->where('type','song_audio')->where('is_primary',true)
                ->where('lifecycle_status','ready')->first();
            if (!$original || !self::backing($source,$original)) return null;
            return [$source,0];
        }
        if (self::backing($clip,$audio)) return [$clip,0];
        if (in_array('instrumental',$tools['groups']['stems'] ?? [],true)) return [$clip,$tools['price']];
        return $clip->mediaAssets()->where('metadata->private_singing',true)->exists() ? [$clip,0] : null;
    }

    public static function backing(Clip $clip, MediaAsset $audio): ?MediaAsset
    {
        $jobs = GenerationJob::where('user_id',$clip->user_id)->where('status','done')
            ->where('request_metadata->version_source',$clip->id)
            ->where('request_metadata->song_change','instrumental')->latest()->get();
        foreach ($jobs as $job) {
            $source = $job->request_metadata['source_audio'] ?? null;
            // Older separations predate take IDs. Never guess after a take change.
            if ($source ? $source !== $audio->id :
                ($audio->created_at > $job->created_at || $clip->mediaAssets()->where('type','song_audio')->where('generation_job_id',$audio->generation_job_id)->count() !== 1)) continue;
            $child = $job->clip;
            if (!$child || $child->user_id !== $clip->user_id || $child->filesUnavailable()
                || $child->status !== 'ready' || $child->moderation_status !== 'active') continue;
            $asset = $child->mediaAssets()->where('generation_job_id',$job->id)->where('user_id',$clip->user_id)
                ->where('type','song_audio')->where('is_primary',true)->where('is_temp',false)
                ->where('lifecycle_status','ready')->first();
            if ($asset && is_file(app(MediaStorageService::class)->path($asset))) return $asset;
        }
        return null;
    }

    public function __invoke(Request $request, Clip $clip, MediaStorageService $storage)
    {
        $user = $request->user();
        abort_unless($user?->isAdmin() && $user->is_active && $user->id === $clip->user_id
            && app(SongControls::class)->permits('sing',true) && $clip->status === 'ready'
            && $clip->moderation_status === 'active' && !$clip->filesUnavailable(),404);
        $audio = SongTakes::primary($clip);
        $mixes = $clip->mediaAssets()->where('user_id',$user->id)->where('type','uploaded_audio')
            ->where('metadata->private_singing',true)->where('lifecycle_status','ready')->latest();
        if ($request->isMethod('get') && $request->query('mix')) {
            $asset = $mixes->findOrFail($request->query('mix'));
            $bytes = Crypt::decryptString(file_get_contents($storage->path($asset)));
            $size = strlen($bytes);
            $headers = ['Content-Type'=>'audio/mpeg','Cache-Control'=>'private, no-store','Accept-Ranges'=>'bytes'];
            if (preg_match('/^bytes=(\d+)-(\d*)$/D',$request->header('Range',''),$range)) {
                $first = (int)$range[1];
                $last = $range[2] === '' ? $size-1 : min((int)$range[2],$size-1);
                if ($first > $last) return response('',416,['Content-Range'=>"bytes */$size"]);
                return response(substr($bytes,$first,$last-$first+1),206,$headers + [
                    'Content-Range'=>"bytes $first-$last/$size", 'Content-Length'=>$last-$first+1]);
            }
            return response($bytes,200,$headers + ['Content-Length'=>$size]);
        }
        $job = $clip->generationJobs()->where('user_id',$user->id)->where('status','done')->findOrFail($audio->generation_job_id);
        abort_unless(($job->request_metadata['effective_model'] ?? '') === 'lyria-4',404);
        abort_if(($job->request_metadata['song_change'] ?? '') === 'instrumental' || $clip->isNarration(),404);
        $backing = self::backing($clip,$audio);
        if ($request->isMethod('post')) {
            abort_unless($backing && $request->query('track') === $backing->id,409);
            if (!$request->boolean('timing')) return $this->save($request,$clip,$audio,$backing,$storage);
        }
        $tools = SongChanges::options($clip,$audio,$user);
        $mixes = $mixes->get();
        $canMake = in_array('instrumental',$tools['groups']['stems'] ?? [],true);
        abort_unless($backing || $canMake || $mixes->isNotEmpty(),404);
        $take = SongTakes::snapshot($clip,$audio,$job);
        $lines = LyricTiming::lines($take['words'] ?: (string)$clip->lyrics_input);
        $duration = (float)$audio->duration_seconds;
        $cache = $clip->ai_metadata['reel_lyric_timing_v1'] ?? [];
        $signature = hash('sha256',json_encode([$audio->id,$clip->language,$lines,round($duration,3)],JSON_THROW_ON_ERROR));
        $cues = ($cache['signature'] ?? '') === $signature
            ? LyricTiming::merge($lines,$cache['gemini'] ?? [],$cache['mms'] ?? [],$duration) : [];
        if (count(array_unique(array_column($cues,'line_id'))) !== count($lines)) {
            $cues = ClipLyricTiming::sungLines($lines,self::plan($take),$duration);
        }
        if ($request->isMethod('post')) {
            try {
                $prepared = app(SingingTiming::class)->prepare($clip,$audio,$backing,$lines,$signature,$cues,$storage);
                return response()->noContent($prepared ? 204 : 422);
            } catch (\Throwable) {
                return response()->noContent(503);
            }
        }
        $saved = $clip->ai_metadata['sing_timing'] ?? [];
        $ready = $backing && ($saved['signature'] ?? null) === $signature
            && ($saved['track'] ?? null) === $backing->id && SingingTiming::complete($lines,$saved['cues'] ?? []);
        $times = collect($ready ? $saved['cues'] : [])->groupBy('line_id');
        $cover = $clip->mediaAssets()->where('type','cover_image')->where('is_primary',true)->where('lifecycle_status','ready')->first();
        return response()->view('pages.studio.sing',compact('clip','audio','backing','tools','canMake','mixes','lines','ready','times','cover'))
            ->header('Cache-Control','private, no-store');
    }

    private static function plan(array $take): string
    {
        try {
            return decrypt($take['edit'])['plan'] ?? '';
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            return '';
        }
    }

    private function save(Request $request, Clip $clip, MediaAsset $audio, MediaAsset $backing, MediaStorageService $storage)
    {
        $request->validate(['gain'=>'required|integer|between:0,200','shift'=>'required|integer|between:-600,600','echo'=>'required|boolean','id'=>'required|uuid']);
        abort_unless($request->header('Content-Type') === 'application/octet-stream',415);
        $voice = $request->getContent();
        abort_unless(strlen($voice) >= 1600 && strlen($voice) <= 15000000 && strlen($voice)%2 === 0,422);
        $gain = $request->integer('gain')/100;
        $shift = $request->integer('shift');
        $fx = $shift < 0 ? 'atrim=start='.(-$shift/1000).',asetpts=PTS-STARTPTS' : "adelay=$shift";
        if ($request->boolean('echo')) $fx .= ',aecho=1:1:115:0.16';
        $filter = "[1:a]$fx,volume={$gain}[v];[0:a][v]amix=inputs=2:duration=first:normalize=0,alimiter=limit=0.96:latency=1";
        $process = new Process(['/usr/bin/ffmpeg','-v','error','-i',$storage->path($backing),
            '-f','s16le','-ar','24000','-ac','1','-i','pipe:0','-filter_complex',$filter,
            '-t','305','-b:a','192k','-f','mp3','pipe:1']);
        $process->setInput($voice)->setTimeout(50)->mustRun();
        $key = 'uploaded-audio/sing/'.$clip->id.'-'.Str::uuid().'.bin';
        $disk = Storage::disk($storage->writeDisk());
        try {
            DB::transaction(function () use ($clip,$audio,$backing,$storage,$key,$disk,$process,$request) {
                $owner = AccountWriteGuard::lock($clip->user_id);
                abort_unless($owner->is_active && $owner->isAdmin() && app(SongControls::class)->permits('sing', true),403);
                $locked = Clip::lockForUpdate()->findOrFail($clip->id);
                abort_unless(!$locked->filesUnavailable() && $locked->status === 'ready' && $locked->moderation_status === 'active'
                    && SongTakes::primary($locked)->id === $audio->id && self::backing($locked,$audio)?->id === $backing->id,409);
                if ($locked->mediaAssets()->where('metadata->sing_id',$request->query('id'))->exists()) return;
                if (!$process->getOutput() || !$disk->put($key,Crypt::encryptString($process->getOutput()))) throw new \RuntimeException('Mix storage failed');
                $locked->mediaAssets()->create(['user_id'=>$locked->user_id,'type'=>'uploaded_audio',
                    ...$storage->canonicalAssetAttributes($locked,$key),'is_primary'=>false,'is_temp'=>false,
                    'mime_type'=>'application/octet-stream','file_size_bytes'=>$disk->size($key),
                    'duration_seconds'=>$backing->duration_seconds,
                    'metadata'=>['private_singing'=>true,'sing_id'=>$request->query('id')]]);
            });
        } catch (\Throwable $error) {
            $disk->delete($key);
            throw $error;
        }
        return response()->json(['saved'=>true]);
    }
}
