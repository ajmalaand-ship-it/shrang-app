<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Capture before global trimming; only a confirmed Pashto controller restores these fields. */
final class PreservePashtoLyrics
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') && $request->is('create/song', 'create/pronunciation-preview', 'studio/*/audio/regenerate')) {
            $request->attributes->set(self::class, $request->only(['lyrics', 'singing_version']));
        }

        return $next($request);
    }

    public static function restore(Request $request): void
    {
        $request->merge($request->attributes->get(self::class, []));
    }
}
