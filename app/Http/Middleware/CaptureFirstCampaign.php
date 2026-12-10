<?php

namespace App\Http\Middleware;

use App\Services\GoogleMeasurement;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Js;
use Symfony\Component\HttpFoundation\Response;

final class CaptureFirstCampaign
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! GoogleMeasurement::enabled() || $request->is('admin', 'admin/*')) {
            return $next($request);
        }
        if ($request->user()) {
            if ($request->hasCookie(GoogleMeasurement::CAMPAIGN_COOKIE)) {
                Cookie::expire(GoogleMeasurement::CAMPAIGN_COOKIE);
            }

            $response = $next($request);
            if ($response->isSuccessful() && $request->isMethod('GET')
                && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
                && is_string($html = $response->getContent())
                && ($position = strpos($html, GoogleMeasurement::EVENTS_PLACEHOLDER)) !== false) {
                $consent = app(GoogleMeasurement::class)->consent($request);
                $events = ($consent['choice'] ?? $consent['default']) === 'granted'
                    ? app(GoogleMeasurement::class)->events($request) : [];
                $response->setContent(substr_replace($html, Js::from($events)->toHtml(),
                    $position, strlen(GoogleMeasurement::EVENTS_PLACEHOLDER)));
                $response->headers->set('Cache-Control', 'private, no-store');
            }

            return $response;
        }
        $measurement = app(GoogleMeasurement::class);
        $consent = $measurement->consent($request);
        if (($consent['choice'] ?? $consent['default']) === 'granted') {
            if (! $request->hasCookie(GoogleMeasurement::CAMPAIGN_COOKIE) && ($campaign = $measurement->campaign($request))) {
                Cookie::queue(GoogleMeasurement::CAMPAIGN_COOKIE, json_encode($campaign, JSON_THROW_ON_ERROR),
                    GoogleMeasurement::COOKIE_MINUTES, '/', null, $request->isSecure(), true, false, 'lax');
            }
        } elseif ($request->hasCookie(GoogleMeasurement::CAMPAIGN_COOKIE)) {
            Cookie::expire(GoogleMeasurement::CAMPAIGN_COOKIE);
        }

        return $next($request);
    }
}
