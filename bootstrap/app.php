<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\AuditLogMiddleware;
use App\Http\Middleware\CdnCacheHeaders;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureEmailVerificationAccess;
use App\Http\Middleware\RequireVerifiedEmailForGeneration;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('web')
                ->group(base_path('routes/admin.php'));
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));
            Route::prefix('webhooks')
                ->group(base_path('routes/webhooks.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(\App\Http\Middleware\PreservePashtoLyrics::class);
        $middleware->web(replace: [\Illuminate\Session\Middleware\StartSession::class => \App\Http\Middleware\DeletionAwareSession::class]);
        $middleware->web(append: [
            SetLocale::class,
            EnsureActiveAccount::class,
            EnsureEmailVerificationAccess::class,
        ]);
        $middleware->alias([
            'admin' => AdminMiddleware::class,
            'audit' => AuditLogMiddleware::class,
            'cdn' => CdnCacheHeaders::class,
            'verified.generation' => RequireVerifiedEmailForGeneration::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['cf-turnstile-response']);
    })->create();
