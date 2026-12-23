<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Capture before global trimming; song submission and regeneration restore the original lyrics. */
final class PreserveSongLyrics
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') && $request->is('create/song', 'create/narration', 'studio/*/audio/regenerate')) {
            $request->attributes->set(self::class, $request->only(['lyrics']));
        }

        return $next($request);
    }

    public static function restore(Request $request): void
    {
        $request->merge($request->attributes->get(self::class, []));
    }
}
