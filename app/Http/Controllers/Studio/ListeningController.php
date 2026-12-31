<?php

namespace App\Http\Controllers\Studio;

use App\Models\{Clip, GenerationJob};
use App\Services\{LineJoin, StudioAccess};
use Illuminate\Http\Request;

final class ListeningController
{
    public function __invoke(Request $request, string $package, ?string $slot = null)
    {
        $user=$request->user();
        abort_unless($request->isSecure() && $user->isAdmin() && StudioAccess::enabled($user)
            && $user->is_active && $user->email_verified_at && !$user->is_test && !$user->deletion_started_at,404);
        $headers=['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow, noarchive',
            'X-Content-Type-Options'=>'nosniff','Referrer-Policy'=>'no-referrer'];
        if (str_starts_with($package,'job-')) {
            $job=GenerationJob::whereUserId($user->id)->findOrFail(substr($package,4));
            $m=$job->request_metadata;
            abort_unless($slot===null && !empty($m['studio_preview']) && isset($m['studio_return']),404);
            $source=$this->source($user->id,$m['version_source']);
            return response()->file(LineJoin::path($source,...$m['studio_return']),$headers+['Content-Type'=>'audio/mpeg']);
        }
        $dir=storage_path('app/owner-reviews/'.$package);
        abort_unless(is_dir($dir) && !is_link($dir) && is_file($dir.'/review.json'),404);
        $review=json_decode(file_get_contents($dir.'/review.json'),true);
        abort_unless(($review['expires']??0)>time() && hash_equals($review['owner']??'',hash('sha256',(string)$user->id)),404);
        if ($slot!==null) {
            abort_unless(isset($review['tracks'][$slot]),404);
            $this->source($user->id,$review['tracks'][$slot]['clip']);
            $path=$dir.'/'.$slot.'.mp3';
            abort_unless(is_file($path) && !is_link($path),404);
            return response()->file($path,$headers+['Content-Type'=>'audio/mpeg']);
        }
        return response()->view('pages.studio.listening',compact('review','package'),200,$headers);
    }

    private function source(string $owner,string $id): Clip
    {
        $clip=Clip::whereUserId($owner)->whereModerationStatus('active')->findOrFail($id);
        abort_if($clip->filesUnavailable(),404);
        return $clip;
    }
}
