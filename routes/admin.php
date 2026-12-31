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
use App\Http\Controllers\Admin\ModerationController;
use App\Http\Controllers\Admin\MusicLabController;
use App\Http\Controllers\Admin\NoteController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PashtoPronunciationController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserEmailController;
use App\Http\Controllers\Admin\UserSongController;
use App\Http\Controllers\MediaDeliveryController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin', 'audit'])->group(function () {

    Route::controller(\App\Http\Controllers\Admin\MusicLibraryController::class)->prefix('music-library')->group(function () {
        Route::get('/', 'index')->name('library');
        Route::post('/', 'store')->name('library.store');
        Route::post('/audience', 'audience')->name('library.audience');
        Route::post('/{id}', 'update')->whereUuid('id')->name('library.update');
        Route::get('/{id}/{track}', 'audio')->whereUuid('id')->whereIn('track',['original','music'])->name('library.audio');
    });

    Route::controller(\App\Http\Controllers\Admin\PopListeningController::class)->prefix("music-lab/pop")->group(function () {
        Route::get("/", "index")->name("pop");
        Route::post("/", "save")->name("pop.save");
        Route::get("/{track}", "audio")->whereIn("track", [1, 2, 3])->name("pop.audio");
    });
    Route::controller(\App\Http\Controllers\Admin\LyriaTestController::class)->prefix("music-lab/lyria-4-test")->group(function () {
        Route::get("/", "index")->name("lyria-test");
        Route::post("/", "save")->name("lyria-test.save");
        Route::get("/{track}", "audio")->whereIn("track", range(1, 8))->name("lyria-test.audio");
    });
    Route::get("/music-lab/listen", [\App\Http\Controllers\Admin\ListeningController::class, "index"])->name("listen");
    Route::post("/music-lab/listen", [\App\Http\Controllers\Admin\ListeningController::class, "save"])->name("listen.save");
    Route::get('/narration', [\App\Http\Controllers\Admin\NarrationController::class, 'index'])->name('narration');
    Route::post('/narration', [\App\Http\Controllers\Admin\NarrationController::class, 'save'])->name('narration.save');

    Route::controller(\App\Http\Controllers\Admin\LabTrialController::class)->prefix('music-lab/lyria')->name('lab-trial.')->group(function () {
        Route::post('/prepare', 'prepare')->name('prepare');
        Route::post('/make', 'make')->name('make');
        Route::post('/{song}/save', 'save')->name('save');
        Route::delete('/{song}', 'delete')->name('delete');
    });

    Route::controller(MusicLabController::class)->prefix('music-lab')->name('music-lab.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/review', 'review')->name('review');
        Route::post('/make', 'make')->name('make');
        Route::get('/{song}/audio', 'audio')->name('audio');
        Route::get('/{song}', 'show')->name('show');
    });

    // Move only page requests. Existing form, moderation and preview endpoints stay in place.
    foreach ([
        'clips' => 'clips.index',
        'error-messages' => 'error-messages',
        'gifts' => 'gifts.index',
        'ai-usage' => 'ai-usage.index',
        'lyrics-writer' => 'lyrics-writer.index',
        'support/helper' => 'help.helper.index',
        'pashto-pronunciation' => 'pashto-pronunciation.index',
        'dari-pronunciation' => 'dari-pronunciation.index',
    ] as $old => $destination) {
        Route::get($old, static fn () => redirect()->route('admin.'.$destination, request()->query()))
            ->name('legacy.'.$destination);
    }

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get("/email", [\App\Http\Controllers\ReminderController::class, "admin"])->name("email");
    Route::get('/email/test/{id}', [\App\Http\Controllers\ReminderController::class, 'result'])->whereUuid('id')->name('email.result');
    Route::post("/email", [\App\Http\Controllers\ReminderController::class, "save"])->middleware("throttle:10,1")->name("email.save");

    Route::controller(\App\Http\Controllers\Admin\InterfaceLanguageController::class)->group(function (): void {
        Route::get('/languages', 'index')->name('interface-languages');
        Route::patch('/languages/{code}', 'update')->name('interface-languages.update');
        Route::post('/languages/{code}/preview', 'preview')->name('interface-languages.preview');
        Route::post('/languages/stop-preview', 'stop')->name('interface-languages.stop');
    });

    Route::view('/jobs/error-messages', 'pages.admin.error-messages', [
        'messages' => \App\Services\GenerationErrorCatalog::MESSAGES,
    ])->withoutMiddleware('audit')->name('error-messages');

    foreach (['pashto-pronunciation', 'dari-pronunciation'] as $section) {
        Route::get('/pronunciation/'.strstr($section, '-', true), [PashtoPronunciationController::class, 'index'])
            ->name($section.'.index');
        Route::prefix($section)->name($section.'.')->controller(PashtoPronunciationController::class)->group(function () use ($section) {
            Route::post('/preview', 'preview')->middleware('throttle:10,60,pashto-check:')->name('preview');
            Route::withoutMiddleware('audit')->group(function () use ($section) {
                Route::post('/settings', 'settings')->name('settings');
                Route::post('/sounds', 'sounds')->name('sounds');
                Route::post('/safety', 'safety')->name('safety');
                Route::post('/try-it', 'tryIt')->middleware('throttle:60,1,pronunciation-local:')->name('try-it');
                if ($section === 'pashto-pronunciation') {
                    Route::post('/word-readings','wordReadings')->name('word-readings');
                    Route::post('/spoken-heh', 'spokenHeh')->name('rules.spoken-heh');
                } else {
                    Route::post('/words/suggestion', 'reviewSuggestion')->name('words.suggestion.approve');
                    Route::delete('/words/suggestion', 'reviewSuggestion')->name('words.suggestion.delete');
                }
                Route::post('/rules/{rule?}', 'saveRule')->name('rules.save');
                Route::delete('/rules/{rule}', 'deleteRule')->name('rules.delete');
                Route::post('/words', 'saveWord')->name('words.save');
                Route::delete('/words/duplicates', 'keepWord')->name('words.keep');
                Route::post('/words/actions', 'wordActions')->name('words.actions');
                Route::post('/words/undo', 'undoRemoval')->name('words.undo');
                Route::post('/words/approve', 'approveWord')->name('words.approve');
                Route::post('/words/meanings', 'saveMeanings')->name('words.meanings');
                Route::post('/words/not-guided', 'removeGuidance')->name('words.not-guided');
                Route::delete('/words/not-guided', 'restoreGuidance')->name('words.undo-guidance');
                Route::put('/words/{word}', 'saveWord')->name('words.correct');
                Route::delete('/words', 'backToLearned')->name('words.learned');
                Route::delete('/words/admin', 'backToLearned')->name('words.delete');
            });
        });
    }

    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');

    Route::resource('notes', NoteController::class)->except(['create', 'show']);
    Route::patch('/notes/{note}/status', [NoteController::class, 'status'])->name('notes.status');

    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/{user}', [UserController::class, 'show'])->name('users.show');
    Route::get('/users/{user}/email', [UserEmailController::class, 'write'])->name('users.write');
    Route::post('/users/{user}/email/preview', [UserEmailController::class, 'preview'])->withoutMiddleware('audit')->name('users.preview');
    Route::post('/users/{user}/email/send', [UserEmailController::class, 'send'])->withoutMiddleware('audit')->name('users.send');
    Route::post('/users/{user}/test-account', [UserController::class, 'testAccount'])->name('users.test-account');
    Route::post('/users/{user}/ban', [UserController::class, 'toggleBan'])->name('users.ban');
    Route::post('/users/{user}/credits', [UserController::class, 'adjustCredits'])
        ->withoutMiddleware('audit')
        ->name('users.credits');

    Route::get('/user-songs/clips', [ClipController::class, 'index'])->name('clips.index');
    Route::post('/clips/{clip}/publish', [ClipController::class, 'publish'])->name('clips.publish');
    Route::post('/clips/{clip}/unpublish', [ClipController::class, 'unpublish'])->name('clips.unpublish');
    Route::redirect('/moderation', '/admin/user-songs', 301)->name('moderation.index');
    Route::post('/settings/publication', [UserSongController::class, 'settings'])->name('settings.publication');
    Route::post('/user-songs/{clip}/publication', [UserSongController::class, 'moderate'])->name('user-songs.publication');
    Route::post('/moderation/{report}/resolve', [ModerationController::class, 'resolve'])->name('moderation.resolve');
    Route::post('/user-songs/bulk', [UserSongController::class, 'bulk'])->name('user-songs.bulk');
    Route::get('/user-songs', [UserSongController::class, 'index'])->withoutMiddleware('audit')->name('user-songs.index');
    Route::get('/user-songs/{job}/preview/{kind}', [MediaDeliveryController::class, 'userSong'])
        ->whereIn('kind', ['play', 'cover'])->withoutMiddleware('audit')->name('user-songs.preview');
    Route::get('/user-songs/reports', [ModerationController::class, 'index'])->name('moderation.reports');
    Route::get('/user-songs/{job}', [UserSongController::class, 'show'])->whereUuid('job')->withoutMiddleware('audit')->name('user-songs.show');
    Route::post('/moderation/{report}/review', [ModerationController::class, 'startReview'])->withoutMiddleware('audit')->name('moderation.review');
    Route::post('/moderation/{report}/dismiss', [ModerationController::class, 'dismiss'])->withoutMiddleware('audit')->name('moderation.dismiss');
    Route::post('/moderation/{report}/hide', [ModerationController::class, 'hide'])->withoutMiddleware('audit')->name('moderation.hide');
    Route::post('/moderation/{report}/restore', [ModerationController::class, 'restore'])->withoutMiddleware('audit')->name('moderation.restore');

    Route::post('/jobs/automatic', [JobMonitorController::class,'automatic'])->name('jobs.automatic');
    Route::get('/jobs/automatic', [JobMonitorController::class,'review'])->name('jobs.review');
    Route::get('/jobs', [JobMonitorController::class, 'index'])->name('jobs.index');

    Route::get('/ai/usage', [AiUsageController::class, 'index'])->name('ai-usage.index');

    Route::post('/settings/file-expiry', [\App\Http\Controllers\Admin\FileExpiryController::class, 'update'])->name('settings.file-expiry.update');
    Route::get('/settings/file-expiry/preview', [\App\Http\Controllers\Admin\FileExpiryController::class, 'preview'])->name('settings.file-expiry.preview');
    Route::post('/settings/file-expiry/resume', [\App\Http\Controllers\Admin\FileExpiryController::class, 'resume'])->name('settings.file-expiry.resume');
    Route::post('/support/help-articles/preview', [\App\Http\Controllers\Admin\HelpArticleController::class, 'preview'])->withoutMiddleware('audit')->name('help.articles.preview');
    Route::resource('/support/help-articles', \App\Http\Controllers\Admin\HelpArticleController::class)
        ->only(['index', 'create', 'store', 'edit', 'update'])->parameters(['help-articles' => 'article'])->names('help.articles');
    Route::get('/support/help-articles/helper', [\App\Http\Controllers\Admin\HelpHelperController::class, 'index'])->name('help.helper.index');
    Route::patch('/support/helper', [\App\Http\Controllers\Admin\HelpHelperController::class, 'update'])->name('help.helper.update');
    Route::get('/support/messages', [\App\Http\Controllers\Admin\SupportMessageController::class, 'index'])->name('support.messages.index');
    Route::get('/support/messages/{message}', [\App\Http\Controllers\Admin\SupportMessageController::class, 'show'])->name('support.messages.show');
    Route::patch('/support/messages/{message}', [\App\Http\Controllers\Admin\SupportMessageController::class, 'update'])->name('support.messages.update');
    Route::get('/cover-examples', [\App\Http\Controllers\Admin\CoverExamplesController::class,'index'])->name('artwork');
    Route::get('/cover-examples/{index}', [\App\Http\Controllers\Admin\CoverExamplesController::class,'image'])->where('index','[0-3]')->name('artwork.image');
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/email-verification', [SettingsController::class, 'updateEmailVerification'])
        ->name('settings.email-verification.update');

    Route::get('/ai/lyrics-writer', [\App\Http\Controllers\Admin\LyricsWriterSettingsController::class, 'index'])->name('lyrics-writer.index');
    Route::post('/lyrics-writer/model', [\App\Http\Controllers\Admin\LyricsWriterSettingsController::class, 'updateModel'])->name('lyrics-writer.model');
    Route::post('/lyrics-writer', [\App\Http\Controllers\Admin\LyricsWriterSettingsController::class, 'update'])->name('lyrics-writer.update');
    Route::get('/songs-and-pronunciation', [\App\Http\Controllers\Admin\SongControlsController::class, 'index'])->name('song-controls');
    Route::post('/songs-and-pronunciation', [\App\Http\Controllers\Admin\SongControlsController::class, 'update'])->withoutMiddleware('audit')->name('song-controls.update');
    Route::get('/ai', [AiSettingsController::class, 'index'])->name('ai.index');
    Route::post('/ai', [AiSettingsController::class, 'update'])->name('ai.update');

    Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');


    Route::get('/packages', [CreditPackageController::class, 'index'])->name('packages.index');
    Route::post('/packages', [CreditPackageController::class, 'store'])->name('packages.store');
    Route::patch('/packages/{package}', [CreditPackageController::class, 'update'])->name('packages.update');
    Route::patch('/packages/{package}/state', [CreditPackageController::class, 'setState'])->name('packages.state');
    Route::delete('/packages/{package}', [CreditPackageController::class, 'destroy'])->name('packages.destroy');
    Route::get('/discover', [DiscoverController::class, 'index'])->name('discover.index');
    Route::get('/discover/preview/{asset}', [\App\Http\Controllers\MediaDeliveryController::class, 'showcase'])->name('discover.preview');
    Route::post('/discover/homepage', [DiscoverController::class, 'saveHomepage'])->name('discover.homepage');
    Route::delete('/discover/{clip}/unfeature', [DiscoverController::class, 'unfeature'])->name('discover.unfeature');
    Route::patch('/discover/{clip}/block', [DiscoverController::class, 'block'])->name('discover.block');
    Route::get('/payments/gifts', function () {
        abort_unless(\App\Models\CreditGift::available(), 404);

        return view('pages.admin.gifts', [
            'gifts' => \App\Models\CreditGift::with(['buyer', 'order'])->whereNotNull('confirmed_at')->latest('confirmed_at')->paginate(30),
        ]);
    })->name('gifts.index');
    Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::get('/payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
    Route::post('/payments/{payment}/refund', [PaymentController::class, 'refund'])->name('payments.refund');
});
