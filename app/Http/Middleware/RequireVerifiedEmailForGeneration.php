<?php

namespace App\Http\Middleware;

use App\Services\EmailVerificationPolicy;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireVerifiedEmailForGeneration
{
    public function __construct(private readonly EmailVerificationPolicy $policy) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->user()->hasVerifiedEmail()
            && $this->policy->requiresVerificationForGeneration()) {
            return redirect()->route('verification.notice')
                ->with('error', 'Verify your email address before starting a generation.');
        }

        return $next($request);
    }
}
