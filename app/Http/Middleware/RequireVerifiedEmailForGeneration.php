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
                ->with('error', __('ui.notices_labels.requireverifiedemailforgeneration_verify_your_email_address_before_starting'));
        }

        return $next($request);
    }
}
