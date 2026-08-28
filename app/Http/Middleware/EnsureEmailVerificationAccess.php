<?php

namespace App\Http\Middleware;

use App\Services\EmailVerificationPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailVerificationAccess
{
    private const ALLOWED_ROUTES = [
        'verification.notice',
        'verification.send',
        'verification.verify',
        'logout',
    ];

    public function __construct(private readonly EmailVerificationPolicy $policy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->hasVerifiedEmail() || ! $this->policy->restrictsUnverifiedUsers()) {
            return $next($request);
        }

        if (in_array($request->route()?->getName(), self::ALLOWED_ROUTES, true)) {
            return $next($request);
        }

        return redirect()->route('verification.notice')
            ->with('error', 'Please verify your email address before using Shrang.');
    }
}
