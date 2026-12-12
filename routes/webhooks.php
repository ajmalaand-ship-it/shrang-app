<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Payments\WebhookController;

Route::post("/stripe", [WebhookController::class, "handle"])->name("webhooks.stripe");

Route::post('/resend', [\App\Http\Controllers\ReminderController::class, 'webhook']);
Route::match(['get','post'], '/email/preferences/{id}', [\App\Http\Controllers\ReminderController::class,'preferences'])
    ->whereUuid('id')->middleware('signed')->name('reminders.preferences');
