<?php

use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\RequestOtpController;
use App\Http\Controllers\Api\V1\Auth\VerifyOtpController;
use App\Http\Controllers\Api\V1\InterestController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\PreferencesController;
use App\Http\Middleware\EnsureMemberIsActive;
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
    Route::get('interests', [InterestController::class, 'index'])->name('interests.index');
    Route::post('auth/logout', LogoutController::class)->name('auth.logout');
});
