<?php

use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\RequestOtpController;
use App\Http\Controllers\Api\V1\Auth\VerifyOtpController;
use App\Http\Controllers\Api\V1\BlockController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\DiscoverController;
use App\Http\Controllers\Api\V1\InterestController;
use App\Http\Controllers\Api\V1\MatchController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MessageController;
use App\Http\Controllers\Api\V1\MessageMediaController;
use App\Http\Controllers\Api\V1\PhotoController;
use App\Http\Controllers\Api\V1\PreferencesController;
use App\Http\Controllers\Api\V1\ReadConversationController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SwipeController;
use App\Http\Middleware\EnsureMemberIsActive;
use App\Http\Middleware\EnsureMemberIsOnboarded;
use App\Http\Middleware\RecordMemberActivity;
use Illuminate\Support\Facades\Route;

Route::post('auth/otp/request', RequestOtpController::class)
    ->middleware('throttle:otp-request')
    ->name('auth.otp.request');

Route::post('auth/otp/verify', VerifyOtpController::class)
    ->middleware('throttle:otp-verify')
    ->name('auth.otp.verify');

Route::middleware(['auth:sanctum', EnsureMemberIsActive::class, 'throttle:60,1', RecordMemberActivity::class])->group(function () {
    Route::get('me', [MeController::class, 'show'])->name('me.show');
    Route::put('me', [MeController::class, 'update'])->name('me.update');
    Route::get('me/preferences', [PreferencesController::class, 'show'])->name('me.preferences.show');
    Route::put('me/preferences', [PreferencesController::class, 'update'])->name('me.preferences.update');
    Route::post('me/photos', [PhotoController::class, 'store'])->middleware('throttle:photo-uploads')->name('me.photos.store');
    Route::delete('me/photos/{photo}', [PhotoController::class, 'destroy'])->where('photo', '[0-9]{1,18}')->name('me.photos.destroy');
    Route::get('interests', [InterestController::class, 'index'])->name('interests.index');
    Route::middleware(EnsureMemberIsOnboarded::class)->group(function () {
        Route::get('discover', DiscoverController::class)->name('discover');
        Route::post('swipes', SwipeController::class)->name('swipes.store');
        Route::post('blocks', BlockController::class)->name('blocks.store');
        Route::post('reports', ReportController::class)->middleware('throttle:reports')->name('reports.store');

        Route::withoutMiddleware('throttle:60,1')->where(['conversation' => '[0-9]{1,18}', 'message' => '[0-9]{1,18}'])->group(function () {
            Route::middleware('throttle:chat-reads')->group(function () {
                Route::get('conversations', ConversationController::class)->name('conversations.index');
                Route::get('matches/{conversation}/messages', [MessageController::class, 'index'])->name('matches.messages.index');
                Route::post('matches/{conversation}/read', ReadConversationController::class)->name('matches.read');
                Route::get('matches/{conversation}/messages/{message}/media', MessageMediaController::class)->name('matches.messages.media');
            });
            Route::post('matches/{conversation}/messages', [MessageController::class, 'store'])->middleware(['throttle:chat-media', 'throttle:messages'])->name('matches.messages.store');
        });
    });
    Route::get('matches', MatchController::class)->name('matches.index');
    Route::post('auth/logout', LogoutController::class)->name('auth.logout');
});
