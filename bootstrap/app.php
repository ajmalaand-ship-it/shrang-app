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
        $middleware->prepend(\App\Http\Middleware\PublicPageUrls::class);
        $middleware->redirectGuestsTo([\App\Services\InterfaceLinks::class, 'guestDestination']);
        $middleware->trimStrings(except: [
            fn (\Illuminate\Http\Request $request) =>
                $request->is('admin/music-lab/lyria/*')
                || ($request->isMethod('POST') && $request->is('admin/music-lab/review') && $request->input('provider') === 'gemini_tts')
                || ($request->isMethod('POST') && $request->is('admin/pashto-pronunciation/preview', 'admin/pashto-pronunciation/words', 'admin/dari-pronunciation/preview', 'admin/dari-pronunciation/words'))
                || ($request->isMethod('PUT') && $request->is('admin/pashto-pronunciation/words/*', 'admin/dari-pronunciation/words/*')),
        ]);
        $middleware->prepend(\App\Http\Middleware\PreserveSongLyrics::class);
        $middleware->encryptCookies(except: [\App\Services\GoogleMeasurement::CONSENT_COOKIE]);
        $middleware->web(replace: [\Illuminate\Session\Middleware\StartSession::class => \App\Http\Middleware\DeletionAwareSession::class]);
        $middleware->web(append: [
            SetLocale::class,
            \App\Http\Middleware\CaptureFirstCampaign::class,
            EnsureActiveAccount::class,
            EnsureEmailVerificationAccess::class,
            \App\Http\Middleware\RequireSongLanguage::class,
        ]);
        $middleware->alias([
            'admin' => AdminMiddleware::class,
            'audit' => AuditLogMiddleware::class,
            'cdn' => CdnCacheHeaders::class,
            'verified.generation' => RequireVerifiedEmailForGeneration::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Unmatched URLs never enter the web group. Resolve the same session and
        // language as a normal page without registering a route that masks 405s.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $error, \Illuminate\Http\Request $request) {
            if (! $request->route() && $request->isMethodSafe() && ! $request->expectsJson()) {
                return app(\Illuminate\Pipeline\Pipeline::class)->send($request)->through([
                    \Illuminate\Cookie\Middleware\EncryptCookies::class,
                    \App\Http\Middleware\DeletionAwareSession::class,
                    SetLocale::class,
                ])->then(fn () => response()->view('errors.404', status: 404));
            }
        });
        $exceptions->render(function (\Illuminate\Validation\ValidationException $error, \Illuminate\Http\Request $request) {
            if ($request->user()?->isAdmin() && ! $request->expectsJson()
                && ! $request->isMethod('GET') && $request->routeIs('admin.pashto-pronunciation.*', 'admin.dari-pronunciation.*')) {
                return app(\App\Http\Controllers\Admin\PashtoPronunciationController::class)->invalidForm($request, $error);
            }
        });
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $error, \Illuminate\Http\Request $request) {
            $admin = $request->user();
            if ($admin?->isAdmin() && $admin->is_active && ! $request->expectsJson()
                && $request->routeIs('admin.pashto-pronunciation.preview', 'admin.dari-pronunciation.preview')) {
                return app(\App\Http\Controllers\Admin\PashtoPronunciationController::class)->limitedCheck($request, $error->getHeaders());
            }
        });
        $exceptions->respond(function ($response, Throwable $error, Illuminate\Http\Request $request) {
            if ($response->getStatusCode() === 500) {
                try {
                    app(App\Support\PageErrorAlert::class)->send($request, $error);
                } catch (Throwable) {
                    // An alert failure must never replace the original response.
                    error_log('Shrang page error alert unavailable.');
                }
            }

            return $response;
        });
        $exceptions->dontFlash(['cf-turnstile-response']);
    })->create();
