<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ClipReportController;
use App\Http\Controllers\Api\ClipStatusController;
use App\Http\Controllers\Api\JobStatusController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\GoogleConfirmationController;
use App\Http\Controllers\Auth\GoogleLinkController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\Creation\BedMusicController;
use App\Http\Controllers\Creation\CreateController;
use App\Http\Controllers\Creation\SongController;
use App\Http\Controllers\Creation\UploadController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiscoverController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\MediaDeliveryController;
use App\Http\Controllers\Payments\CheckoutController;
use App\Http\Controllers\PlayerController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\Studio\AudioController;
use App\Http\Controllers\Studio\ClipController;
use App\Http\Controllers\Studio\CoverController;
use App\Http\Controllers\Studio\ReelController;
use App\Http\Controllers\Studio\UploadedVideoController;
use App\Http\Controllers\SupportController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

// Public
app()->booted(function (): void {
    Route::match(['GET', 'HEAD'], '/storage/{path}', [MediaDeliveryController::class, 'show'])
        ->middleware([
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
        ])
        ->where('path', '.+')
        ->name('media.delivery');
    Route::get('/card-cover/{id}/{width}', [MediaDeliveryController::class, 'card'])
        ->middleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class])
        ->whereUuid('id')->whereIn('width', ['400', '800', '480', '960'])->name('card.cover');
});
Route::get('/{verification}.txt', function (string $verification) {
    abort_unless(hash_equals(\App\Jobs\NotifyIndexNow::verification(), $verification), 404);

    return response($verification, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
})->where('verification', '[a-f0-9]{64}');

Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/lang/{code}', [LanguageController::class, 'switch'])->name('lang.switch');
Route::permanentRedirect('/how-it-works', '/#how');
Route::redirect('/faq', '/help', 301)->name('faq');
Route::post('/player/{slug}/report', [ClipReportController::class, 'store'])->middleware('throttle:10,60')->name('clips.report');
Route::middleware(['auth'])->group(function () {
    Route::get('/progress/{generationJob}', [\App\Http\Controllers\ProgressController::class, 'show'])->name('progress.show');
    Route::post('/progress/{generationJob}/retry', [\App\Http\Controllers\ProgressController::class, 'retry'])->middleware('verified.generation')->name('progress.retry');
    Route::get('/progress/{generationJob}/edit', [\App\Http\Controllers\ProgressController::class, 'edit'])->name('progress.edit');
    Route::get('/studio/job-status/{job}', [JobStatusController::class, 'show'])->name('studio.job.status');
    Route::get('/studio/clip-status/{clip}', [ClipStatusController::class, 'show'])->name('studio.clip.status');
});
Route::post('/discover/{slug}/play', [DiscoverController::class, 'trackPlay'])->name('discover.play');
Route::post('/discover/{slug}/like', [DiscoverController::class, 'like'])->name('discover.like');
Route::post('/discover/{slug}/unlike', [DiscoverController::class, 'unlike'])->name('discover.unlike');
Route::post('/discover/{slug}/download', [DiscoverController::class, 'download'])->name('discover.download');
Route::get('/s/{share_token}/media/{asset}', [MediaDeliveryController::class, 'shared'])->name('media.shared');
Route::get('/s/{share_token}', [PlayerController::class, 'share'])->name('player.share');

$interfaceRoutes = static function (): void {
    Route::get('/', [HomeController::class, 'index'])->name('home');
    Route::post('/pricing/start/{package}', [\App\Http\Controllers\Payments\PricingCheckoutController::class, 'start'])->whereUuid('package')->name('pricing.start');
    Route::get('/about', fn () => view('pages.static.about'))->name('about');
    Route::get('/pricing', fn () => response()->view('pages.static.pricing')->header('Cache-Control', 'private, no-store'))->name('pricing');
    Route::get('/help', [\App\Http\Controllers\HelpController::class, 'index'])->name('help.index');
    Route::prefix('/help/helper')->name('help.helper.')->controller(\App\Http\Controllers\HelpHelperController::class)->group(function () {
        Route::post('/ask', 'ask')->middleware('throttle:60,1')->name('ask');
        Route::post('/contact', 'contact')->middleware('throttle:20,1')->name('contact');
        Route::patch('/{id}/feedback', 'feedback')->whereUuid('id')->middleware('throttle:30,1')->name('feedback');
    });
    Route::get('/help/errors/{key}', [\App\Http\Controllers\HelpController::class, 'error'])->name('help.error');
    Route::get('/help/{topic}', [\App\Http\Controllers\HelpController::class, 'topic'])->name('help.topic');
    Route::get('/help/{topic}/{article}', [\App\Http\Controllers\HelpController::class, 'article'])->name('help.article');
    Route::post('/help/{topic}/{article}/helpful', [\App\Http\Controllers\HelpController::class, 'vote'])->name('help.vote');
    Route::get('/terms', fn () => view('pages.static.terms'))->name('terms');
    Route::get('/privacy', fn () => view('pages.static.privacy'))->name('privacy');
    Route::get('/support', fn () => view('pages.static.support'))->name('support');
    Route::post('/support', [SupportController::class, 'store'])->name('support.store');
    Route::get('/discover', [DiscoverController::class, 'index'])->name('discover');
    Route::get('/styles', [\App\Http\Controllers\StyleController::class, 'index'])->name('styles.index');
    Route::get('/styles/{slug}', [\App\Http\Controllers\StyleController::class, 'show'])->name('styles.show');
    Route::get('/player/{slug}', [PlayerController::class, 'show'])->name('player.show');
    Route::middleware('guest')->group(function (): void {
        Route::get('/login', [LoginController::class, 'show'])
            ->withoutMiddleware('guest')->middleware(\App\Http\Middleware\PreviewGuestPage::class)->name('login');
        Route::post('/login', [LoginController::class, 'store'])->name('login.store');
        Route::get('/register', [RegisterController::class, 'show'])
            ->withoutMiddleware('guest')->middleware(\App\Http\Middleware\PreviewGuestPage::class)->name('register');
        Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:registration')->name('register.store');
        Route::get('/forgot-password', [ForgotPasswordController::class, 'show'])
            ->withoutMiddleware('guest')->middleware(\App\Http\Middleware\PreviewGuestPage::class)->name('password.request');
        Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])->name('password.email');
        Route::get('/reset-password/{token}', [ResetPasswordController::class, 'show'])
            ->withoutMiddleware('guest')->middleware(\App\Http\Middleware\PreviewGuestPage::class)->name('password.reset');
        Route::post('/reset-password', [ResetPasswordController::class, 'store'])->name('password.update');
    });
};
$interfaceRoutes();
foreach (array_keys(config('interface.locales')) as $code) {
    if ($code !== 'en') {
        Route::prefix($code)->name('interface.'.$code.'.')->group($interfaceRoutes);
    }
}

Route::get('/gifts/open/{gift}', [\App\Http\Controllers\Payments\GiftController::class, 'open'])->name('gifts.open');

// Auth — guests only
Route::middleware('guest')->group(function () {
    Route::get('/auth/google/confirm', [GoogleConfirmationController::class, 'show'])->middleware('throttle:30,1,google-confirm-page:')->name('auth.google.confirm');
    Route::post('/auth/google/confirm', [GoogleConfirmationController::class, 'verify'])->middleware('throttle:10,1,google-confirm-code:')->name('auth.google.confirm.verify');
    Route::post('/auth/google/confirm/resend', [GoogleConfirmationController::class, 'resend'])->middleware('throttle:5,1,google-confirm-resend:')->name('auth.google.confirm.resend');
    Route::get('/auth/google', [GoogleController::class, 'redirect'])->middleware('throttle:10,1,google-redirect:')->name('auth.google');
    Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->middleware('throttle:10,1,google-callback:')->name('auth.google.callback');
});

// Logout
Route::post('/logout', [LogoutController::class, 'store'])->name('logout')->middleware('auth');

Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->name('verification.verify');

Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')->name('verification.send');
});

// Authenticated
Route::middleware(['auth'])->group(function () {
    Route::get('/song-language', [\App\Http\Controllers\SongLanguageController::class, 'show'])->name('song-language');
    Route::post('/song-language', [\App\Http\Controllers\SongLanguageController::class, 'store'])->name('song-language.store');

    $workspacePages = static function (): void {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/create', [CreateController::class, 'index'])->name('create');
        Route::get('/studio/{clip}', [ClipController::class, 'show'])->name('studio.show');
        Route::get('/account', [AccountController::class, 'show'])->name('account');
    };
    $workspacePages();
    Route::prefix('fa-ir')->name('interface.fa-ir.')->group($workspacePages);

    Route::post('/create/lyrics/language', [\App\Http\Controllers\Creation\SongController::class, 'language'])->middleware(['verified', 'throttle:60,1'])->name('create.lyrics.language');
    Route::post('/create/lyrics/intent', \App\Http\Controllers\Creation\LyricIntentController::class)->middleware(['verified', 'throttle:lyrics-intent'])->name('create.lyrics.intent');
    Route::post('/create/lyrics', \App\Http\Controllers\Creation\LyricsController::class)->middleware(['verified', 'throttle:lyrics-writing'])->name('create.lyrics');
    Route::get('/create/pricing', \App\Http\Controllers\Creation\PricingController::class)->name('create.pricing');
    Route::get('/create/sample/{language}/{voice}', [\App\Http\Controllers\Admin\NarrationController::class, 'audio'])->name('narration.sample');
    Route::post('/create/narration', [SongController::class, 'narrate'])->middleware(['verified.generation', \App\Http\Middleware\RequireCurrentLegalAcceptance::class])->name('create.narration');
    Route::post('/create/song', [SongController::class, 'store'])->middleware(['verified.generation', \App\Http\Middleware\RequireCurrentLegalAcceptance::class])->name('create.song');
    Route::post('/create/bed', [BedMusicController::class, 'store'])->middleware(['verified.generation', \App\Http\Middleware\RequireCurrentLegalAcceptance::class])->name('create.bed');
    Route::post('/create/upload', [UploadController::class, 'store'])->name('create.upload');

    Route::match(['get','post'],'/studio/change/{generationJob}', [\App\Http\Controllers\Studio\ChangeController::class,'result'])->name('studio.change');
    Route::post('/studio/{clip}/earlier/{asset}', [\App\Http\Controllers\Studio\ChangeController::class,'restore'])->name('studio.earlier');
    Route::post('/studio/{clip}/reuse-lyrics', [ClipController::class, 'reuseLyrics'])->name('studio.reuse-lyrics');
    Route::patch('/studio/{clip}/admin-song-visibility', [ClipController::class, 'changeAdminSongVisibility'])->name('studio.admin-song-visibility');
    Route::patch('/studio/{clip}/rename', [ClipController::class, 'rename'])->name('studio.rename');
    Route::middleware(['verified.generation', \App\Http\Middleware\RequireCurrentLegalAcceptance::class,
        \App\Http\Middleware\RequireClipFilesAvailable::class])->controller(\App\Http\Controllers\Studio\LineController::class)->group(function () {
        Route::post('/studio/{clip}/line', 'sing')->name('studio.line.sing');
        Route::post('/studio/{clip}/line/keep', 'keep')->name('studio.line.keep');
    });
    Route::match(['get','post'], '/studio/{clip}/sing', [ClipController::class,'returnToStudio'])
        ->middleware(['throttle:30,1,studio-sing:', \App\Http\Middleware\RequireClipFilesAvailable::class])->name('studio.sing');
    Route::post('/studio/{clip}/audio/regenerate', [AudioController::class, 'regenerate'])->middleware(['verified.generation', \App\Http\Middleware\RequireCurrentLegalAcceptance::class])->middleware(\App\Http\Middleware\RequireClipFilesAvailable::class)->name('studio.audio.regenerate');
    Route::delete('/studio/{clip}', [ClipController::class, 'destroy'])->name('studio.delete');
    Route::post('/studio/{clip}/cover/automatic', [\App\Http\Controllers\Studio\CoverSelectionController::class,'automatic'])->middleware('verified.generation')->middleware(\App\Http\Middleware\RequireClipFilesAvailable::class)->name('studio.cover.automatic');
    Route::get('/studio/{clip}/cover/versions/{asset}', [\App\Http\Controllers\Studio\CoverSelectionController::class,'preview'])->middleware(\App\Http\Middleware\RequireClipFilesAvailable::class)->name('studio.cover.preview');
    Route::post('/studio/{clip}/cover/versions/{asset}/use', [\App\Http\Controllers\Studio\CoverSelectionController::class,'use'])->middleware(\App\Http\Middleware\RequireClipFilesAvailable::class)->name('studio.cover.use');
    Route::post('/studio/{clip}/cover/versions/{asset}/keep', [\App\Http\Controllers\Studio\CoverSelectionController::class,'keep'])->middleware(\App\Http\Middleware\RequireClipFilesAvailable::class)->name('studio.cover.keep');
    Route::post('/studio/{clip}/cover', [CoverController::class, 'store'])->middleware('verified.generation')->middleware(\App\Http\Middleware\RequireClipFilesAvailable::class)->name('studio.cover');
    Route::post('/studio/{clip}/cover/upload', [CoverController::class, 'upload'])->middleware('throttle:10,1,media-upload:')->middleware(\App\Http\Middleware\RequireClipFilesAvailable::class)->name('studio.cover.upload');
    Route::delete('/studio/{clip}/cover', [CoverController::class, 'destroy'])->name('studio.cover.delete');
    Route::get('/studio/branding/logo', [\App\Http\Controllers\Studio\ReelLogoController::class, 'show'])->name('studio.logo');
    Route::match(['post', 'delete'], '/studio/branding/logo', [\App\Http\Controllers\Studio\ReelLogoController::class, 'update'])
        ->middleware('throttle:10,1,media-upload:')->name('studio.logo.update');
    Route::get('/studio/{clip}/sample/{style}', [ReelController::class, 'sample'])->name('studio.sample');
    Route::post('/studio/{clip}/reel', [ReelController::class, 'store'])->middleware('verified.generation')->middleware(\App\Http\Middleware\RequireClipFilesAvailable::class)->name('studio.reel');
    Route::delete('/studio/{clip}/reel', [ReelController::class, 'destroy'])->name('studio.reel.delete');
    Route::post('/studio/{clip}/video/upload', [UploadedVideoController::class, 'upload'])->middleware('throttle:10,1,media-upload:')->middleware(\App\Http\Middleware\RequireClipFilesAvailable::class)->name('studio.video.upload');
    Route::delete('/studio/{clip}/video', [UploadedVideoController::class, 'destroy'])->name('studio.video.delete');

    Route::get('/credits/gift/pack/{package}', [\App\Http\Controllers\Payments\GiftController::class, 'create'])->name('gifts.create');
    Route::post('/credits/gift/pack/{package}', [\App\Http\Controllers\Payments\GiftController::class, 'store'])->name('gifts.store');
    Route::get('/credits/gift/{gift}', [\App\Http\Controllers\Payments\GiftController::class, 'show'])->name('gifts.show');
    Route::get('/pricing/resume', [\App\Http\Controllers\Payments\PricingCheckoutController::class, 'resume'])->name('pricing.resume');
    Route::post('/account/order-events', \App\Http\Controllers\PurchaseMeasurementController::class)
        ->middleware('throttle:60,1,order-events:')->name('measurement.orders');
    Route::get('/credits', [CheckoutController::class, 'index'])->name('credits');
    Route::post('/credits/checkout', [CheckoutController::class, 'createIntent'])->name('credits.checkout');
    Route::post('/credits/buy', [CheckoutController::class, 'checkout'])->name('credits.buy');
    Route::post('/account/google/connect', [GoogleLinkController::class, 'start'])->middleware('throttle:5,1,google-link-start:')->name('account.google.connect');
    Route::post('/account/google/verify-deletion', [GoogleLinkController::class, 'startDeletion'])->middleware('throttle:5,1,google-delete-start:')->name('account.google.verify-deletion');
    Route::get('/account/google/callback', [GoogleLinkController::class, 'callback'])->middleware('throttle:10,1,google-link-callback:')->name('account.google.callback');
    Route::patch('/account/profile', [AccountController::class, 'updateProfile'])->name('account.profile');
    Route::patch('/account/preferences', [AccountController::class, 'updatePreferences'])->name('account.preferences');
    Route::post('/studio/{clip}/password-reminder/dismiss', [ClipController::class, 'dismissPasswordReminder'])->middleware('throttle:20,1,password-reminder:')->name('studio.password-reminder.dismiss');
    Route::post('/account/password/setup', [AccountController::class, 'requestPasswordSetup'])->middleware('throttle:3,1,account-password-setup:')->name('account.password.setup');
    Route::patch('/account/password', [AccountController::class, 'updatePassword'])->name('account.password');
    Route::delete('/account', [AccountController::class, 'destroy'])->name('account.destroy');
});

foreach (array_keys(config('interface.locales')) as $code) {
    if ($code !== 'en') {
        Route::prefix($code)->group(function () use ($code): void {
            Route::fallback(function (\Illuminate\Http\Request $request) {
                // A GET fallback wins before Laravel checks for other allowed methods.
                foreach (Route::getRoutes()->get('POST') as $route) {
                    if ($route->matches($request, includingMethod: false)) {
                        throw new \Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException(['POST']);
                    }
                }

                return response()->view('errors.404', status: 404);
            })->name('interface.'.$code.'.not-found');
        });
    }
}

// Owner review packages live outside the web root. The URL alone grants no access.
Route::get('/owner-reviews/{package}', static function (\Illuminate\Http\Request $request, string $package) {
    $user = $request->user();
    abort_unless($request->isSecure() && $user->is_active && $user->email_verified_at
        && ! $user->deletion_started_at && ! $user->is_test, 403);

    $directory = storage_path('app/owner-reviews');
    $manifest = $directory.'/'.$package.'.json';
    $archive = $directory.'/'.$package.'.zip';
    abort_unless(is_file($manifest) && ! is_link($manifest) && is_file($archive) && ! is_link($archive), 404);
    $review = json_decode(file_get_contents($manifest), true);
    abort_unless(is_string($review['owner'] ?? null)
        && hash_equals($review['owner'], hash('sha256', (string) $user->getAuthIdentifier()))
        && is_int($review['expires'] ?? null) && now()->timestamp < $review['expires'], 404);

    return response()->download($archive, $package.'.zip', [
        'Content-Type' => 'application/zip',
        'X-Content-Type-Options' => 'nosniff',
        'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        'Referrer-Policy' => 'no-referrer',
        'Cache-Control' => 'private, no-store, max-age=0',
    ])->setPrivate();
})->where('package', '[a-z0-9][a-z0-9-]{0,79}')->middleware(['auth', 'admin'])->name('owner.review');
Route::get('/owner-reviews/{package}/listen/{slot?}', \App\Http\Controllers\Studio\ListeningController::class)
    ->where(['package'=>'[a-z0-9-]{20,80}','slot'=>'[0-9]{1,3}'])
    ->middleware(['auth','admin'])->name('owner.listen');
