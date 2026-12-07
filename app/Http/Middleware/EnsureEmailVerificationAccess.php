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
        return $this->restrictionResponse($request) ?? $next($request);
    }

    public function restrictionResponse(Request $request): ?Response
    {
        $user = $request->user();

        if (! $user || $user->hasVerifiedEmail() || ! $this->policy->restrictsUnverifiedUsers()) {
            return null;
        }

        if (in_array($request->route()?->getName(), self::ALLOWED_ROUTES, true)) {
            return null;
        }

        if ($request->routeIs('api.*')) {
            return response()->json([
                'message' => __('ui.notices_labels.ensureemailverificationaccess_please_verify_your_email_address_before'),
                'code' => 'email_verification_required',
            ], 403);
        }

        return redirect()->route('verification.notice')
            ->with('error', __('ui.notices_labels.ensureemailverificationaccess_please_verify_your_email_address_before'));
    }
}
