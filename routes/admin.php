<?php

use App\Http\Controllers\Admin\AiSettingsController;
use App\Http\Controllers\Admin\AiUsageController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\ClipController;
use App\Http\Controllers\Admin\CreditPackageController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DiscoverController;
use App\Http\Controllers\Admin\JobMonitorController;
use App\Http\Controllers\Admin\LanguageHintController;
use App\Http\Controllers\Admin\ModerationController;
use App\Http\Controllers\Admin\NoteController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PashtoTestController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VoiceTestController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin', 'audit'])->group(function () {

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::view('/error-messages', 'pages.admin.error-messages', [
        'messages' => \App\Services\GenerationErrorCatalog::MESSAGES,
    ])->withoutMiddleware('audit')->name('error-messages');

    Route::get('/voice-test', [VoiceTestController::class, 'index'])->withoutMiddleware('audit')->name('voice-test.index');
    Route::get('/voice-test/{take}/audio', [VoiceTestController::class, 'audio'])->withoutMiddleware('audit')->name('voice-test.audio');
    Route::post('/voice-test/{take}/vote', [VoiceTestController::class, 'vote'])->withoutMiddleware('audit')->name('voice-test.vote');

    Route::get('/pashto-test', [PashtoTestController::class, 'index'])->withoutMiddleware('audit')->name('pashto-test.index');
    Route::get('/pashto-test/harakat-reliability/audio', [PashtoTestController::class, 'reliabilityAudio'])
        ->withoutMiddleware('audit')->name('pashto-test.reliability-audio');
    Route::post('/pashto-test/harakat-reliability/rating', [PashtoTestController::class, 'reliabilityRating'])
        ->withoutMiddleware('audit')->name('pashto-test.reliability-rating');
    Route::post('/pashto-test/harakat/{line}', [PashtoTestController::class, 'harakatRating'])
        ->where('line', 'line-[1-8]')->withoutMiddleware('audit')->name('pashto-test.harakat-rating');
    Route::get('/pashto-test/three-minute/audio/{slot?}', [PashtoTestController::class, 'threeMinuteAudio'])
        ->whereIn('slot', ['structured-1', 'structured-2', 'poem3-1', 'poem3-2'])->withoutMiddleware('audit')->name('pashto-test.three-minute-audio');
    Route::post('/pashto-test/three-minute/rating/{slot?}', [PashtoTestController::class, 'threeMinuteRating'])
        ->whereIn('slot', ['structured-1', 'structured-2', 'poem3-1', 'poem3-2'])->withoutMiddleware('audit')->name('pashto-test.three-minute-rating');
    Route::get('/pashto-test/{pair}/audio/{side}', [PashtoTestController::class, 'audio'])
        ->whereIn('side', ['A', 'B'])->withoutMiddleware('audit')->name('pashto-test.audio');
    Route::get('/pashto-test/sixty/audio/{slot}', [PashtoTestController::class, 'sixtyAudio'])
        ->where('slot', 'poem-[12]-v[123]-t[12]')->withoutMiddleware('audit')->name('pashto-test.sixty-audio');
    Route::get('/pashto-test/sixty/{poem}/song/{number}.mp3', [PashtoTestController::class, 'sixtySong'])
        ->where(['poem' => '(?:poem-[12]|script)', 'number' => '[1-6]'])->withoutMiddleware('audit')->name('pashto-test.sixty-song');
    Route::post('/pashto-test/sixty/{poem}/song/{number}/rating', [PashtoTestController::class, 'sixtyRating'])
        ->where(['poem' => '(?:poem-[12]|script)', 'number' => '[1-6]'])->withoutMiddleware('audit')->name('pashto-test.sixty-rating');
    Route::post('/pashto-test/{category}/{id}', [PashtoTestController::class, 'save'])
        ->whereIn('category', ['marks', 'pairs', 'reference'])->withoutMiddleware('audit')->name('pashto-test.save');

    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');

    // Temporary owner-only Step 12 review; no public or generation entry point.
    Route::get('/lyric-sync-test', [\App\Http\Controllers\Admin\LyricSyncTestController::class, 'index'])->name('lyric-sync-test.index');
    Route::get('/lyric-sync-test/reel-proof/{renderer}', [\App\Http\Controllers\Admin\LyricSyncTestController::class, 'reelProof'])
        ->whereIn('renderer', ['ffmpeg', 'chromium'])->withoutMiddleware('audit')->name('lyric-sync-test.reel-proof');
    Route::get('/lyric-sync-test/lyric-wave/{song}', [\App\Http\Controllers\Admin\LyricSyncTestController::class, 'lyricWavePreview'])
        ->where('song', 'song-[1-5]')->withoutMiddleware('audit')->name('lyric-sync-test.lyric-wave');
    Route::get('/lyric-sync-test/templates/{song}/{template}', [\App\Http\Controllers\Admin\LyricSyncTestController::class, 'templatePreview'])
        ->where('song', 'song-[124]')->whereIn('template', array_keys(\App\Services\Reels\ReelTemplates::LYRICS))
        ->withoutMiddleware('audit')->name('lyric-sync-test.template');
    Route::get('/lyric-sync-test/legacy-comparison/{phase}', [\App\Http\Controllers\Admin\LyricSyncTestController::class, 'legacyComparison'])
        ->whereIn('phase', ['before', 'after'])->withoutMiddleware('audit')->name('lyric-sync-test.legacy-comparison');
    Route::get('/lyric-sync-test/design-stills/{still}', [\App\Http\Controllers\Admin\LyricSyncTestController::class, 'designStill'])
        ->whereIn('still', ['badge-dark', 'badge-orange', 'cinematic-fonts'])->withoutMiddleware('audit')->name('lyric-sync-test.design-still');
    Route::get('/lyric-sync-test/watermark-preview/{mode}', [\App\Http\Controllers\Admin\LyricSyncTestController::class, 'watermarkPreview'])
        ->whereIn('mode', ['brand', 'clean', 'name'])->withoutMiddleware('audit')->name('lyric-sync-test.watermark');
    Route::get('/lyric-sync-test/{song}/audio', [\App\Http\Controllers\Admin\LyricSyncTestController::class, 'audio'])->where('song', 'song-[1-5]')->name('lyric-sync-test.audio');
    Route::post('/lyric-sync-test/{song}/vote', [\App\Http\Controllers\Admin\LyricSyncTestController::class, 'vote'])->where('song', 'song-[1-5]')->middleware('throttle:30,1')->name('lyric-sync-test.vote');

    Route::resource('notes', NoteController::class)->except(['create', 'show']);
    Route::patch('/notes/{note}/status', [NoteController::class, 'status'])->name('notes.status');

    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
    Route::post('/users/{user}/ban', [UserController::class, 'toggleBan'])->name('users.ban');
    Route::post('/users/{user}/credits', [UserController::class, 'adjustCredits'])
        ->withoutMiddleware('audit')
        ->name('users.credits');

    Route::get('/clips', [ClipController::class, 'index'])->name('clips.index');
    Route::post('/clips/{clip}/publish', [ClipController::class, 'publish'])->name('clips.publish');
    Route::post('/clips/{clip}/unpublish', [ClipController::class, 'unpublish'])->name('clips.unpublish');
    Route::get('/moderation', [ModerationController::class, 'index'])->name('moderation.index');
    Route::post('/moderation/{report}/review', [ModerationController::class, 'startReview'])->withoutMiddleware('audit')->name('moderation.review');
    Route::post('/moderation/{report}/dismiss', [ModerationController::class, 'dismiss'])->withoutMiddleware('audit')->name('moderation.dismiss');
    Route::post('/moderation/{report}/hide', [ModerationController::class, 'hide'])->withoutMiddleware('audit')->name('moderation.hide');
    Route::post('/moderation/{report}/restore', [ModerationController::class, 'restore'])->withoutMiddleware('audit')->name('moderation.restore');

    Route::get('/jobs', [JobMonitorController::class, 'index'])->name('jobs.index');
    Route::post('/jobs/{job}/retry', [JobMonitorController::class, 'retry'])->name('jobs.retry');

    Route::get('/ai-usage', [AiUsageController::class, 'index'])->name('ai-usage.index');

    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/email-verification', [SettingsController::class, 'updateEmailVerification'])
        ->name('settings.email-verification.update');

    Route::get('/ai', [AiSettingsController::class, 'index'])->name('ai.index');
    Route::post('/ai', [AiSettingsController::class, 'update'])->name('ai.update');

    Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');

    Route::get('/language-hints', [LanguageHintController::class, 'index'])->name('language-hints.index');
    Route::post('/language-hints', [LanguageHintController::class, 'store'])->name('language-hints.store');
    Route::get('/language-hints/{languageHint}/edit', [LanguageHintController::class, 'edit'])->name('language-hints.edit');
    Route::put('/language-hints/{languageHint}', [LanguageHintController::class, 'update'])->name('language-hints.update');
    Route::patch('/language-hints/{languageHint}/toggle', [LanguageHintController::class, 'toggle'])->name('language-hints.toggle');
    Route::patch('/language-hints/{languageHint}/approve', [LanguageHintController::class, 'approve'])->name('language-hints.approve');
    Route::patch('/language-hints/{languageHint}/unapprove', [LanguageHintController::class, 'unapprove'])->name('language-hints.unapprove');
    Route::patch('/language-hints/{languageHint}/retire', [LanguageHintController::class, 'retire'])->name('language-hints.retire');
    Route::post('/language-hints/preview', [LanguageHintController::class, 'preview'])->withoutMiddleware('audit')->name('language-hints.preview');
    Route::delete('/language-hints/{languageHint}', [LanguageHintController::class, 'destroy'])->name('language-hints.destroy');

    Route::get('/packages', [CreditPackageController::class, 'index'])->name('packages.index');
    Route::post('/packages', [CreditPackageController::class, 'store'])->name('packages.store');
    Route::patch('/packages/{package}', [CreditPackageController::class, 'update'])->name('packages.update');
    Route::patch('/packages/{package}/state', [CreditPackageController::class, 'setState'])->name('packages.state');
    Route::delete('/packages/{package}', [CreditPackageController::class, 'destroy'])->name('packages.destroy');
    Route::get('/discover', [DiscoverController::class, 'index'])->name('discover.index');
    Route::post('/discover/{clip}/feature', [DiscoverController::class, 'feature'])->name('discover.feature');
    Route::delete('/discover/{clip}/unfeature', [DiscoverController::class, 'unfeature'])->name('discover.unfeature');
    Route::patch('/discover/{clip}/pin', [DiscoverController::class, 'pin'])->name('discover.pin');
    Route::patch('/discover/{clip}/block', [DiscoverController::class, 'block'])->name('discover.block');
    Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::get('/payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
    Route::post('/payments/{payment}/refund', [PaymentController::class, 'refund'])->name('payments.refund');
});
