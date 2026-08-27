<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\JobMonitorController;
use App\Http\Controllers\Admin\AiUsageController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\LanguageHintController;
use App\Http\Controllers\Admin\AiSettingsController;
use App\Http\Controllers\Admin\ClipController;

Route::prefix("admin")->name("admin.")->middleware(["auth", "admin", "audit"])->group(function () {

    Route::get("/", [DashboardController::class, "index"])->name("dashboard");

    Route::get("/users", [UserController::class, "index"])->name("users.index");
    Route::get("/users/{user}", [UserController::class, "show"])->name("users.show");
    Route::post("/users/{user}/ban", [UserController::class, "toggleBan"])->name("users.ban");
    Route::post("/users/{user}/credits", [UserController::class, "adjustCredits"])->name("users.credits");

    Route::get("/clips", [ClipController::class, "index"])->name("clips.index");

    Route::get("/jobs", [JobMonitorController::class, "index"])->name("jobs.index");
    Route::post("/jobs/{job}/retry", [JobMonitorController::class, "retry"])->name("jobs.retry");

    Route::get("/ai-usage", [AiUsageController::class, "index"])->name("ai-usage.index");

    Route::get("/settings", [SettingsController::class, "index"])->name("settings.index");
    Route::post("/settings", [SettingsController::class, "update"])->name("settings.update");

    Route::get("/ai",  [AiSettingsController::class, "index"])->name("ai.index");
    Route::post("/ai", [AiSettingsController::class, "update"])->name("ai.update");

    Route::get("/audit-log", [AuditLogController::class, "index"])->name("audit-log.index");

    Route::get("/language-hints", [LanguageHintController::class, "index"])->name("language-hints.index");
    Route::post("/language-hints", [LanguageHintController::class, "store"])->name("language-hints.store");
    Route::get("/language-hints/{languageHint}/edit", [LanguageHintController::class, "edit"])->name("language-hints.edit");
    Route::put("/language-hints/{languageHint}", [LanguageHintController::class, "update"])->name("language-hints.update");
    Route::patch("/language-hints/{languageHint}/toggle", [LanguageHintController::class, "toggle"])->name("language-hints.toggle");
    Route::patch("/language-hints/{languageHint}/approve", [LanguageHintController::class, "approve"])->name("language-hints.approve");
    Route::patch("/language-hints/{languageHint}/unapprove", [LanguageHintController::class, "unapprove"])->name("language-hints.unapprove");
    Route::patch("/language-hints/{languageHint}/retire", [LanguageHintController::class, "retire"])->name("language-hints.retire");
    Route::post("/language-hints/preview", [LanguageHintController::class, "preview"])->withoutMiddleware('audit')->name("language-hints.preview");
    Route::delete("/language-hints/{languageHint}", [LanguageHintController::class, "destroy"])->name("language-hints.destroy");

    Route::get("/packages", [\App\Http\Controllers\Admin\CreditPackageController::class, "index"])->name("packages.index");
    Route::post("/packages", [\App\Http\Controllers\Admin\CreditPackageController::class, "store"])->name("packages.store");
    Route::patch("/packages/{package}", [\App\Http\Controllers\Admin\CreditPackageController::class, "update"])->name("packages.update");
    Route::patch("/packages/{package}/toggle", [\App\Http\Controllers\Admin\CreditPackageController::class, "toggle"])->name("packages.toggle");
    Route::delete("/packages/{package}", [\App\Http\Controllers\Admin\CreditPackageController::class, "destroy"])->name("packages.destroy");
    Route::get("/discover", [App\Http\Controllers\Admin\DiscoverController::class, "index"])->name("discover.index");
    Route::post("/discover/{clip}/feature", [App\Http\Controllers\Admin\DiscoverController::class, "feature"])->name("discover.feature");
    Route::delete("/discover/{clip}/unfeature", [App\Http\Controllers\Admin\DiscoverController::class, "unfeature"])->name("discover.unfeature");
    Route::patch("/discover/{clip}/pin", [App\Http\Controllers\Admin\DiscoverController::class, "pin"])->name("discover.pin");
    Route::patch("/discover/{clip}/block", [App\Http\Controllers\Admin\DiscoverController::class, "block"])->name("discover.block");
    Route::get("/payments", [\App\Http\Controllers\Admin\PaymentController::class, "index"])->name("payments.index");
    Route::get("/payments/{payment}", [\App\Http\Controllers\Admin\PaymentController::class, "show"])->name("payments.show");
    Route::post("/payments/{payment}/refund", [\App\Http\Controllers\Admin\PaymentController::class, "refund"])->name("payments.refund");
});
