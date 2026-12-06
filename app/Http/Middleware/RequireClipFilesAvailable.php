<?php

namespace App\Http\Middleware;

use App\Models\Clip;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireClipFilesAvailable
{
    public function handle(Request $request, Closure $next): Response
    {
        $clip = $request->route('clip');
        abort_if($clip instanceof Clip && $clip->filesUnavailable(), 404);

        return $next($request);
    }
}
