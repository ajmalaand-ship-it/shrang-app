<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PublicPageUrls
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->decodedPath();
        $legacy = $request->is('lang', 'lang/*');
        if (($request->isMethod('GET') || $request->isMethod('HEAD')) && (stripos($path, 'remote.xhtml') !== false
            || preg_match('~^[a-z]+[0-9]+/[a-z0-9]{5}-[0-9]+$~iD', $path))) {
            $response = response('', 410);
        } else {
            $response = $next($request);
        }

        if ($legacy || ($response->getStatusCode() === 404 && ! $response->headers->has('X-Robots-Tag'))) {
            $response->headers->set('X-Robots-Tag', 'noindex');
        }

        return $response;
    }
}
